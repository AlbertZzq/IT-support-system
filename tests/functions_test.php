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
assertSameValue(true, technician_can_set_status('In Progress', 'Resolved'), 'technicians can resolve active work');
assertSameValue(false, technician_can_set_status('Resolved', 'Closed'), 'technicians cannot close tickets');

echo "PASS: shared helper behavior\n";
