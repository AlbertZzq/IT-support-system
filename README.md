# IT Support Workflow System | INFO 4190

A local helpdesk for small organizations. One ticket moves from the requester, through triage and technician work, to requester confirmation. The same actions feed the inbox, audit trail and management reports. There is no cloud service, React build or external AI dependency.

**Start here:** [Architecture](SYSTEM_ARCHITECTURE.md) · [10½-minute demonstration](DEMO_GUIDE.md) · [Actual verification and release checklist](TEST_REPORT.md) · [Backup and recovery](docs/recovery.md).

## Existing installation

Start **Apache** and **MySQL** in XAMPP; open http://localhost/it_support_system/. The Windows demonstration installation already has a working database. **Do not import the base SQL, rerun historical seed files, or change its account passwords.** Open the login page in three normal tabs for three independent roles. Keep the role-specific dashboard open in each. Cookies are per role and host, not per tab: anyone at a browser with an active admin session can use its admin routes.

## Fresh installation on a second Windows computer

1. Install XAMPP with PHP 8.2, Apache 2.4 and MariaDB 10.4-compatible SQL. Enable PDO MySQL, mbstring, fileinfo, sessions and Apache mod_rewrite. Apache needs AllowOverride All on the application directory. PHP must be able to write to its session directory and the project's uploads directory. Verify the database service starts before opening the app.
2. Extract the submission under e.g. `F:\Codex\Workspaces\it_support_system`. Expose it at **/it_support_system/**: in a PowerShell terminal, on a new PC with default XAMPP paths, use `New-Item -ItemType Junction -Path C:\xampp\htdocs\it_support_system -Target F:\Codex\Workspaces\it_support_system`. Only create a junction if that destination does not exist. A direct folder under htdocs with the same name also works.
3. In a **private** terminal, run from the project root:
   ```powershell
   $php = 'C:\xampp\php\php.exe'
   $env:IT_DB_NAME = 'it_support_demo_class'
   & $php tools/install_classroom.php
   & $php tools/check_integrity.php
   ```
   The CLI installer needs CREATE DATABASE permission. It creates **only a new** database named `it_support_demo_<label>`. It loads the current base structure, then knowledge base, automation and administration migrations in order, including the audit trigger. Twelve example ticket snapshots have different owners, deadlines and outcomes. Their comments, audit events and worker successes are **not** invented. Existing schema names, even partially installed ones, are never updated. To rehearse from scratch, use a new suffix rather than resetting an existing database.
4. Store the one-time random credentials in a password manager; do not include them in your submission or screenshots. Use `admin@example.com`, `technician@example.com`, and `requester@example.com` for Alex, Taylor and Riley. Other sample users have independent passwords. The installer will not reprint any passwords when rerun. For the original installation, obtain existing credentials privately from its owner.
5. Tell **Apache** which database to use. For example, add the following section to the XAMPP Apache configuration outside the project on the **new PC**, adjusting the served directory to your installation. Restart Apache. A PowerShell environment variable alone does not configure an already-running service.
   ```apache
   <Directory "C:/xampp/htdocs/it_support_system">
       SetEnv IT_DB_NAME it_support_demo_class
   </Directory>
   ```
   Use matching values in Apache and the CLI for **IT_DB_HOST**, **IT_DB_PORT**, **IT_DB_NAME**, **IT_DB_USER**, **IT_DB_PASSWORD**. No .env loader. Without overrides the defaults remain localhost, 3306, it_support_system and the stock local XAMPP root account. Prefer a dedicated app account limited to this database (read/write plus CREATE TEMPORARY TABLES for reports); use a separate installer account for DDL. Protect Apache configuration outside the web root.
6. Open http://localhost/it_support_system/ and sign in. PHP serves both frontend and backend; no npm start, Composer or frontend build is needed. For background checks, run `& $php tools/automation_worker.php` with the same CLI environment. For recurring checks see [the scheduler guide](docs/automation.md). On the new PC use `./tools/install_automation_task.ps1 -PhpExe $php -TaskName HelpdeskClassroom -DatabaseName $env:IT_DB_NAME`. The task records the database name, never a password. Its Windows account must also have the matching connection environment. An existing task is never silently replaced.
7. Run the [demo](DEMO_GUIDE.md). The sign-up page creates requesters only. An unassigned Submitted ticket is visible to the requester and admin, **not** to a technician until assigned.

## Personal ticket library

Resolved and Closed tickets leave all three dashboard queues once more than seven days have passed since the current resolution timestamp. Ordinary updates and closing a resolved ticket do not restart the clock. The rule is evaluated when the page loads, without a scheduler or database deletion. Find these records under **Ticket Library → Completed over 7 days ago**. Regardless of status, tickets whose due date is strictly earlier than the database calendar date one year ago are also library-only (**Due over a year ago**). A ticket due exactly one year ago is not removed by this rule. Reopened work returns to the queue unless its deadline is too old or it is personally archived. A missing date does not trigger its respective rule. Historical reports still include these tickets.

All three roles have a **Ticket Library** in the sidebar. Search by ID or title, open a ticket to read its history, or choose **Archived by me** to restore a ticket. **Delete from my queue** is a personal archive, not permanent deletion. Other users, ownership, workload, reports and SLA monitoring are unchanged. Requesters only see their own tickets; technicians only see tickets currently assigned to them (including completed work); administrators see all tickets.

Existing installations: select the working database and run `database/upgrade_ticket_library.sql` once before serving this version. It only creates an empty association table; rerunning it is safe. New classroom installs include the migration automatically.

## Capabilities and verification

Role dashboards, ticket queues, inventory, assignment and reassignment, weighted triage, SLA risk, public conversation, internal notes, authorized attachments, reopen/closure, knowledge articles, workload and CSV reports, automation, private notifications, admin user management and audit review. See [smart triage](docs/smart-triage.md), [analytics](docs/analytics.md), [automation](docs/automation.md), [administration](docs/administration.md) and [responsive UI](docs/phase9.md).

Browser tests write records: use a separate Apache instance/site, session directory, upload directory and disposable database. **Never point tests at the working installation.** See [test setup and full command list](TEST_REPORT.md). Node 20+ and Playwright are optional test dependencies; use `npm ci` and `npx playwright install chromium` on a test workstation.

## Troubleshooting and limits

- **404 or unstyled page:** verify Apache actually serves this folder under the exact URL prefix and that rewrites and directory overrides are enabled. A 403 on raw SQL, private source or direct uploads is intentional.
- **503/database error:** check XAMPP MySQL, the exact selected schema, environment and table privileges. Look in the local Apache/PHP error log; do not turn on browser-visible debug output. Missing audit or inbox tables usually indicate an incomplete historical migration.
- **Empty report:** clear filters, choose a range covering creation dates and distinguish open ticket risk from completed outcomes. Missing resolution evidence is not zero resolution time.
- **No deadline alerts:** verify the CLI worker uses the same schema as Apache, is scheduled under the right account, the machine is awake and the rule is enabled. Bell notifications are in-app, not email or SMS.
- Local classroom target only. No Internet deployment, enterprise SSO, HA, immutable external log store, antivirus service or proven high-load capacity. Idle role sessions expire at the configured PHP session.gc_maxlifetime, independently of probabilistic file cleanup; inbox polling does not renew them. A database backup alone does not contain uploaded files.

