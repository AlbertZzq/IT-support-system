# Historical implementation notes

Phase-specific design and demo context only. For the current installation, credentials, notifications, scheduler and test commands, follow the root README and TEST_REPORT.

## Phase 5: Self-Service Knowledge Base

For a working Phase 4 installation, import **only** `database/upgrade_knowledge_base.sql`
in phpMyAdmin. It extends the existing knowledge articles, preserves existing
publication and ticket categories, and creates per-reader votes and resolution
records. Do not import the reset script into an existing installation. The
migration targets XAMPP MariaDB 10.4+. For imported articles without a prior
edit timestamp, the first recorded update is the migration date.

Use **Knowledge Base** in the role sidebar. Administrators can filter Draft,
Published and Archived, set the category, and edit steps (one per line).
Other roles can only discover or open published guides. Popularity counts
distinct readers who voted helpful or reported a resolution; a repeated vote
updates the previous choice. Solved is recorded once per requester/article,
not counted as a ticket or proof of a unique support incident.

On **Create Ticket**, enter a symptom. The top three published matches use
word overlap with article title, problem, category and steps (weights 6/3/2/1;
ticket-title terms count twice). Category breaks close scores; equal scores
use the article ID. The reader opens over the current form, retaining its
values and selected file in that tab; refreshing or closing the form is not
a supported way to save a draft. Suggestions need JavaScript, but browsing,
feedback and ticket submission also work without it.

Verify with `php tests/knowledge_matching_test.php` and
`node tests/knowledge_base_test.js` (existing Playwright setup, local XAMPP
and demo accounts). The browser test retains one archived test article, its
feedback and one closed test ticket. The migration does not modify ticket
records, ticket history, or users.

## Features

- Role-based login, logout, redirects, and protected pages
- Requester ticket submission with optional attachment
- Priority-based automatic SLA due dates
- Predefined knowledge base suggestions by category
- Admin assignment to technicians
- Controlled ticket status workflow
- Comments and ticket audit history
- Requester, technician, and administrator dashboards
- Search and filters for workflow review
- SLA badges: On Time, Close to Due, Overdue, and Completed
- Admin reports by status, priority, category, and technician
- Overdue, resolved, and average resolution time analytics
- PDO prepared statements, CSRF tokens, HTML escaping, and validated uploads
- Impact and urgency fields with automatic priority suggestion
- Admin escalation workflow for critical or overdue tickets
- Staff-only internal notes for administrators and technicians
- Requester reopen workflow for closed tickets
- Required resolution notes and reasons when reopening resolved or closed tickets
- Chronological activity timeline with requester-safe public events
- Searchable Knowledge Base with administrator create/edit forms
- In-app role-scoped notifications with per-user read/unread state
- Evidence attachments on ticket creation and public comments; authenticated downloads
- Advanced reports for SLA compliance, escalations, reopened tickets, and technician resolution time
- IT asset inventory for laptops, printers, routers, servers, and software licenses
- Ticket-to-asset linking so recurring hardware or software issues can be tracked
- Technician asset status updates: Active, Under Repair, Retired
- Asset detail pages with linked ticket history
- Asset analytics: most problematic assets, assets under repair, and tickets by asset type

## Upgrading An Existing Demo Database

If you already imported the original database, run this SQL file once in phpMyAdmin:

```text
database/upgrade_advanced_workflow.sql
```

This adds advanced workflow columns and the `internal_notes` table without deleting your existing demo data.

Then run this second upgrade file to add IT asset tracking:

```text
database/upgrade_asset_management.sql
```

This adds the `assets` table, links sample tickets to sample assets, and creates recurring issue analytics.

## Demonstration Flow

For an existing installation that already has assets and internal notes, import
`database/upgrade_helpdesk_workspace.sql` once in phpMyAdmin. It adds only
`comments.attachment_path`, the `notification_reads` table, and a VPN article.
It is safe to rerun and does not reset tickets or users. Do not re-import the main
`database.sql` into an installation with data you want to keep.

Notifications are derived from ticket history and current overdue tickets. Only
read/unread state is stored separately. They update on page load/Refresh; there
is no email, polling, or realtime service. Only currently authorized tickets are
included. Overdue notices disappear once the ticket is completed or its due date changes.

You can keep all three roles signed in using normal tabs in one browser:

- Open `/it_support_system/auth/login.php` in each tab and use a different role's credentials.
- The database role selects `ADMINSESSID`, `TECHSESSID`, or `REQUESTERSESSID`.
- Protected paths load only their matching role session and still verify its stored role.
- Public login/registration use `ITSUPPORTPUBLICSESSID` for CSRF/flash messages, not authentication.
- Log out affects only the role shown in that page. Its role-specific token prevents cross-role logout.
- Cookies are shared between tabs: navigating to `/admin/` from any tab uses the Admin session if one is already authenticated. A Requester/Technician session alone never grants Admin access.
- Existing single-session logins are not migrated; sign in again once after this update.
- Run `node tests/role_sessions_test.js` for a persistent-browser, three-tab login/logout/authorization test. It does not modify tickets.

