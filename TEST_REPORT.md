# Phase 10 verification and delivery report

**Run:** 19 November 2026 (database local date). Windows, XAMPP Apache 2.4.58, PHP 8.2.12/PDO MySQL, MariaDB 10.4.32, Node 24.14.0 and Playwright 1.62.1. Backend and frontend were exercised together in isolated local Apache instances. This is not an Internet deployment, a penetration-test certification or proof of all possible inputs.

## Isolation and recovery evidence

The live htdocs junction was resolved to the existing F-drive source. A single-transaction dump with schema, rows and trigger was restored into a previously nonexistent QA database. All **17** table counts matched before testing: 54 tickets, 11 users, 49 comments, 585 history entries, 560 audit events, 221 automation jobs and 457 notifications among them. Confirmed the audit trigger existed on the restore. Backup SHA-256: `7005B60EAAF2C4F6384CCB808DE0AF469B6B7A08573E53EA2937AE06444A14BF`. Private upload backup: 35 files including the access-control file, SHA-256 matched individually; 33 distinct database file references were present. The working tickets/users/comments/history/audit counts remained 54/11/49/585/560 at the final source check. No live passwords or business records were reset.

**Separate clean-room installation:** the classroom installer created 12 sample tickets and seven unique hashed accounts, with **zero** synthetic history entries, audits, notifications or worker results. A second invocation made no changes. The real login and workflow pages then created classroom ticket **#13**, assigned to Taylor, posted a public comment, resolved and requester-closed it. SQL independently showed Closed, owner 2, resolution timestamp present, one comment, nine history rows, nine ticket audit events and nine notifications. At that point there were 2 Submitted, 3 Assigned, 4 In Progress, 2 Resolved, 2 Closed. #4 and #9 were active breaches. Two successive CLI passes processed 2 then 0 jobs, with two breach jobs and 13 total notifications after **both** passes. These IDs are examples from this installation, not fixed application values.

## Results

| Area | Result and evidence |
|---|---|
| Sessions and role protection | PASS: three role cookies, same-profile tabs, refresh, password failure, per-role logout, revocation after role/deactivation changes; other requesters and unassigned staff denied. Four-second isolated expiry test with native garbage collection disabled: a preview poll failed to renew the session; dashboard redirected to login. |
| Ticket lifecycle and workspace | PASS: create, own queue, assignment/reassignment, staff processing, persisted public comment, protected note/file, required resolution/reopen reason, requester confirmation and history. QA #66 closed with 2 comments, 25 history rows and 26 notices; independent SQL, not just a flash message. Blank comment and disallowed transition rejected. |
| Smart priority, workload and SLA | PASS: 52 scoring, 15 workload, 45 SLA checks, independent database workload/eligibility aggregates, manual override and inactive-state handling. High stored priority stayed High while computed score changed with assignment. Deadline helper regression reproduced and fixed. |
| Knowledge base | PASS: eight matching checks, creation suggestions, published-only visibility, edit lifecycle, vote replacement, resolution feedback and form retention. |
| Analytics / CSV | PASS: 52 deterministic database checks, including missing/invalid outcomes, single/multiple/empty cohorts, filters, time windows, historical attribution. Real admin page totals/distributions, drill-down and three CSV exports checked against MariaDB. |
| Automation and notification center | PASS: 23 isolated database assertions; enabled/disabled routing, failure rollback/retry, personal inbox, single read/unread, **mark all** with another user's count unchanged. Intentional simulated delivery failure emits an SQL error in the test log; the assertion verifies ticket preservation, not a live failure. |
| Audit / users / settings | PASS: nine ticket event mappings and redaction, admin-only pages/endpoints, filter, pagination, CSV, failed authentication, role change/revocation, default setting change/restore, last-admin protection and no audit-edit operation. |
| Database integrity | PASS on restore and fresh demo: checked declared foreign keys, separately checked asset links, owner roles, workflow state, required deadline, resolution chronology, duplicate inbox/job/audit keys. Older restore initially had **21** FK declarations vs **22** on new install. Asset-index-only migration was the difference; optional FK patch tested twice on the clone. No orphans, no deletion and no FK migration on live data. |
| Browser / layout | PASS on installed Chrome and Edge as well as bundled Chromium. Each named-browser layout pass visited 25 public/role route views at 1440, 1024, 768 and 390px. Covered sidebar, form and table containment, notification failure/recovery and canceled changes. Additional suites checked desktop controls, filters and charts. Not a pixel-by-pixel accessibility certification. |
| Server / packaging | PASS: actual XAMPP returned 200 for login and CSS, 403 for raw SQL, config, CLI tool, test JS and direct uploads. 56 PHP files and 18 JS files syntax-checked. Clean npm ci installed the exact locked Playwright version; no frontend build or TypeScript typecheck exists. |
| Scheduled execution | PASS on a separate Windows task pointing explicitly to the classroom DB: Task Scheduler last result 0, task then removed. The **existing working task was Disabled** and not changed. Enable only after checking its intended database, or manually run the worker before showing SLA alerts. |

