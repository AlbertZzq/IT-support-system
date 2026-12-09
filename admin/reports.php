<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$total = (int) $pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn();
$resolved = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('Resolved','Closed')")->fetchColumn();
$overdue = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status NOT IN ('Resolved','Closed') AND due_date < CURDATE()")->fetchColumn();
$avgHours = $pdo->query("SELECT ROUND(AVG(TIMESTAMPDIFF(HOUR, created_at, resolved_at)), 1) FROM tickets WHERE resolved_at IS NOT NULL")->fetchColumn();
$byStatus = $pdo->query('SELECT status label, COUNT(*) total FROM tickets GROUP BY status ORDER BY total DESC')->fetchAll();
$byPriority = $pdo->query('SELECT p.priority_name label, COUNT(t.ticket_id) total FROM priorities p LEFT JOIN tickets t ON t.priority_id = p.priority_id GROUP BY p.priority_id ORDER BY p.priority_id')->fetchAll();
$byCategory = $pdo->query('SELECT c.category_name label, COUNT(t.ticket_id) total FROM categories c LEFT JOIN tickets t ON t.category_id = c.category_id GROUP BY c.category_id ORDER BY total DESC')->fetchAll();
$byTechnician = $pdo->query("SELECT COALESCE(u.full_name, 'Unassigned') label, COUNT(t.ticket_id) total FROM tickets t LEFT JOIN users u ON u.user_id = t.assigned_to GROUP BY u.user_id, u.full_name ORDER BY total DESC")->fetchAll();

function report_table(string $title, array $rows): void
{
    echo '<section class="panel"><h2>' . e($title) . '</h2><table><thead><tr><th>Group</th><th>Tickets</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr><td>' . e($row['label']) . '</td><td>' . (int) $row['total'] . '</td></tr>';
    }
    echo '</tbody></table></section>';
}

$pageTitle = 'Reports';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Administrator analytics</p><h1>Support reports</h1></div><a class="button secondary" href="<?= BASE_URL ?>/admin/dashboard.php">Back to dashboard</a></div>
<div class="cards">
    <div class="card"><strong>Total tickets</strong><span><?= $total ?></span></div>
    <div class="card"><strong>Overdue tickets</strong><span><?= $overdue ?></span></div>
    <div class="card"><strong>Resolved or closed</strong><span><?= $resolved ?></span></div>
    <div class="card"><strong>Avg resolution hours</strong><span><?= e($avgHours ?: 'N/A') ?></span></div>
</div>
<div class="two-column">
    <div><?php report_table('Tickets by status', $byStatus); report_table('Tickets by priority', $byPriority); ?></div>
    <div><?php report_table('Tickets by category', $byCategory); report_table('Tickets by technician', $byTechnician); ?></div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
