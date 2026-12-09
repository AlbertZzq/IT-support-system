<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Requester');

$stmt = db()->prepare(
    'SELECT t.*, c.category_name, p.priority_name, tech.full_name technician_name
     FROM tickets t
     JOIN categories c ON c.category_id = t.category_id
     JOIN priorities p ON p.priority_id = t.priority_id
     LEFT JOIN users tech ON tech.user_id = t.assigned_to
     WHERE t.requester_id = ?
     ORDER BY t.created_at DESC'
);
$stmt->execute([current_user()['user_id']]);
$tickets = $stmt->fetchAll();

$pageTitle = 'My Tickets';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><p class="eyebrow">Requester dashboard</p><h1>My support tickets</h1></div>
    <a class="button" href="<?= BASE_URL ?>/requester/submit_ticket.php">Submit new ticket</a>
</div>
<section class="panel">
    <div class="table-wrap">
        <table>
            <thead><tr><th>ID</th><th>Title</th><th>Category</th><th>Priority</th><th>Status</th><th>Technician</th><th>Due date</th><th>SLA</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($tickets as $ticket): $sla = calculate_sla_status($ticket['status'], $ticket['due_date']); ?>
                <tr>
                    <td>#<?= (int) $ticket['ticket_id'] ?></td>
                    <td><?= e($ticket['title']) ?></td>
                    <td><?= e($ticket['category_name']) ?></td>
                    <td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td>
                    <td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td>
                    <td><?= e($ticket['technician_name'] ?: 'Unassigned') ?></td>
                    <td><?= e($ticket['due_date']) ?></td>
                    <td><span class="badge <?= sla_badge_class($sla) ?>"><?= e($sla) ?></span></td>
                    <td><a class="button small secondary" href="<?= BASE_URL ?>/requester/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">View</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$tickets): ?><tr><td colspan="9">You have not submitted any tickets yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
