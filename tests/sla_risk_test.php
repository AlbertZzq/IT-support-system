<?php
require_once __DIR__ . '/../includes/triage.php';
$checks = 0;
function same_risk($expected, $actual, string $label): void {
    global $checks;
    $checks++;
    if ($expected !== $actual) { throw new RuntimeException($label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)); }
}
$now = new DateTimeImmutable('2026-11-19 12:00:00', new DateTimeZone('UTC'));
$base = ['ticket_id' => 1, 'status' => 'Assigned', 'priority_name' => 'High', 'due_date' => null, 'created_at' => '2026-11-19 10:00:00', 'assigned_to' => 2];
foreach ([86401 => 'On Track', 86400 => 'At Risk', 14401 => 'At Risk', 14400 => 'Urgent', 1 => 'Urgent', 0 => 'Overdue', -60 => 'Overdue'] as $seconds => $expected) {
    $ticket = array_replace($base, ['due_date' => $now->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format('Y-m-d H:i:s')]);
    same_risk($expected, sla_risk($ticket, $now), 'risk boundary ' . $seconds);
    same_risk($seconds, smart_priority($ticket, $now)['seconds_remaining'], 'shared time boundary');
    same_risk($expected === 'Overdue' ? 3 : 2, technician_ticket_workload($ticket, $now), 'same overdue definition for workload');
}
foreach ([null, '', '0000-00-00', 'not-a-date'] as $date) {
    same_risk('No Due Date', sla_risk(array_replace($base, ['due_date' => $date]), $now), 'neutral missing date');
}
foreach (['Resolved', 'Closed'] as $status) {
    $ticket = array_replace($base, ['status' => $status, 'due_date' => '2020-01-01']);
    same_risk('Completed', sla_risk($ticket, $now), 'completed old date');
    same_risk('No further action required.', triage_recommended_action($ticket, $now), 'completed action first');
    same_risk('Completed', triage_time_label($ticket, $now), 'no old overdue duration on completed ticket');
}
$dateOnly = array_replace($base, ['due_date' => '2026-11-19']);
same_risk('At Risk', sla_risk($dateOnly, $now), 'date-only 12 hours');
same_risk('Urgent', sla_risk($dateOnly, $now->setTime(20, 0)), 'date-only exactly 4 hours');
same_risk('Overdue', sla_risk($dateOnly, $now->modify('+1 day')->setTime(0, 0)), 'date-only midnight');
same_risk('Deadline reached', triage_time_label($dateOnly, $now->modify('+1 day')->setTime(0, 0)), 'exact deadline label');
same_risk('1m overdue', triage_time_label($dateOnly, $now->modify('+1 day')->setTime(0, 1)), 'one minute overdue label');
same_risk('Assign a technician.', triage_recommended_action(array_replace($base, ['assigned_to' => null]), $now), 'unassigned action');
same_risk('Ticket overdue. Assign a technician immediately.', triage_recommended_action(array_replace($dateOnly, ['assigned_to' => null]), $now->modify('+2 days')), 'overdue outranks unassigned');
same_risk('Deadline approaching. Review progress.', triage_recommended_action($dateOnly, $now->setTime(22, 0)), 'urgent action');
same_risk('High-priority issue. Review immediately.', triage_recommended_action(array_replace($base, ['priority_name' => 'Critical']), $now), 'critical action');
$epochTicket = array_replace($base, ['due_date' => '2026-11-19', 'deadline_epoch' => $now->getTimestamp() + 60, 'created_epoch' => $now->getTimestamp() - 3600]);
same_risk('Urgent', sla_risk($epochTicket, $now), 'database epochs override PHP timezone guesses');
same_risk(55, smart_priority($epochTicket, $now)['score'], 'same epoch used by scoring');
same_risk('Urgent', sla_risk($epochTicket, $now->setTimezone(new DateTimeZone('Europe/Berlin'))), 'server timezone does not change absolute comparisons');
$rows = [
    array_replace($base, ['ticket_id' => 1, 'due_date' => '2026-11-19 15:00:00']),
    array_replace($base, ['ticket_id' => 2, 'due_date' => '2026-11-18 10:00:00']),
    array_replace($base, ['ticket_id' => 3, 'due_date' => '2026-11-19 18:00:00']),
    array_replace($base, ['ticket_id' => 4, 'due_date' => '2026-11-18 09:00:00']),
    array_replace($base, ['ticket_id' => 5, 'due_date' => '2026-11-25']),
    array_replace($base, ['ticket_id' => 6]),
    array_replace($base, ['ticket_id' => 7, 'status' => 'Closed', 'due_date' => '2020-01-01']),
];
same_risk(['On Track' => 1, 'At Risk' => 1, 'Urgent' => 1, 'Overdue' => 2, 'No Due Date' => 1], sla_risk_counts($rows, $now), 'real active risk counts');
same_risk([4, 2, 1, 3], array_column(sla_risk_queue($rows, $now), 'ticket_id'), 'overdue then urgent then at risk; oldest deadline first');
echo "PASS: $checks SLA Risk checks\n";
