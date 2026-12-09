# Phase 7: Automation and personal inboxes

## Install on XAMPP

1. Start Apache and MySQL. With the site offline to other users during upgrade, run these from the project root:
   ```powershell
   D:\php\php\php.exe tools/install_automation.php
   D:\php\php\php.exe tools/automation_worker.php
   .\tools\install_automation_task.ps1
   ```
   The PHP installer applies the additive MariaDB migration and imports existing personal notifications and read flags once. Do not reimport database.sql on an existing database. For a fresh installation, run the installer **after** the normal project database setup.
2. The Windows task runs once per minute as the signed-in Windows user, without an open browser. The machine must be awake and MySQL running. On another installation pass `-PhpExe C:\xampp\php\php.exe`, and for a classroom database pass `-DatabaseName it_support_demo_class -TaskName HelpdeskClassroom`. Existing tasks are not replaced. Use Task Scheduler to disable/remove **INFO4190 IT Support Automation**, or check `Get-ScheduledTaskInfo -TaskName 'INFO4190 IT Support Automation'`. A manual CLI run is a single pass, not a scheduler.
3. Sign in as Administrator and open **Automation**. Auto Assign starts off to preserve manual triage. Other rules start on. Toggle auto assignment on for a demo; toggle it back off before older manual-workflow regression tests.

## Demo with three roles

- Requester: create a new ticket. Administrator: find its creation notice (critical tickets called out) and execution history. With automatic assignment enabled, see the selected technician and automated status and ownership events in the ticket timeline.
- Technician: sign in as the **actual selected owner**, not necessarily Taylor. Open the bell, follow the ticket, post a public comment and update status. Requester: view the comment and status notices. Staff-only notes never create public alerts. Requester replies notify the owner. Reassignment notifies the new technician and requester. A former technician's old personal notices are retained, but following the link still requires current ticket access.
- Use the bell for the inbox or the adjacent disclosure for four recent notices. Filter by type or unread, mark one read/unread, or mark all your own read. Polling pauses in hidden tabs; it does not run the worker.
- Set an active test ticket due today or yesterday. Run the CLI checker twice. See one warning or breach for that cycle in history, not two. Resolve it and scan again: no new alert. Reopen or change its deadline to start a new cycle.
- Administrator: inspect **Automation** for enabled state, trigger, last result and paginated executions. Click a rule to filter history. Clearing auto assignment does not undo completed assignments. Existing submitted tickets are not bulk assigned.

## Rules and durability

Ticket events are queued in the same transaction as the audit entry, with the owner at event time. Creation and escalation notices to administrators are always on. Public comment alerts do not copy the text. No email is sent; there is no SMTP integration. Automatic assignment uses the original Smart Triage workload weights, then active ticket count and user ID for ties. The category and priority are available, but there is no skills/availability registry; a category is not evidence of technician expertise. Assignment serializes on the rule and ticket, never overrides an existing or earlier manual assignment, and records the requester as initiating user with an explicit automation flag. Without an eligible technician the ticket remains submitted and administrators receive a review notice.

After commit a small inline pass serves immediate updates. The standalone worker checks active deadlines and drains up to 250 queued jobs per pass. Each job locks its record and ticket, writes notifications and completion together, and checks rule state again. Event and recipient uniqueness prevent duplicate delivery. A failed action rolls back separately from the original ticket, is logged with a safe message, alerts administrators and retries after a minute (up to five attempts). Terminal failures remain visible for manual investigation. If the database itself is offline, delivery resumes when it is available. No permanent records are pruned; history and inbox are paginated.

SLA uses the existing database clock and Phase 3 deadline at midnight after the due day. Warning covers At Risk (24h) and Urgent (4h); breach covers Overdue. Completed tickets are excluded. Cycle identity includes ticket, due date, reopen count and last logged deadline change, so even a date changed away and back is a new cycle. Warnings missed during downtime are not fabricated after breach. SLA actions never change priority or status.

## HTTP and storage

- GET `notifications.php?role=Requester` (or Technician/Administrator): personal inbox; optional view=unread, type and page. Add preview=1 for the private JSON count and recent items.
- POST same route: action=read/unread plus event_key, or action=read_all. A valid CSRF token and authenticated role session are required. The server supplies the user ID.
- GET `admin/automation.php`: rule management and history; optional rule and page. POST rule, enabled (0/1), and CSRF token. Administrator only.
- New tables: automation_rules, automation_jobs (durable queue and execution history), notifications. ticket_history.automated marks engine-generated events. The old notification_reads table is preserved.
- Test: `D:\php\php\php.exe tests/automation_test.php` runs connection-local database fixtures, including an intentional delivery failure. Existing browser regressions create their own demo records. No cloud services or frontend build required.
