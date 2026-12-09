<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/functions.php';
$pdo = db();
$now = triage_clock($pdo);
$checks = 0;
function db_check(bool $condition, string $label): void {
    global $checks;
    $checks++;
    if (!$condition) { throw new RuntimeException($label); }
}
$tickets = triage_tickets($pdo);
$eligible = technicians($pdo);
$ranked = rank_technicians($eligible, $tickets, $now);
$expected = $pdo->query("SELECT u.user_id, u.full_name,
    SUM(CASE WHEN t.status IN ('Submitted','Assigned','In Progress') THEN 1 ELSE 0 END) active_tickets,
    SUM(CASE WHEN t.status IN ('Submitted','Assigned','In Progress') THEN
        (CASE WHEN t.status = 'In Progress' THEN 2 ELSE 1 END)
        + (CASE p.priority_name WHEN 'High' THEN 1 WHEN 'Critical' THEN 2 ELSE 0 END)
        + (CASE WHEN t.due_date < CURDATE() THEN 1 ELSE 0 END) ELSE 0 END) workload_score
    FROM users u JOIN roles r ON r.role_id = u.role_id AND r.role_name = 'Technician'
    LEFT JOIN tickets t ON t.assigned_to = u.user_id LEFT JOIN priorities p ON p.priority_id = t.priority_id
    GROUP BY u.user_id, u.full_name ORDER BY workload_score, active_tickets, u.user_id")->fetchAll();
foreach ($expected as &$row) { foreach (['user_id', 'active_tickets', 'workload_score'] as $key) { $row[$key] = (int) $row[$key]; } }
unset($row);
db_check($expected === $ranked, 'Actual MySQL workload does not match the independent SQL aggregate');
$nonTechnicianIds = $pdo->query("SELECT u.user_id FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.role_name <> 'Technician'")->fetchAll(PDO::FETCH_COLUMN);
db_check(!array_intersect($nonTechnicianIds, array_column($ranked, 'user_id')), 'Ineligible role included in recommendations');
$expectedOverdue = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status NOT IN ('Resolved','Closed') AND due_date < CURDATE()")->fetchColumn();
db_check(sla_risk_counts($tickets, $now)['Overdue'] === $expectedOverdue, 'DATE deadline must agree with the existing database overdue rule');
foreach ($tickets as $ticket) {
    $detail = get_ticket($pdo, (int) $ticket['ticket_id']);
    db_check(smart_priority($ticket, $now) === smart_priority($detail, $now), 'Dashboard and detail scoring differ');
    db_check(sla_risk($ticket, $now) === sla_risk($detail, $now), 'Dashboard and detail risk differ');
}
foreach ($eligible as $tech) {
    foreach (triage_tickets($pdo, (int) $tech['user_id']) as $ticket) {
        db_check((int) $ticket['assigned_to'] === (int) $tech['user_id'], 'Technician data scope leaked another assignment');
    }
}
$originalCount = count($tickets);
$pdo->beginTransaction();
try {
    $categoryId = (int) $pdo->query('SELECT MIN(category_id) FROM categories')->fetchColumn();
    $priorityId = (int) $pdo->query("SELECT priority_id FROM priorities WHERE priority_name = 'High'")->fetchColumn();
    $requesterId = (int) $pdo->query("SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='Requester' ORDER BY u.user_id LIMIT 1")->fetchColumn();
    $stmt = $pdo->prepare("INSERT INTO tickets (title,description,category_id,priority_id,requester_id,due_date,created_at) VALUES ('Rollback triage fixture','Transaction-only fixture',?,?,?,?,DATE_SUB(NOW(), INTERVAL 4 DAY))");
    $stmt->execute([$categoryId, $priorityId, $requesterId, $now->format('Y-m-d')]);
    $id = (int) $pdo->lastInsertId();
    $before = smart_priority(get_ticket($pdo, $id), $now);
    $techId = (int) $eligible[0]['user_id'];
    $beforeWork = array_column(rank_technicians($eligible, triage_tickets($pdo), $now), null, 'user_id')[$techId];
    $pdo->prepare("UPDATE tickets SET status='Assigned', assigned_to=? WHERE ticket_id=?")->execute([$techId, $id]);
    $after = smart_priority(get_ticket($pdo, $id), $now);
    db_check($before['score'] - $after['score'] === 10, 'Assignment must remove the unassigned bonus on next read');
    $afterWork = array_column(rank_technicians($eligible, triage_tickets($pdo), $now), null, 'user_id')[$techId];
    db_check($afterWork['active_tickets'] === $beforeWork['active_tickets'] + 1, 'Assignment workload count did not refresh');
    db_check($afterWork['workload_score'] === $beforeWork['workload_score'] + 2, 'High assigned work must add two points before overdue');
    $pdo->prepare("UPDATE tickets SET due_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY), reopened_count=1, escalated=1 WHERE ticket_id=?")->execute([$id]);
    $changed = get_ticket($pdo, $id);
    db_check(sla_risk($changed, $now) === 'Overdue', 'Due-date update not recalculated');
    db_check(smart_priority($changed, $now)['score'] === 90, 'Real changes to due date/reopen/escalation not recalculated');
    $pdo->prepare("UPDATE tickets SET status='Resolved' WHERE ticket_id=?")->execute([$id]);
    db_check(!in_array($id, array_column(sort_smart_tickets(triage_tickets($pdo), $now), 'ticket_id'), true), 'Completed fixture remains in triage');
    db_check(array_column(rank_technicians($eligible, triage_tickets($pdo), $now), null, 'user_id')[$techId] === $beforeWork, 'Resolution did not remove active workload');
} finally {
    $pdo->rollBack();
}
db_check((int) $pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn() === $originalCount, 'Fixture rollback failed');
echo "PASS: $checks database consistency/eligibility/recalculation checks; fixture rolled back\n";
echo 'CURRENT RECOMMENDATION: ' . json_encode($ranked[0] ?? null) . PHP_EOL;
