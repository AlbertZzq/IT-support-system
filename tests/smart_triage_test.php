<?php
require_once __DIR__ . '/../includes/triage.php';
$checks = 0;
function same($expected, $actual, string $label): void {
    global $checks;
    $checks++;
    if ($expected !== $actual) { throw new RuntimeException($label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)); }
}
$now = new DateTimeImmutable('2026-11-19 12:00:00', new DateTimeZone('UTC'));
$base = ['ticket_id' => 1, 'status' => 'Assigned', 'priority_name' => 'High', 'due_date' => null,
    'created_at' => '2026-11-19 11:00:00', 'assigned_to' => 2, 'reopened_count' => 0, 'escalated' => 0];
foreach (['Critical' => 40, 'High' => 25, 'Medium' => 15, 'Low' => 5] as $priority => $points) {
    same($points, smart_priority(array_replace($base, ['priority_name' => $priority]), $now)['score'], $priority . ' base');
}
foreach ([-60 => 35, 0 => 35, 1 => 30, 14400 => 30, 14401 => 20, 86400 => 20, 86401 => 10, 259200 => 10, 259201 => 0] as $seconds => $bonus) {
    $ticket = array_replace($base, ['due_date' => $now->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format('Y-m-d H:i:s')]);
    $result = smart_priority($ticket, $now);
    same(25 + $bonus, $result['score'], 'deadline ' . $seconds);
    same($result['subtotal'], array_sum(array_column($result['reasons'], 'points')), 'explanation total');
    same($bonus > 0 ? 2 : 1, count($result['reasons']), 'only one deadline bonus');
}
same(25, smart_priority(array_replace($base, ['created_at' => '2026-11-16 12:00:00']), $now)['score'], 'exactly 72 hours old');
same(35, smart_priority(array_replace($base, ['created_at' => '2026-11-16 11:59:59']), $now)['score'], 'over 72 hours old');
foreach (['assigned_to' => null, 'reopened_count' => 3, 'escalated' => 1] as $field => $value) {
    same(35, smart_priority(array_replace($base, [$field => $value]), $now)['score'], $field . ' bonus once');
}
$capped = smart_priority(array_replace($base, ['priority_name' => 'Critical', 'due_date' => '2026-11-18',
    'created_at' => '2026-11-01 00:00:00', 'assigned_to' => null, 'reopened_count' => 1, 'escalated' => 1]), $now);
same(100, $capped['score'], '100 point cap');
same(115, $capped['subtotal'], 'uncapped explanation');
same(115, array_sum(array_column($capped['reasons'], 'points')), 'capped reasons are honest');
foreach ([null, '', '0000-00-00', 'invalid', '2026-02-30'] as $date) {
    same(25, smart_priority(array_replace($base, ['due_date' => $date]), $now)['score'], 'missing/invalid deadline');
}
$dated = array_replace($base, ['due_date' => '2026-11-19']);
same(43200, smart_priority($dated, $now)['seconds_remaining'], 'DATE includes entire due day');
same(0, smart_priority($dated, $now->modify('+12 hours'))['seconds_remaining'], 'DATE deadline at next midnight');
foreach (['Resolved', 'Closed'] as $status) {
    same(null, smart_priority(array_replace($base, ['status' => $status, 'due_date' => '2020-01-01']), $now)['score'], 'completed not scored');
}
$rows = [
    array_replace($base, ['ticket_id' => 4, 'due_date' => null]),
    array_replace($base, ['ticket_id' => 3, 'due_date' => '2026-11-26']),
    array_replace($base, ['ticket_id' => 2, 'due_date' => '2026-11-25', 'created_at' => '2026-11-18 11:00:00']),
    array_replace($base, ['ticket_id' => 1, 'due_date' => '2026-11-25', 'created_at' => '2026-11-18 10:00:00']),
    array_replace($base, ['ticket_id' => 5, 'priority_name' => 'Critical']),
    array_replace($base, ['ticket_id' => 6, 'status' => 'Resolved']),
    array_replace($base, ['ticket_id' => 7, 'status' => 'Closed']),
];
same([5, 1, 2, 3, 4], array_column(sort_smart_tickets($rows, $now), 'ticket_id'), 'score, due, created sorting and completed exclusion');
same(7, count(sort_smart_tickets($rows, $now, false)), 'optional completed rows retained for existing queues');
same('High', $base['priority_name'], 'source priority untouched');
same('Assigned', $base['status'], 'source status untouched');
echo "PASS: $checks Smart Priority checks\n";
