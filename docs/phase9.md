# Phase 9: workflow integration and usability

## Inspection checklist

The app is server-rendered PHP with PDO/MariaDB, native HTML forms, CSS, vanilla JS and Playwright regression tests. There is no React build or separate API to replace.

- P1: requester submission has no replay guard, calendar dates normalize silently, and recoverable errors lose asset and date fields.
- P1: admin workflow edits are locked while saving but do not detect a form based on obsolete values. Recent activity attributes automatic assignment to the triggering requester.
- P1: dashboard search returns to the page heading instead of the queue. Mobile sidebar stays open over the selected same-page section.
- P2: technician overview reads two overlapping ticket sets. Requester and administrator history tables grow without a page boundary. Admin summary calculates counts not used in the UI.
- P2: repeated status text, low-contrast metadata, visually similar conversation/note actions, and long timelines make a ticket harder to scan.
- Preserve: role-specific ownership, real data, existing report filters, ticket actions, notification preferences, Phase 7 worker, Phase 8 audit and administration. No migration.

## Implementation and verification

The existing administrator overview now leads with live KPIs, status and workload, newest request, and a link to the existing seven-day volume report. A recent automation failure links to execution history when one exists. Smart Triage and the SLA review remain available. Technician queues support Smart Score or latest-update order. Requester cards filter only the signed-in user's requests. Large case timelines expand on demand; staff-only text is distinct from public replies.

Snapshot before changes: the local admin, technician and requester dashboards rendered 46, 27 and 39 queue rows respectively. Afterwards, the same accounts rendered 15 each (next pages retain the remaining tickets). This measures initial DOM size, not latency. Requester details use SQL LIMIT/OFFSET and a separate scoped status aggregate. Admin and technician still rank in memory, but each reads one set of ticket metadata rather than loading ticket bodies twice. Admin keyword searches fetch matching IDs separately. Closed bell polling now queries only the unread count; expanded previews fetch recent messages. No cross-request data cache.

Requester form retries use up to 32 per-session draft keys; repeated submission of a completed draft returns its original ticket. Invalid dates are rejected, recoverable values retained, and the browser asks for files again. The admin manage form compares the editable fields with the locked database row before saving. Stale writes are rejected without adding history. These guards supplement, not replace, ownership, role checks, CSRF and transactions.

### Completion checklist

| Area | Result | Executed check |
| --- | --- | --- |
| Administrator dashboard | Verified | Real KPI/risk comparisons, six queue filters, search and navigation |
| Technician dashboard | Verified | Role-scoped IDs across pages, Smart Score vs database and last-updated sorting |
| Requester dashboard | Verified | Own-ticket creation and view, pagination and resolved filter |
| Ticket management | Verified | Draft replay, invalid date, stale admin edit, assignment, reply, attachment, reopen and close |
| Smart Triage | Verified | Scoring, workload recommendations, manual override |
| SLA monitoring | Verified | Deadline boundaries, repeated scans, completed tickets excluded |
| Knowledge base | Verified | Published-only search, suggestions, modal, edit, archive and nonblocking lookup failure |
| Analytics | Verified | Filtered cohorts, drill-down across pages, three CSV exports and closed-ticket presence |
| Automation | Verified | Enable/disable, real automatic assignment, failed delivery and retry |
| Notifications | Verified | Intended recipient, unread/read isolation, count-only poll, preview failure and recovery |
| Audit logs | Verified | Filtered events, immutable application route, CSV and same-ticket closure |
| User management | Verified | Create, change role, disable/reactivate, session invalidation, last-admin safeguards |
| System settings | Verified | Persist and restore settings; new-ticket form reflects defaults |

### Files

- Dashboards: admin/dashboard.php, technician/dashboard.php, requester/dashboard.php.
- Forms and layout: requester/submit_ticket.php, admin/ticket_detail.php, includes/ticket_view.php, includes/header.php, includes/footer.php, includes/ui.php, includes/functions.php.
- Styles and behavior: assets/style.css, assets/workspace.css, assets/inbox.css, assets/script.js, assets/inbox.js.
- Reliability: config/db.php (safe uncaught web errors), notifications.php (count-only response).
- Tests: new tests/phase9_layout_test.js; extended tests/analytics_browser_test.js, tests/smart_triage_browser_test.js and tests/helpdesk_workspace_test.js. This report is docs/phase9.md.

### Local demo

1. With XAMPP Apache and MySQL running, open http://localhost/it_support_system/ and sign in to the three role dashboards in normal tabs. No new installation, migrations, or frontend build.
2. As Requester, find a published guide, then create a ticket and note the ID. As Admin, search for that ID's title and assign a technician. With auto-assignment enabled, use the actual selected technician instead.
3. As Technician, open the assignment notification, post a public reply, start work and resolve. As Requester, confirm closure. Follow that same ID into the admin audit log and the filtered ticket CSV.
4. Try queue pagination and resizing, use the keyboard skip link, and open/close the account menu with Escape. In two admin tabs open one test ticket; after saving an owner change in one tab, the old manage form in the other should reject an obsolete update.
5. From the project root run `node tests/phase9_layout_test.js` for the read-only render/control sweep or `node tests/smart_triage_browser_test.js` for the same-ID workflow. The latter uses the existing manual-routing demo configuration and retains a clearly labeled test ticket. Captures: tests/artifacts/phase9/.

### Boundaries

Checked in Chromium at 390, 768, 1024, and 1440 pixels across 25 route views; existing UI tests also cover 1366 and 1920. Not a screen-reader certification or a Safari/Firefox test. No production-scale benchmark, load simulation, live MySQL shutdown, or power-loss test was performed. Request replay protection is scoped to the role session, not a permanent cross-device idempotency key. Regression runs retain labeled tickets and security events; they do not reset the database.
