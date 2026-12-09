# Backup, restore and upgrades

**Keep working data private.** A dump contains user password hashes, inboxes, audit IPs and support text. Attachments can contain personal information. Use a protected directory outside htdocs/source control. Never submit either as classroom sample data.

## Back up

Stop writes briefly (including the deadline worker) for a coordinated database + upload snapshot. Use an existing database account with backup privileges. In PowerShell, replace paths as appropriate; use the MySQL client's interactive password prompt or a restricted client option file, never a password on the command line. The local stock XAMPP account may not require a password.

```powershell
$bin = 'C:\xampp\mysql\bin'
$private = 'F:\PrivateHelpdeskBackups'
New-Item -ItemType Directory -Force $private | Out-Null
$stamp = Get-Date -Format yyyyMMdd-HHmmss
$dump = "$private\helpdesk-$stamp.sql"
& "$bin\mysqldump.exe" -u root -p --single-transaction --quick --triggers --skip-add-drop-table "--result-file=$dump" it_support_system
if ($LASTEXITCODE -ne 0 -or !(Get-Item $dump).Length) { throw 'Backup failed' }
Get-FileHash $dump -Algorithm SHA256
Copy-Item -LiteralPath .\uploads -Destination "$private\uploads-$stamp" -Recurse
```

Copy the external Apache/worker configuration privately too. Keep another protected copy of the backup. SQL alone does not restore file attachments. On another machine a trigger DEFINER may require an authorized DBA to map it to a suitable local account.

## Test restore without touching the working database

Use a **new, unused** database name and an unqualified single-schema dump. Do not use --databases or --all-databases for this procedure. Reject a dump containing USE, CREATE/DROP DATABASE, or fully qualified writes back to the live schema. Never import into a populated target. Example with a private path that contains no spaces:

```powershell
$restore = 'it_support_qa_' + (Get-Date -Format yyyyMMddHHmmss)
& "$bin\mysql.exe" -u root -p -e "CREATE DATABASE $restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE) { throw 'Target must be new' }
& "$bin\mysql.exe" -u root -p $restore -e ("SOURCE " + $dump.Replace('\','/'))
if ($LASTEXITCODE) { throw 'Restore failed' }
$env:IT_DB_NAME = $restore
& C:\xampp\php\php.exe tools/check_integrity.php
```

Compare actual COUNT(*) for every table against a quiesced source, verify SHOW TRIGGERS, and test a scoped download using the restored uploads in a **separate** web root. Do not use information_schema's estimated InnoDB row counts as proof. Do not point a classroom or QA worker at the working database.

## Migration order and reset boundary

- New classroom: use the CLI installer in README. The current base already includes advanced workflow, asset and workspace columns, so those historical scripts must not be run again on a new install. The installer deliberately skips historical synthetic messages and history. Re-running it never adds rows or changes passwords.
- Restored Phase 9/10 database: restore the dump as-is. Check infrastructure and integrity; do not reimport base SQL. An older Phase 1 database needs advanced_workflow → asset_management → helpdesk_workspace → knowledge_base → tools/install_automation.php → administration (files prefixed upgrade_). Confirm the starting schema, select the intended database explicitly for each SQL file, and rehearse on a restore before any real upgrade. Phases 3, 6 and 9 need no separate schema migration.
- Some older asset migrations added an index but no foreign key on tickets.asset_id. Inspect SHOW CREATE TABLE tickets. If an integrity check finds missing assets, investigate, do not delete rows. After backup and a successful rehearsal, a DBA can optionally apply database/upgrade_ticket_asset_fk.sql to the selected database. It is a no-op if the relationship already exists; rollback instructions are in the file. No change to the original working database is required for this delivery.
- The old demo_data.sql and refresh_demo_dates.sql are historical utilities, **not deployment steps**. They can change records. Do not run them on real data.
- To reset a classroom demonstration safely, create a new it_support_demo_<label>, configure the isolated site and worker to the new name, and retain the old one until explicitly approved for removal. There is no automatic deletion or password reset.
