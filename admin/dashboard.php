<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$keyword = trim($_GET['keyword'] ?? '');
$status = trim($_GET['status'] ?? '');
$priority = trim($_GET['priority'] ?? '');
$category = (int) ($_GET['category'] ?? 0);
$technician = (int) ($_GET['technician'] ?? 0);
$slaFilter = trim($_GET['sla'] ?? '');

$stmt = $pdo->prepare(
    'SELECT t.*, c.category_name, p.priority_name, r.full_name requester_name, tech.full_name technician_name
     FROM tickets t
     JOIN categories c ON c.category_id = t.category_id
     JOIN priorities p ON p.priority_id = t.priority_id
     JOIN users r ON r.user_id = t.requester_id
     LEFT JOIN users tech ON tech.user_id = t.assigned_to
     WHERE (? = "" OR t.title LIKE ? OR t.description LIKE ?)
       AND (? = "" OR t.status = ?)
       AND (? = "" OR p.priority_name = ?)
       AND (? = 0 OR t.category_id = ?)
       AND (? = 0 OR t.assigned_to = ?)
     ORDER BY t.created_at DESC'
);
$like = '%' . $keyword . '%';
$stmt->execute([$keyword, $like, $like, $status, $status, $priority, $priority, $category, $category, $technician, $technician]);
$tickets = $stmt->fetchAll();
if ($slaFilter !== '') {
    $tickets = array_values(array_filter($tickets, fn($ticket) => calculate_sla_status($ticket['status'], $ticket['due_date']) === $slaFilter));
}
$allTickets = $pdo->query('SELECT status, assigned_to, due_date FROM tickets')->fetchAll();
$countStatus = fn(string $value) => count(array_filter($allTickets, fn($ticket) => $ticket['status'] === $value));
$overdue = count(array_filter($allTickets, fn($ticket) => calculate_sla_status($ticket['status'], $ticket['due_date']) === 'Overdue'));
$assigned = count(array_filter($allTickets, fn($ticket) => !empty($ticket['assigned_to'])));
$open = count(array_filter($allTickets, fn($ticket) => !in_array($ticket['status'], ['Resolved', 'Closed'], true)));
$categories = select_options($pdo, 'categories', 'category_id', 'category_name');
$technicians = technicians($pdo);

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Administrator dashboard</p><h1>Workflow overview</h1></div><a class="button secondary" href="<?= BASE_URL ?>/admin/reports.php">View reports</a></div>
<div class="cards">
    <div class="card"><strong>Total tickets</strong><span><?= count($allTickets) ?></span></div>
    <div class="card"><strong>Open tickets</strong><span><?= $open ?></span></div>
    <div class="card"><strong>Assigned</strong><span><?= $assigned ?></span></div>
    <div class="card"><strong>Overdue</strong><span><?= $overdue ?></span></div>
    <div class="card"><strong>Resolved</strong><span><?= $countStatus('Resolved') ?></span></div>
</div>
<section class="panel">
    <form method="get" class="filters">
        <label>Keyword<input name="keyword" value="<?= e($keyword) ?>" placeholder="Title or description"></label>
        <label>Status<select name="status"><option value="">All</option><?php foreach (['Submitted','Assigned','In Progress','Resolved','Closed'] as $item): ?><option <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Priority<select name="priority"><option value="">All</option><?php foreach (['Low','Medium','High','Critical'] as $item): ?><option <?= $priority === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Category<select name="category"><option value="0">All</option><?php foreach ($categories as $item): ?><option value="<?= (int) $item['category_id'] ?>" <?= $category === (int) $item['category_id'] ? 'selected' : '' ?>><?= e($item['category_name']) ?></option><?php endforeach; ?></select></label>
        <label>Technician<select name="technician"><option value="0">All</option><?php foreach ($technicians as $item): ?><option value="<?= (int) $item['user_id'] ?>" <?= $technician === (int) $item['user_id'] ? 'selected' : '' ?>><?= e($item['full_name']) ?></option><?php endforeach; ?></select></label>
        <label>SLA<select name="sla"><option value="">All</option><?php foreach (['On Time','Close to Due','Overdue','Completed'] as $item): ?><option <?= $slaFilter === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <button type="submit">Apply filters</button>
    </form>
</section>
<section class="panel table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Title</th><th>Requester</th><th>Priority</th><th>Status</th><th>Technician</th><th>Due date</th><th>SLA</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): $sla = calculate_sla_status($ticket['status'], $ticket['due_date']); ?>
            <tr><td>#<?= (int) $ticket['ticket_id'] ?></td><td><?= e($ticket['title']) ?></td><td><?= e($ticket['requester_name']) ?></td><td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td><td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td><td><?= e($ticket['technician_name'] ?: 'Unassigned') ?></td><td><?= e($ticket['due_date']) ?></td><td><span class="badge <?= sla_badge_class($sla) ?>"><?= e($sla) ?></span></td><td><a class="button small secondary" href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">Manage</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="9">No tickets match these filters.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
