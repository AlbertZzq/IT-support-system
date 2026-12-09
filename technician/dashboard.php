<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Technician');
$pdo = db();
$userId = current_user()['user_id'];
$status = trim($_GET['status'] ?? '');
$priority = trim($_GET['priority'] ?? '');
$slaFilter = trim($_GET['sla'] ?? '');

$stmt = $pdo->prepare(
    'SELECT t.*, c.category_name, p.priority_name, r.full_name requester_name
     FROM tickets t
     JOIN categories c ON c.category_id = t.category_id
     JOIN priorities p ON p.priority_id = t.priority_id
     JOIN users r ON r.user_id = t.requester_id
     WHERE t.assigned_to = ?
       AND (? = "" OR t.status = ?)
       AND (? = "" OR p.priority_name = ?)
     ORDER BY t.due_date, t.created_at DESC'
);
$stmt->execute([$userId, $status, $status, $priority, $priority]);
$tickets = $stmt->fetchAll();
if ($slaFilter !== '') {
    $tickets = array_values(array_filter($tickets, fn($ticket) => calculate_sla_status($ticket['status'], $ticket['due_date']) === $slaFilter));
}
$allStmt = $pdo->prepare('SELECT status, due_date FROM tickets WHERE assigned_to = ?');
$allStmt->execute([$userId]);
$allTickets = $allStmt->fetchAll();
$inProgress = count(array_filter($allTickets, fn($ticket) => $ticket['status'] === 'In Progress'));
$overdue = count(array_filter($allTickets, fn($ticket) => calculate_sla_status($ticket['status'], $ticket['due_date']) === 'Overdue'));

$pageTitle = 'Technician Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Technician dashboard</p><h1>Assigned workload</h1></div></div>
<div class="cards">
    <div class="card"><strong>Total assigned</strong><span><?= count($allTickets) ?></span></div>
    <div class="card"><strong>In progress</strong><span><?= $inProgress ?></span></div>
    <div class="card"><strong>Overdue</strong><span><?= $overdue ?></span></div>
</div>
<section class="panel">
    <form class="filters" method="get">
        <label>Status<select name="status"><option value="">All</option><?php foreach (['Assigned','In Progress','Resolved','Closed'] as $item): ?><option <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Priority<select name="priority"><option value="">All</option><?php foreach (['Low','Medium','High','Critical'] as $item): ?><option <?= $priority === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>SLA<select name="sla"><option value="">All</option><?php foreach (['On Time','Close to Due','Overdue','Completed'] as $item): ?><option <?= $slaFilter === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <button type="submit">Filter tickets</button>
    </form>
</section>
<section class="panel table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Title</th><th>Requester</th><th>Priority</th><th>Status</th><th>Due date</th><th>SLA</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): $sla = calculate_sla_status($ticket['status'], $ticket['due_date']); ?>
            <tr><td>#<?= (int) $ticket['ticket_id'] ?></td><td><?= e($ticket['title']) ?></td><td><?= e($ticket['requester_name']) ?></td><td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td><td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td><td><?= e($ticket['due_date']) ?></td><td><span class="badge <?= sla_badge_class($sla) ?>"><?= e($sla) ?></span></td><td><a class="button small secondary" href="<?= BASE_URL ?>/technician/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">View</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="8">No assigned tickets match these filters.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
