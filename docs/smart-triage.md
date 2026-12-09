# Smart Triage: Phases 1-3

Rule-based decision support for the existing PHP/MySQL helpdesk. No AI,
automatic assignment, extra roles, new framework or database migration.

## Existing Features Reused

Tickets, priority names, due dates, creation timestamps, technician ownership,
reopened counts and escalation flags are read from the existing database.
Existing role sessions, permissions, CSRF checks, assignment POST handler,
comments, status transitions and audit history remain in use. Requesters can
see SLA Risk on their own ticket but not Smart Scores or workload analysis.

## Smart Priority

Only Submitted, Assigned and In Progress tickets are scored.

| Component | Points |
| --- | --- |
| Critical / High / Medium / Low | 40 / 25 / 15 / 5 |
| Deadline reached or passed | 35 |
| Otherwise, up to 4 hours remaining | 30 |
| Otherwise, up to 24 hours remaining | 20 |
| Otherwise, up to 72 hours remaining | 10 |
| Open for strictly more than 72 hours | 10 |
| Unassigned / reopened / escalated | 10 each |

Exactly one deadline bonus is applied. Missing/invalid dates receive none.
Final score is `min(100, sum of components)`. Expand a score to see its actual
components; totals above 100 explicitly show the subtotal and cap. No stored
priority or status is overwritten. Resolved/Closed tickets have no active score.

The administrator queue sorts by score descending, deadline ascending, creation
time ascending, then ticket ID. Missing dates sort last within the same score.
Its independent filters are All Active, High Score (>=70), At Risk (includes
Urgent but excludes Overdue), Overdue and Unassigned. Existing ticket-table
filters are separate and retain their calendar-based SLA meanings.

Example from the existing data: ticket #6, Email quarantine blocking vendor
messages, scores 95: Critical 40 + overdue 35 + age over 72 hours 10 + escalated
10. This is a time-dependent snapshot, not a hardcoded demonstration value.

## Technician Recommendation

Each active owned ticket contributes a status component once: Assigned +1 or
In Progress +2. An owned Submitted ticket also contributes +1. Add High +1 or
Critical +2, and overdue +1. Resolved/Closed work contributes zero.

Rank by total workload ascending, active ticket count ascending, then user ID
ascending. Existing Technician-role users are the eligible set. The inspected
schema has no active/inactive, skills or availability fields, so no such
attributes are fabricated. Non-technician accounts are excluded. An empty set
shows a clear message. Unassigned tickets contribute to nobody's workload.

The recommendation reflects actual current ownership, including the selected
ticket if already assigned. It is not a hypothetical post-reassignment forecast.
The administrator may choose any eligible technician through the original form;
merely opening it does not assign a ticket or write history. Workload is fetched
again on each request after assignment/status changes.

At verification, Sam Technician had 2 active tickets and workload 5, Casey had
2 and 9, Taylor had 3 and 10. Sam was recommended. These values change with data.

## SLA Risk and Time Handling

| Risk | Remaining time |
| --- | --- |
| On Track | More than 24 hours |
| At Risk | More than 4 hours, up to and including 24 hours |
| Urgent | More than zero, up to and including 4 hours |
| Overdue | Zero or negative |
| Completed | Resolved or Closed, regardless of date |
| No Due Date | Active ticket with missing/invalid date |

The existing `tickets.due_date` is a non-null MySQL DATE, not a timestamp. Its
whole calendar day is available: a due date of November 19 ends at November 20
00:00 in the database's timezone. This preserves the existing rule that a
ticket is overdue only after its due day. No hour picker or schema change was
introduced. Missing dates are supported defensively by the shared functions
and unit tests even though the normal form/database require a date.

All new calculations use one MySQL clock snapshot per request. SQL converts
stored creation/deadline values to epochs, preserving the database's timezone
and daylight-saving interpretation. The clock's offset is shown with the
snapshot. PHP's pre-existing global timezone is not changed. Existing SLA
calculations on touched dashboards/detail receive the same database day.

Smart Score, SLA Risk, workload overdue bonuses and suggested actions share
the same clock/deadline helper. Remaining durations round up to a minute for
display only; comparisons use seconds. Pages recalculate on load/Refresh, not
through polling. A page left open is a labeled snapshot and must be refreshed
to see time or data changes. Scores are never cached in permanent columns.

