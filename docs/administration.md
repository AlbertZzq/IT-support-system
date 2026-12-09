# Phase 8: audit and system administration

## Local installation

The existing website is served by XAMPP at http://localhost/it_support_system/.
Start Apache and MySQL. On another installation, complete the preceding phase migrations, then import **database/upgrade_administration.sql** into the existing MariaDB database with phpMyAdmin. Alternatively, from the project root:

```powershell
D:\php\mysql\bin\mysql.exe -u root it_support_system -e "SOURCE database/upgrade_administration.sql"
```

Use a database account permitted to alter tables and create triggers. Do not import the destructive base seed into an existing installation. This incremental migration is rerunnable: it adds two tables, one ticket-history trigger and three account columns, preserving existing accounts, assignments, settings and logs. Existing sessions from before Phase 8 must sign in again. No package installation or frontend build is needed.

## Administrator walkthrough

1. Sign in as Administrator. Under **Administration > User Management**, create a demonstration Requester. Search by name/email or filter by role. Account creation uses the same validated, password-hashed backend as public registration; public registration always selects Requester.
2. Sign in as that account in its role portal. Disable it from the administrator tab, then refresh the user tab. It must return to login. Reactivate to allow a fresh login. Changing a role also invalidates existing sessions, even when subsequently changed back. Account editing never deletes or silently reassigns tickets. Review active assignments before disabling a technician. The last active administrator cannot be demoted or disabled.
3. Open **System Settings**. Change the display name and new-ticket priority/category, then visit Create Ticket. Inputs reflect the settings. Explicit ticket choices, knowledge-article category context and impact/urgency recommendations remain available. The SLA thresholds are informational; the automation/notification link opens the actual Phase 7 switches. Restore preferred defaults after demonstration.
4. Open **Audit Logs**. Search by action, actor, target or summary. Combine inclusive calendar dates, actor, event and result; expand a row for its log ID, safe change summary, actor ID and optional IP. CSV uses the same filters, newest 5,000 rows, database time and the existing spreadsheet formula neutralizer. Audit exports are themselves recorded.
5. Open **Security Overview** for seven-day counts and five recent events per group. **Permissions** documents the existing three fixed roles; it is not an editable privilege system.

## PHP routes

All routes below require the Administrator role on the server. POST mutations require the session CSRF token.

| Path under /it_support_system/admin/ | Operations |
| --- | --- |
| audit.php | GET: q, from, to, actor, action, result, page; export=csv. POST and other methods rejected. |
| users.php | GET: q, role, page, edit or create. POST: action=create/edit. Role, active status and permitted profile fields only; no hard delete. |
| permissions.php | Read-only capability matrix. |
| security.php | Read-only monitoring derived from audit_events. |
| settings.php | GET current values; POST validated display_name, default_priority, default_category. |
| automation.php | Existing Phase 7 route; an actual rule toggle also writes its audit event. |

## Integrity and limits

- Every new ticket_history insert creates one audit projection in the same transaction, linked by unique history_id. No second ticket logging call, no scanning on page load, no log created for an unchanged ticket or repeated background check. Automated ownership transitions are labeled as workflow automation, not impersonated administrators. The original ticket history remains the detailed workflow system of record.
- Account, configuration, knowledge article and automation mutations commit together with their success logs. Failed verification, rejected account changes, out-of-scope ticket/notification requests and failed admin-route access checks are recorded separately from rolled-back changes.
- Authentication events begin with installation. Unknown actors stay unknown: no submitted login email, raw request URL, headers, credentials, tokens, note bodies or attachment contents are written to audit logs. IP uses only a validated direct REMOTE_ADDR, not client-supplied forwarding headers. Anonymous access to an admin URL is not attributed to a different role cookie in the same browser. Explicit logout is observable; closing a tab is not.
- A current account/version check runs on protected requests. Account administration serializes on the admin role row; final-admin protection is a server-side transactional check. Historical users and historical ticket owners remain in the database. Current assignment choices exclude inactive or no-longer-eligible technicians.
- Retention: the existing Phase 7 scheduled worker removes up to 500 central audit events older than 180 days per pass; it does not prune ticket history. If the worker is offline, cleanup resumes at its next run. No purge or log-edit endpoint exists. Logs are append-only for application users, **not** tamper-proof against the MariaDB server administrator. Host hardening, log shipping and account lockout are not part of this local prototype.
- Audit rows use database time. No legacy login times or historic security events were invented; missing last-login timestamps display as not recorded.

## Files and verification

New runtime files: database/upgrade_administration.sql; includes/administration.php; admin/audit.php, users.php, permissions.php, security.php and settings.php. Changed integrations: config/db.php; includes/auth.php, functions.php, header.php, helpdesk.php and automation.php; auth/login.php, logout.php and register.php; admin/automation.php, assign_ticket.php, asset_detail.php and ticket_detail.php; requester/submit_ticket.php; knowledge_base.php; notifications.php; tools/automation_worker.php; assets/script.js.

Run from the project root:
```powershell
D:\php\php\php.exe tests/administration_test.php
node tests/administration_browser_test.js
```
The PHP test rolls back ticket changes and uses temporary account tables for the final-admin checks. The browser test creates a labeled account, exercises authentication and authorization, and restores original system settings and disables the test account in cleanup. Its real security and administration events remain auditable. Earlier automated workflow tests retain their own demonstration tickets as before.
