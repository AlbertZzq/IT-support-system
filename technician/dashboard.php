<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Technician');
$pdo = db();
require_once __DIR__.'/../includes/ui.php';
foreach ($_GET as $value) if (!is_string($value)) { http_response_code(400); exit('Invalid queue filter. Return to your dashboard.'); }
$triageNow = triage_clock($pdo);
$triageDay = $triageNow->setTime(0, 0);
$userId = current_user()['user_id'];
$status = trim($_GET['status'] ?? '');
$priority = trim($_GET['priority'] ?? '');
$slaFilter = trim($_GET['sla'] ?? '');

$stmt = $pdo->prepare(
    'SELECT t.ticket_id,t.title,t.status,t.assigned_to,t.created_at,t.updated_at,t.due_date,t.escalated,t.reopened_count,c.category_name,p.priority_name,r.full_name requester_name,
            UNIX_TIMESTAMP(t.created_at) created_epoch,
            UNIX_TIMESTAMP(DATE_ADD(t.due_date, INTERVAL 1 DAY)) deadline_epoch,
            a.asset_tag, a.asset_status
     FROM tickets t
     JOIN categories c ON c.category_id = t.category_id
     JOIN priorities p ON p.priority_id = t.priority_id
     JOIN users r ON r.user_id = t.requester_id
     LEFT JOIN assets a ON a.asset_id = t.asset_id
     WHERE t.assigned_to = ? AND '.QUEUE_VISIBLE_SQL.'
     ORDER BY t.ticket_id DESC'
);
$stmt->execute([$userId,$userId]);
$allTickets=$stmt->fetchAll();
$tickets=array_filter($allTickets,fn($t)=>(!$status || $status===$t['status']) && (!$priority || $priority===$t['priority_name']) && (!$slaFilter || $slaFilter===calculate_sla_status($t['status'],$t['due_date'],$triageDay)));
$tickets = sort_smart_tickets($tickets, $triageNow, false);
$sort=($_GET['sort']??'')==='updated'?'updated':'smart';
if ($sort==='updated') usort($tickets,fn($a,$b)=>[$b['updated_at'],$b['ticket_id']]<=>[$a['updated_at'],$a['ticket_id']]);
$total=count($tickets); $page=queue_page($total);
$tickets=array_slice($tickets,($page-1)*QUEUE_PAGE_SIZE,QUEUE_PAGE_SIZE);
$inProgress = count(array_filter($allTickets, fn($ticket) => $ticket['status'] === 'In Progress'));
$overdue = count(array_filter($allTickets, fn($ticket) => sla_risk($ticket, $triageNow) === 'Overdue'));
$closeToDue = count(array_filter($allTickets, fn($ticket) => calculate_sla_status($ticket['status'], $ticket['due_date'], $triageDay) === 'Close to Due'));
$assignedOnly = count(array_filter($allTickets, fn($ticket) => $ticket['status'] === 'Assigned'));
$resolved = count(array_filter($allTickets, fn($ticket) => $ticket['status'] === 'Resolved'));

$pageTitle = 'Technician Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><p class="eyebrow">Technician workspace</p><h1>Your work queue</h1><p class="muted">Start with the highest-scoring active request, or sort by recent updates.</p></div>
    <a class="button secondary" href="<?= e(portal_url('notifications.php')) ?>"><?= ui_icon('bell') ?> View updates</a>
</div>
<div class="cards">
    <div class="card"><?= ui_icon('tickets') ?><strong>Total assigned</strong><span><?= count($allTickets) ?></span></div>
    <div class="card"><?= ui_icon('clock') ?><strong>In progress</strong><span><?= $inProgress ?></span></div>
    <div class="card kpi-danger"><?= ui_icon('alert') ?><strong>Overdue</strong><span><?= $overdue ?></span></div>
    <div class="card kpi-success"><?= ui_icon('check') ?><strong>Resolved</strong><span><?= $resolved ?></span></div>
</div>
<div class="work-summary">
    <a href="?sla=Overdue#ticket-queue"><?= $overdue ?> overdue</a>
    <a href="?sla=<?= rawurlencode('Close to Due') ?>#ticket-queue"><?= $closeToDue ?> due soon</a>
    <a href="?status=Assigned#ticket-queue"><?= $assignedOnly ?> ready to start</a>
</div>
<section class="panel filter-panel" id="ticket-queue">
    <form class="filters" method="get" action="#ticket-queue">
        <label>Status<select name="status"><option value="">All</option><?php foreach (['Assigned','In Progress','Resolved','Closed'] as $item): ?><option <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Priority<select name="priority"><option value="">All</option><?php foreach (['Low','Medium','High','Critical'] as $item): ?><option <?= $priority === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>SLA<select name="sla"><option value="">All</option><?php foreach (['On Time','Close to Due','Overdue','Completed'] as $item): ?><option <?= $slaFilter === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Sort by<select name="sort"><option value="smart">Smart score</option><option value="updated" <?= $sort==='updated'?'selected':'' ?>>Last updated</option></select></label>
        <button type="submit">Filter tickets</button>
    </form>
</section>
<section class="panel table-wrap ticket-table-panel">
    <div class="panel-heading"><h2>My work queue</h2><span class="muted"><?= $total ?> matching tickets &middot; <?= $sort==='updated'?'Newest update first':'Smart score order' ?></span></div>
    <table>
        <thead><tr><th>Priority</th><th>Ticket</th><th>Requester</th><th>Status</th><th>Smart Score</th><th>Due</th><th>SLA Risk</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): $sla = sla_risk($ticket, $triageNow); ?>
            <tr class="<?= $sla === 'Overdue' ? 'is-overdue' : '' ?>" data-ticket-id="<?= (int) $ticket['ticket_id'] ?>">
                <td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td>
                <td class="ticket-title"><a href="<?= BASE_URL ?>/technician/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">#<?= (int) $ticket['ticket_id'] ?> &nbsp; <?= e($ticket['title']) ?></a><small><?= e($ticket['category_name']) ?><?= $ticket['asset_tag'] ? ' / ' . e($ticket['asset_tag']) : '' ?></small><small class="triage-action"><?= e(triage_recommended_action($ticket, $triageNow)) ?></small></td>
                <td><span class="person"><?= ui_avatar($ticket['requester_name']) ?><?= e($ticket['requester_name']) ?></span></td>
                <td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td>
                <td><?= ui_smart_score($ticket['smart']) ?></td>
                <td class="due-cell <?= $sla === 'Overdue' ? 'due-warning' : '' ?>"><?= e($ticket['due_date']) ?><small class="triage-time">Updated <?= e($ticket['updated_at']) ?></small></td>
                <td><?= ui_sla_risk($sla) ?></td>
                <td><a class="button small secondary" href="<?= BASE_URL ?>/technician/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="8">No assigned tickets match these filters. <a href="<?= BASE_URL ?>/technician/dashboard.php">Clear filters</a></td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php queue_pager($total,$page,'ticket-queue'); require_once __DIR__ . '/../includes/footer.php'; ?>
