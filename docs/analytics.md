# Phase 6: Analytics & Reports

## Launch and demonstrate

1. Start Apache and MySQL in XAMPP and sign in as Administrator.
2. Open the existing Reports sidebar link: `/it_support_system/admin/reports.php`.
3. Start with Last 30 days. Choose a category or current owner and apply. Select a status, priority or category bar label to drill into the existing operational ticket table with those dimensions and the same creation dates.
4. Compare daily, weekly (Monday start) and monthly volume. Hover a point or use the keyboard period slider. Toggle series using the legend. Expand **View period data** for accessible exact values, including with JavaScript disabled.
5. Compare current risk and completed outcomes, then sort or search the technician table. Export any of the three reports without re-entering filters.

## Dates and cohorts

The server uses the existing Phase 3 database clock, not the browser clock.
Presets include today. Custom ranges are inclusive calendar dates of at most
366 days. SQL uses start midnight inclusive and next-day midnight exclusive.
Bucket keys at the edge of a week/month can begin before the requested range;
only events inside the range are counted. Known missing events are not imputed.

- KPIs, distributions, asset-ticket summaries, technician table and CSVs use **creation date**. Dimensions always describe current status, priority, category and owner. This is a current view of a creation cohort, not a historic snapshot.
- **Open** includes Submitted, Assigned and In Progress; In Progress is therefore a subset. Resolution rate = (currently Resolved + Closed) / distinct tickets in the cohort.
- **Time to first resolution** uses creation to the earliest valid outcome, including tickets subsequently reopened. Use the first recorded resolution event before any observed reopen. If absent, use the stored resolution time only on completed, never-reopened tickets with a plausible timestamp. Do not substitute closure or estimate missing times. Negative or future timestamps are not accepted. Means exclude unknowns; a real same-second resolution is zero.
- **Volume lines** count a ticket once for creation, first known resolution and first recorded closure respectively, on those event dates. A ticket created before the range can appear in the resolution/closure lines but not the KPI cohort. Repeated transitions do not inflate these counts.
- **Operational context** shows current escalation flags, number of reopens and latest resolutions in the last seven days within the selected creation cohort. The inventory panel is explicitly all current assets; linked asset counts use the cohort.

## SLA

For active tickets, group by due date/status in SQL and pass groups through
the existing Phase 3 risk helper using the same request clock. At-risk includes
Urgent but excludes Overdue. Active overdue tickets are not completed breaches.

For currently completed tickets use the latest valid resolution after the
last observed reopen (or stored valid resolution timestamp if needed). Compare
with the due date in effect at resolution: the old value of the next recorded
due-date change, otherwise the stored due date. Audit rows sharing a timestamp
are ordered by history ID. Meeting SLA means resolving **strictly before**
midnight following that due date. At the deadline is a breach.

SLA compliance = met / (met + breached). Completed records without a usable
resolution time or deadline show Unknown and are excluded. No observations
means N/A, not 100%. The trend groups these known completed outcomes by latest
resolution date, not creation date. It is not a chart of historical active risk.
No immutable risk snapshots exist; unaudited changes cannot be reconstructed.
If the stored reopen count exceeds the number of valid audited reopen events,
the first-resolution time and actor are unknown. In that case a recorded
final resolver is used only if the event matches the stored resolution time.
When multiple changes share a second, the database does not store a transaction
identifier; history ID supplies the observable order.

## Technician attribution

- **Assigned now**, **Active** and **In progress** come from current ownership.
- **Ever assigned** counts distinct cohort tickets either owned now or assigned in the audit log. Historical assignments store names rather than IDs; only unique matching technician names are used. Renamed accounts, absent events, or duplicate names can leave work unattributed.
- **First resolved** and mean resolution time credit the technician who performed the first audited resolution. **Closed** counts currently closed tickets for which the technician was the final resolver, not the requester who confirmed closure. Technician SLA credits the recorded final resolver. Unattributed work may contribute to organization totals but is never credited to the current owner by assumption.
- A current-owner filter restricts the ticket set. Another technician may appear in that set's performance table if they worked on those tickets. Table text search and sorting affect presentation only; the named dimension filters govern exports.

## Server and exports

This is a server-rendered PHP application, so no parallel REST service is
needed. All operations below run `require_role('Administrator')` before
querying, including direct downloads:

| GET route (relative to application root) | Result |
| --- | --- |
| `admin/reports.php` | Filtered dashboard |
| `admin/reports.php?range=7&group=day` | Last seven days; daily events |
| `admin/reports.php?range=custom&start=2026-11-01&end=2026-11-19&group=week` | Custom inclusive dates; Monday buckets |
| Same route with `export=tickets`, `export=sla`, or `export=technicians` | Streamed CSV with active dimension filters |

An optional `status` is a workflow label. `priority`, `category` and
`technician` must be existing IDs in the supplied filter lists. Invalid
parameters return HTTP 400. Report data is calculated using parameterized
queries, a connection-local indexed temporary result with one row per ticket,
and grouped aggregates. No permanent tables, indexes or migrations are added.
The reporting transaction is scoped to the request. Only chart aggregates
are sent to the browser. CSV ticket/SLA rows are read with an unbuffered PDO
cursor; technician output has one row per relevant account. CSVs have normal
rectangular headers, UTF-8, formula-neutralized text, database generation
time and filters. Empty ticket/SLA exports contain just the header.

## Validation

Run from the project root with XAMPP and the existing demo accounts:

```powershell
D:\php\php\php.exe tests/analytics_test.php
node tests/analytics_browser_test.js
```

The PHP test uses only connection-local fixture tables for boundary cases,
reopens, same-window and earlier-created tickets, post-resolution deadline
changes, reassignment, missing outcomes and CSV escaping. The browser test
independently queries the live MariaDB data to check KPIs, queue drill-down
counts and export contents; it also checks role isolation, validation, empty
results, chart controls, technician search/sort and responsive layouts. Neither
Phase 6 test creates tickets in the real database. Older workflow/KB regression
suites intentionally retain their own labeled demonstration records.

This implementation targets local XAMPP MariaDB 10.4 and PHP 8. It has not
been benchmarked on a production-scale dataset. Ticket data is not a measure
of individual productivity, time spent actively working, or historical staffing.
