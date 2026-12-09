<?php
require_once __DIR__ . '/../includes/triage.php';
$checks = 0;
function same_workload($expected, $actual, string $message): void {
    global $checks;
    $checks++;
    if ($expected !== $actual) { throw new RuntimeException($message . ': ' . var_export($actual, true)); }
}
$now = new DateTimeImmutable('2026-11-19 12:00:00', new DateTimeZone('UTC'));
$base = ['status' => 'Assigned', 'priority_name' => 'Medium', 'due_date' => null, 'assigned_to' => 1];
same_workload(1, technician_ticket_workload($base, $now), 'assigned status counted once');
same_workload(2, technician_ticket_workload(array_replace($base, ['status' => 'In Progress']), $now), 'in progress replaces assigned status points');
same_workload(2, technician_ticket_workload(array_replace($base, ['priority_name' => 'High']), $now), 'high bonus');
same_workload(3, technician_ticket_workload(array_replace($base, ['priority_name' => 'Critical']), $now), 'critical bonus');
same_workload(5, technician_ticket_workload(array_replace($base, ['status' => 'In Progress', 'priority_name' => 'Critical', 'due_date' => '2026-11-18']), $now), 'weighted active overdue');
same_workload(2, technician_ticket_workload(array_replace($base, ['due_date' => '2026-11-19 12:00:00']), $now), 'exact deadline overdue');
same_workload(1, technician_ticket_workload(array_replace($base, ['due_date' => '2026-11-19']), $now), 'due day not overdue');
same_workload(1, technician_ticket_workload(array_replace($base, ['status' => 'Submitted']), $now), 'assigned ownership before work starts');
foreach (['Resolved', 'Closed'] as $status) {
    same_workload(0, technician_ticket_workload(array_replace($base, ['status' => $status, 'priority_name' => 'Critical', 'due_date' => '2020-01-01']), $now), 'completed excluded');
}
$eligible = [['user_id' => 3, 'full_name' => 'Third'], ['user_id' => 1, 'full_name' => 'First'], ['user_id' => 2, 'full_name' => 'Second']];
$tickets = [$base, $base,
    array_replace($base, ['assigned_to' => 2, 'status' => 'In Progress']),
    array_replace($base, ['assigned_to' => 3, 'status' => 'In Progress']),
    array_replace($base, ['assigned_to' => 99, 'priority_name' => 'Critical']),
    array_replace($base, ['assigned_to' => 2, 'status' => 'Closed']),
    array_replace($base, ['assigned_to' => null]),
];
$ranked = rank_technicians($eligible, $tickets, $now);
same_workload([2, 3, 1], array_column($ranked, 'user_id'), 'ties: active count then user id');
same_workload([1, 1, 2], array_column($ranked, 'active_tickets'), 'only active assigned records');
same_workload([2, 2, 2], array_column($ranked, 'workload_score'), 'weighted totals');
same_workload([], rank_technicians([], $tickets, $now), 'no eligible technicians');
same_workload([1, 2, 3], array_column(rank_technicians($eligible, [], $now), 'user_id'), 'empty workload deterministic');
echo "PASS: $checks technician workload checks\n";