The dashboard overview counts active tickets and lists up to five overdue,
urgent and at-risk tickets, in that severity order and then by deadline, creation
time and ID. Reports use the same counts. The technician queue remains scoped
to that technician and orders active work by score before completed work.

Suggested action precedence: Completed, Overdue, Urgent, Critical, Unassigned,
Escalated, At Risk, routine progress. Urgent/overdue/critical unassigned work
explicitly recommends assignment. These messages never change workflow state.

## Files Changed

- `includes/triage.php`: shared calculations and read-only database helpers (new).
- `includes/sla_risk_overview.php`: shared overview presentation (new).
- `includes/functions.php`: load helpers, database epochs on ticket detail, timezone-aware injected SLA day.
- `includes/ui.php`: escaped score explanation and risk badge rendering.
- `includes/ticket_view.php`: small risk/score/action fields in existing detail layout.
- `includes/header.php`: stylesheet cache version.
- `admin/dashboard.php`: Smart Triage queue, filters and risk overview; replace duplicate legacy urgency card.
- `admin/assign_ticket.php`: advisory recommendation beside the unchanged assignment form.
- `admin/ticket_detail.php`: consistent database day for existing SLA hint.
- `admin/reports.php`: shared risk counts.
- `technician/dashboard.php`: scoped score ordering, risk and suggested action.
- `requester/dashboard.php`: only align existing SLA calendar calculations with the database day.
- `assets/workspace.css`: small scoped triage styles and responsive layout.
- `tests/smart_triage_test.php`, `tests/technician_workload_test.php`, `tests/sla_risk_test.php`: deterministic calculation tests (new).
- `tests/triage_database_test.php`: live read checks and rollback-only recalculation fixture (new).
- `tests/smart_triage_browser_test.js`: browser workflow and integration test (new).
- `README.md`, `docs/smart-triage.md`: setup/testing/demo documentation.

No authentication code, database schema, login routes or workflow handlers were
replaced. The new views use existing authorized routes.

## Tests

Run from the project root with XAMPP Apache/MySQL started. Use the local PHP
executable if `php` is not on PATH. Browser tests use the existing Playwright
dependency and demo credentials; MySQL CLI checks use the local root account.

```powershell
php tests/smart_triage_test.php
php tests/technician_workload_test.php
php tests/sla_risk_test.php
php tests/triage_database_test.php
node tests/smart_triage_browser_test.js
node tests/role_sessions_test.js
node tests/helpdesk_workspace_test.js
node tests/ui_design_test.js
node tests/ui_controls_test.js
```

Pure tests cover 52 scoring, 15 workload and 45 risk/time-boundary checks. The
database test independently verifies counts/workload, eligibility and scoring
consistency, then rolls back its own fixture. Rollbacks may leave harmless
auto-increment gaps. Browser workflow tests create clearly labeled tickets and
leave them Closed, retaining their history for inspection; they do not reset
the database. If a browser test fails early, inspect its labeled fixture before
rerunning. The Smart Triage test accepts `TRIAGE_TEST_TICKET_ID` only to resume
its own still-Submitted fixture. Screenshots go to `tests/artifacts/triage/`.

## Class Demonstration

1. In a normal tab, sign in as Requester and create a High-priority ticket due today.
2. In another tab, sign in as Administrator. Find it under Smart Triage and expand its score.
3. Show SLA Risk and its due-time explanation. Try High Score, At Risk and Unassigned filters.
4. Open its existing assignment page. Explain real weighted workloads and the tie-break rule.
5. Choose a technician manually, including a non-recommended alternative if desired. Confirm assignment.
6. Refresh the queue: the unassigned bonus disappears and workload changes.
7. Sign in as that Technician, start work, comment and resolve with a resolution note.
8. Refresh the Requester tab and close the resolved ticket.
9. Show history, Completed risk, removal from active triage/workload and matching Reports counts.

The system is advisory and date-granularity only. It does not auto-assign,
auto-escalate, notify externally or continuously refresh an unattended page.
