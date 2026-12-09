# System architecture

**Deployment:** PHP 8.2 server-rendered pages run inside Apache. MariaDB persists operational data. CSS and browser JavaScript handle layout, suggestions and interactive reports; there is no separate frontend server or general-purpose REST API.

```mermaid
flowchart LR
  Browser --> Apache
  Apache --> Role[Role session and live user check]
  Role --> Pages[Requester / technician / administrator PHP]
  Pages --> DB[(MariaDB)]
  Pages --> Files[Validated uploads and scoped downloads]
  DB --> History[Ticket history and audit trigger]
  Pages --> Jobs[Durable automation jobs]
  Worker[CLI deadline scanner and retry worker] --> Jobs
  Jobs --> DB
  DB --> Views[Personal notifications / analytics / audit]
  Views --> Browser
```

| Boundary | Implementation |
|---|---|
| Identity | Public login verifies the database account, then rotates the role session ID. Existing legacy hashes can be upgraded on successful login. New accounts use password_hash. ADMINSESSID, TECHSESSID and REQUESTERSESSID are independent; an unprivileged cookie is not an admin identity. |
| Authorization | Role routes require their matching live user, active flag, role and session version. Shared article/inbox/download controllers select and validate the role; tickets and files also require ownership, assignment or admin access. Forms use CSRF tokens; output is escaped. |
| Data | roles/users, categories/priorities, tickets/assets, comments/internal_notes, ticket_history, knowledge_base/kb_feedback, automation_rules/jobs, notifications, legacy notification_reads, audit_events and system_settings. Ticket history records the change; the audit trigger records a redacted administrative event. |
| Workflow | Submitted → Assigned → In Progress → Resolved → Closed. Staff record resolution; the requester can confirm or reopen with a reason. Internal notes and staff-only events are not requester communications. |
| Triage | Rule-based, not AI. Smart Score is computed from stored priority, deadline, age, missing owner, reopen and escalation; it is not a silent priority-field rewrite. Technician suggestions use current eligible workload with stable tie-breaks. Auto-assign is optional and initially off; existing/manual assignments are not overwritten. |
| Time | Dates cover the whole due day. The database clock anchors deadlines, scoring and report windows. Coarse SLA badges and the narrower warning/urgent thresholds answer different questions. Resolved/closed tickets are not active breaches. |
| Delivery | History and job intent commit with the ticket. After commit, an inline pass handles prompt delivery. The CLI worker evaluates deadlines and retries independently of a browser, with a per-database lock. Unique event and recipient keys prevent duplicate notices for the same cycle. |
| Reports | Admin-only SQL cohorts, connection-local temporary tables and PHP calculations serve the same page and CSV. Resolution and volume times have different windows; see docs/analytics.md. |
| Administration | Account deactivation and role changes revoke stale sessions; audit filters, pagination and CSV are administrator-only. Audit records have no application edit UI. The worker applies the existing 180-day audit retention; DB administrators are still privileged. |

**Source map:** `config/db.php` selects PDO settings; `includes/auth.php` and `functions.php` manage sessions, checks and shared workflow helpers. `includes/triage.php`, `knowledge.php`, `analytics.php`, `automation.php` and `administration.php` own the domain logic. Role folders expose server-rendered routes. The requester suggestion route, notification preview and CSV exports reuse backend access checks. Local CLI tooling lives under `tools/`. Apache denies web requests to these internals.