Measured index coverage includes requester/technician/category/priority/asset ticket lookups, personal inbox/unread, next-job queue and event/actor audit searches. Broad dashboards and aggregations may still scan cohorts; no high-volume benchmark or speculative production index changes.

## What changed

- Kept PHP routes, three role identities and data model. Role sessions now enforce the PHP idle limit independently of file cleanup. Logout submits the role and CSRF token in the body, not in a logged URL.
- Default due date, age labels and worker log timestamps use the database calendar. The worker has a database-specific lock; task setup can pin a database and refuses to replace a task.
- Removed plaintext demo passwords from web pages, seed SQL, docs and test scripts. Fresh installs use random passwords; cloned accounts were authenticated without resetting the originals. Added Apache web-root protections and ignored secrets, dependencies and runtime data. Reviewed scoped query parameters, allowed sort/identifier lists, HTML escaping, file download controls, cookie settings and role revalidation. No external vulnerability scanner was run.
- Base SQL no longer starts by dropping tables. Historical upgrades use the selected schema; the fresh classroom CLI refuses existing databases. Added the optional legacy FK migration and read-only integrity checker.
- Added database environment settings, test credentials/URL configuration, a dependency manifest/lock, architecture, runbook, recovery guide and this report. A clean npm install exposed a malformed optional dependency in the initial offline lock; rebuilt and verified the lock in an empty directory.
- Preserved source migrations, tests, phase documentation and existing uploads. Runtime artifacts, browser profiles, screenshots from earlier phases, dependencies, database dumps and private credentials are **not submission files**.

## Reproduce the regression checks

1. Prepare a *disposable* restore or classroom database. For QA create a separate Apache site bound to 127.0.0.1, e.g. port 8399, with an independent document root containing the application as `it_support_system`. Enable the same .htaccess rules, use a separate PHP session directory, and set IT_DB_NAME for this site and CLI to the **same disposable schema**. Do not run browser suites on the normal htdocs installation. Use older manual-flow tests with auto-assign initially off.
2. Install Node 20+ and run `npm ci`, then `npx playwright install chromium`. Set these process variables from private credentials: IT_TEST_ADMIN_PASSWORD, IT_TEST_TECH_PASSWORD, IT_TEST_REQUESTER_PASSWORD. If the fresh classroom dataset has distinct secondary passwords also set IT_TEST_JORDAN_PASSWORD, IT_TEST_TECH_6_PASSWORD (Sam), IT_TEST_TECH_7_PASSWORD (Casey). The SQL-backed browser checks expect the local test mysql client on its standard local connection with root access; a protected client option file can provide authentication. Never pass passwords as CLI arguments or put them in the repository.
3. Run from the project root in PowerShell (example, adjust to your test installation):
   ```powershell
   $env:IT_DB_NAME = 'it_support_qa_YOUR_TIMESTAMP'.ToLower()
   $env:IT_TEST_BASE_URL = 'http://127.0.0.1:8399/it_support_system'
   $env:IT_PHP_BIN = 'C:\xampp\php\php.exe'
   $env:IT_MYSQL_BIN = 'C:\xampp\mysql\bin\mysql.exe'
   Get-ChildItem tests/*_test.php | ForEach-Object { & $env:IT_PHP_BIN $_.FullName; if ($LASTEXITCODE) { throw $_.Name } }
   Get-ChildItem tests/*_test.js | Sort-Object Name | ForEach-Object { node $_.FullName; if ($LASTEXITCODE) { throw $_.Name } }
   & $env:IT_PHP_BIN tools/check_integrity.php
   & $env:IT_PHP_BIN tools/automation_worker.php
   foreach ($channel in 'chrome','msedge') { $env:IT_TEST_BROWSER_CHANNEL=$channel; node tests/phase9_layout_test.js; if ($LASTEXITCODE) { throw $channel } }
   ```
   The ten PHP and twelve browser suites are intentionally retained. On the final logout-form change, two tests caught ambiguous form selectors; their locators were scoped to the business form and the original assertions were rerun. SQL is read independently by analytics, knowledge and triage integration tests. Browser cases create labeled records, including a disabled test user; run against a disposable copy, not a database used for presentation. A fresh install cannot provide historical evidence for actions that never happened.
4. Syntax checks: `php -l <file>` for application/test PHP files and `node --check <file>` for assets/tests/tools scripts. Recovery commands and migration order are in [recovery.md](docs/recovery.md).

## Final checklist and limitations

| Delivery item | Decision |
|---|---|
| Local frontend + backend | Ready: XAMPP/PHP, no external services. |
| Classroom workflow | Ready: three real accounts, ticket #13 evidence, SLA, analytics, notifications and audit. Bring private credentials and check worker state. |
| Source submission | Ready: distribute the submission ZIP **only**, not the private backup directory. |
| Database submission | Ready: ship SQL schema/migrations and the fresh classroom installer, not the working dump. |
| Technical documentation | Ready: README, architecture, recovery, demo runbook and verified test results. |
| Final presentation | Ready for timed rehearsal with the guide. Actual oral delivery, projector legibility and an installation on a second physical PC were not tested. |
| Public hosting / load testing | Not tested, not deployed, not represented as production ready. |