1. Log in as the requester and submit a ticket. Show the knowledge base suggestion and automatic due date behavior.
2. Open another normal tab and sign in as the administrator. Filter the ticket list, assign the new ticket to the technician, and review the audit history.
3. Open a third normal tab and sign in as the technician. Open the assigned ticket, add a comment, and move it from Assigned to In Progress and then Resolved.
4. Refresh the requester tab. Review the technician comment and close the resolved ticket.
5. Sign in as the administrator and open Reports to show the updated analytics.
6. Reopen a closed ticket as the requester to demonstrate post-resolution follow-up.
7. Add an internal note as the technician or administrator and show that the requester cannot see it.
8. Escalate an overdue or critical ticket as the administrator and show the escalation badge, history entry, and report count.
9. Open Admin > Assets to show the asset inventory.
10. Open a printer, router, or laptop asset and show its linked ticket history.
11. Resolve a ticket as the technician and show the linked asset status changing from Under Repair back to Active.

## Notes

- Uploads are stored in `uploads/` with randomized filenames.
- New attachments: PDF, PNG, JPG/JPEG, TXT, and LOG, up to 5 MB; filename, size and server-detected MIME are checked.
- Apache must honor `uploads/.htaccess` (`AllowOverride All` in XAMPP). It denies direct access to every uploaded file. Downloads go through `download_attachment.php`, which checks the role session and ticket ownership/assignment and forces a non-executable download. Older DOC/DOCX attachments remain downloadable through this controller.
- Knowledge Base and Notifications links carry a role selector solely to select the session cookie; backend authentication still verifies the real user role.
- Resolution notes and reopen reasons are limited to 255 characters and stored in the existing audit history. Existing resolved tickets are preserved without invented notes.
- The application assumes it is hosted at `/it_support_system`. If the folder name changes, update `BASE_URL` in `config/db.php`.
- Re-importing `database/database.sql` resets the demo database.

## Smart Triage (Phases 1-3)

Administrator Dashboard now includes an explainable Smart Priority queue and
SLA Risk overview. The existing assignment page recommends a technician from
real weighted workloads; administrators still confirm manually. Technician
queues show authorized tickets in suggested work order. No database migration
or stored score columns are required.

See [Smart Triage documentation](docs/smart-triage.md) for formulas, time rules,
changed files, regression commands and a class demonstration. Dates cover the
full due day; calculations refresh on page load using the database clock.

## Local Verification

### Phase 6: Analytics & Reports

From the Administrator dashboard, open **Reports**. The default view uses the
last 30 calendar days. Change the date range, current ticket dimensions or
chart interval, then choose **Apply filters**. Click a distribution label to
inspect the matching ticket queue. Under **Export filtered reports**, download
the ticket summary, SLA outcomes or technician workload as CSV. The dashboard
and downloads use the same protected PHP route and database calculations.

No Phase 6 migration, network service, chart package or build step is required.
The MariaDB account needs permission to create connection-local temporary
tables. See [Phase 6 metric definitions and validation](docs/analytics.md) for
time semantics, attribution limits, sample URLs and test commands.

### Ticket detail workspace (Phase 4)

Open a ticket from a role's existing queue. The main column contains the issue,
public conversation, staff-only notes, files and the chronological audit trail.
The sidebar shows ownership, SLA, permitted actions and staff insights. Only
administrators see technician recommendations; assignment still requires confirmation.
On smaller screens use **Ticket actions** to jump to the stacked controls.

The requester confirms closure after resolution. Reopening requires a reason;
the Resolution panel shows only the current resolution cycle. Older records
without a note or actor are not backfilled. Attachments display their stored
names (the original client filename was not retained), file sizes and uploader.
Downloads still go through the authorized controller. No migration is needed.
Run `node tests/helpdesk_workspace_test.js` for a full workflow with reassignment,
private notes, attachment access checks, reopening and mobile/tablet layout.

### Commands

If PHP is available on your command line, run:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
php tests/functions_test.php
php tests/helpdesk_helpers_test.php
node tests/helpdesk_workspace_test.js
node tests/role_sessions_test.js
node tests/ui_design_test.js
node tests/ui_controls_test.js
```

The UI checks cover 1366x768, 1440x900 and 1920x1080 desktop layouts, role-aware
navigation, table widths, search/filter controls and the smaller-screen menu.
Screenshots are saved under `tests/artifacts/ui/`. The workspace stylesheet is
`assets/workspace.css`; public home/login styles remain in `assets/style.css`.

The workspace browser test creates one clearly labeled test ticket and leaves it
Closed, with evidence, comments, resolution notes and reopen reasons for demonstration.

## Phase 7 setup

After the normal XAMPP database setup, run `D:\php\php\php.exe tools/install_automation.php` from this project. For background deadline alerts, install the Windows task as described in [Automation and notifications](docs/automation.md). Do not reset an existing database.

## Phase 8 setup

After Phase 7, import `database/upgrade_administration.sql` into the existing database and sign in again. See [Audit and system administration](docs/administration.md) for the migration command, admin routes, local demo, retention and tests.
