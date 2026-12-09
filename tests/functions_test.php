<?php

require_once __DIR__ . '/../includes/functions.php';

function assertSameValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}. Expected '{$expected}', got '{$actual}'.\n");
        exit(1);
    }
}

$today = new DateTimeImmutable('2026-05-29');

assertSameValue('Completed', calculate_sla_status('Resolved', '2026-05-20', $today), 'resolved tickets are completed');
assertSameValue('Overdue', calculate_sla_status('In Progress', '2026-05-28', $today), 'past-due active tickets are overdue');
assertSameValue('Close to Due', calculate_sla_status('Assigned', '2026-05-31', $today), 'tickets due within two days are close to due');
assertSameValue('On Time', calculate_sla_status('Submitted', '2026-06-10', $today), 'future tickets are on time');
assertSameValue(true, technician_can_set_status('Assigned', 'In Progress'), 'technicians can begin assigned work');
assertSameValue(true, technician_can_set_status('Assigned', 'Resolved'), 'technicians can complete assigned work directly');
assertSameValue(true, technician_can_set_status('In Progress', 'Resolved'), 'technicians can resolve active work');
assertSameValue(false, technician_can_set_status('Resolved', 'Closed'), 'technicians cannot close tickets');
assertSameValue('Critical', suggest_priority_from_impact_urgency('High', 'High'), 'high impact and high urgency becomes critical');
assertSameValue('High', suggest_priority_from_impact_urgency('High', 'Medium'), 'high impact and medium urgency becomes high');
assertSameValue('Medium', suggest_priority_from_impact_urgency('Medium', 'Medium'), 'medium impact and urgency becomes medium');
assertSameValue('Low', suggest_priority_from_impact_urgency('Low', 'Low'), 'low impact and urgency becomes low');
assertSameValue(true, ticket_should_escalate('Critical', 'On Time'), 'critical tickets should be eligible for escalation');
assertSameValue(true, ticket_should_escalate('Medium', 'Overdue'), 'overdue tickets should be eligible for escalation');
assertSameValue(false, ticket_should_escalate('Medium', 'On Time'), 'normal on-time tickets should not be escalated');
assertSameValue('In Progress', reopen_target_status(2), 'assigned reopened tickets return to in progress');
assertSameValue('Submitted', reopen_target_status(null), 'unassigned reopened tickets return to submitted');
assertSameValue('Under Repair', asset_status_after_ticket_resolution('In Progress', 'Active'), 'active assets become under repair while work is in progress');
assertSameValue('Active', asset_status_after_ticket_resolution('Resolved', 'Under Repair'), 'under repair assets return active when ticket is resolved');
assertSameValue('Retired', asset_status_after_ticket_resolution('Resolved', 'Retired'), 'retired assets stay retired after ticket resolution');
assertSameValue('complete', workflow_step_class('In Progress', 'Assigned'), 'previous workflow steps are complete');
assertSameValue('active', workflow_step_class('In Progress', 'In Progress'), 'current workflow step is active');
assertSameValue('pending', workflow_step_class('In Progress', 'Resolved'), 'future workflow steps are pending');
assertSameValue('100%', progress_width(8, 4), 'progress bars cap at one hundred percent');
assertSameValue('0%', progress_width(0, 4), 'empty progress bars stay at zero percent');
assertSameValue('50%', progress_width(2, 4), 'progress bars calculate proportional width');
assertSameValue('2 day(s) old', ticket_age_label('2026-05-27 08:00:00', $today), 'ticket age uses created date');
assertSameValue('Due in 2 day(s)', due_date_label('2026-05-31', $today), 'future due date shows days remaining');
assertSameValue('1 day(s) late', due_date_label('2026-05-28', $today), 'past due date shows days late');
assertSameValue('Start investigation', ticket_next_action('Assigned', 'On Time', null), 'assigned tickets need investigation');
assertSameValue('Update immediately', ticket_next_action('In Progress', 'Overdue', 2), 'overdue technician tickets need immediate update');
assertSameValue('Assign technician', ticket_next_action('Submitted', 'On Time', null), 'submitted unassigned tickets need assignment');
assertSameValue('Ready to close', ticket_next_action('Resolved', 'Completed', 2), 'resolved tickets are ready to close');

$local = new DateTimeImmutable('2026-05-29 23:55:00', new DateTimeZone('-07:00'));
assertSameValue('2026-06-03', default_due_date('Medium', $local), 'default deadline uses database calendar day');
assertSameValue('Due in 1 day(s)', due_date_label('2026-05-30', $local->setTime(0,0)), 'deadline label uses calendar timezone');
echo "PASS: shared helper behavior\n";
