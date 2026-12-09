<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Requester');
require_once __DIR__.'/../includes/ui.php';
$triageDay = triage_clock(db())->setTime(0, 0);
$uid=current_user()['user_id'];
$scope='t.requester_id=? AND '.QUEUE_VISIBLE_SQL;
$statusCounts=auto_query(db(),'SELECT t.status,COUNT(*) FROM tickets t WHERE '.$scope.' GROUP BY t.status',[$uid,$uid])->fetchAll(PDO::FETCH_KEY_PAIR);
$total=array_sum($statusCounts);
$openTickets=$total-($statusCounts['Resolved']??0)-($statusCounts['Closed']??0);
$view=$_GET['view']??'all';
$condition=match($view) {
    'open'=>" AND t.status IN ('Submitted','Assigned','In Progress')",
    'progress'=>" AND t.status='In Progress'",
    'resolved'=>" AND t.status='Resolved'",
    default=>''
};
$matching=match($view) {'open'=>$openTickets,'progress'=>$statusCounts['In Progress']??0,'resolved'=>$statusCounts['Resolved']??0,default=>$total};
$page=queue_page($matching);

$stmt = db()->prepare(
    'SELECT t.ticket_id,t.title,t.due_date,t.status,c.category_name,p.priority_name,tech.full_name technician_name,
            a.asset_tag
     FROM tickets t
     JOIN categories c ON c.category_id = t.category_id
     JOIN priorities p ON p.priority_id = t.priority_id
     LEFT JOIN users tech ON tech.user_id = t.assigned_to
     LEFT JOIN assets a ON a.asset_id = t.asset_id
     WHERE '.$scope.$condition.'
     ORDER BY t.created_at DESC,t.ticket_id DESC LIMIT '.QUEUE_PAGE_SIZE.' OFFSET '.(($page-1)*QUEUE_PAGE_SIZE)
);
$stmt->execute([$uid,$uid]);
$tickets = $stmt->fetchAll();

$recentStmt = db()->prepare(
    'SELECT h.ticket_id, h.action_type, h.old_value, h.new_value, h.created_at
     FROM ticket_history h
     JOIN tickets t ON t.ticket_id = h.ticket_id
     WHERE t.requester_id = ? AND h.action_type <> \'Internal Note Added\'
     ORDER BY h.created_at DESC, h.history_id DESC
     LIMIT 4'
);
$recentStmt->execute([current_user()['user_id']]);
$recentActivity = $recentStmt->fetchAll();

$pageTitle = 'My Tickets';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><p class="eyebrow">Requester workspace</p><h1>My tickets</h1><p class="muted">Get help, follow progress and stay in touch with support.</p></div>
    <a class="button" href="<?= BASE_URL ?>/requester/submit_ticket.php"><?= ui_icon('plus') ?> Create Ticket</a>
</div>
<div class="cards">
    <?php foreach ([['all','tickets','All requests',$total],['open','dashboard','Open',$openTickets],['progress','clock','In progress',$statusCounts['In Progress']??0],['resolved','check','Ready to confirm',$statusCounts['Resolved']??0]] as [$key,$icon,$label,$n]): ?>
    <a class="card" href="?view=<?= $key ?>#ticket-list" <?= $view===$key?'aria-current="true"':'' ?>><?= ui_icon($icon) ?><strong><?= e($label) ?></strong><span><?= $n ?></span></a><?php endforeach; ?>
</div>
<div class="panel-heading">
    <span class="muted">Select a count to view those requests.</span>
    <a href="<?= e(portal_url('knowledge_base.php')) ?>">Browse help articles</a>
</div>
<section class="panel ticket-table-panel" id="ticket-list">
    <div class="panel-heading"><h2>My recent tickets</h2><span class="muted"><?= $matching ?> matching requests &middot; newest first</span></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>ID</th><th>Ticket</th><th>Priority</th><th>Status</th><th>Technician</th><th>Due</th><th>SLA</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($tickets as $ticket): $sla = calculate_sla_status($ticket['status'], $ticket['due_date'], $triageDay); ?>
                <tr data-ticket-id="<?= (int)$ticket['ticket_id'] ?>">
                    <td>#<?= (int) $ticket['ticket_id'] ?></td>
                    <td class="ticket-title"><a href="<?= BASE_URL ?>/requester/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>"><?= e($ticket['title']) ?></a><small><?= e($ticket['category_name']) ?></small></td>
                    <td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td>
                    <td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td>
                    <td><span class="person"><?php if ($ticket['technician_name']): ?><?= ui_avatar($ticket['technician_name']) ?><?php endif; ?><?= e($ticket['technician_name'] ?: 'Unassigned') ?></span></td>
                    <td class="due-cell"><?= e($ticket['due_date']) ?></td>
                    <td><span class="badge <?= sla_badge_class($sla) ?>"><?= e($sla) ?></span></td>
                    <td><a class="button small secondary" href="<?= BASE_URL ?>/requester/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">View</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$tickets): ?><tr><td colspan="8"><?php if ($total): ?>No requests in this view. <a href="?view=all#ticket-list">Show all requests</a><?php else: ?>No support requests yet. <a href="<?= BASE_URL ?>/requester/submit_ticket.php">Create your first ticket</a><?php endif; ?></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php queue_pager($matching,$page,'ticket-list'); ?>
<?php if ($recentActivity): ?>
<details class="panel compact-recent" open><summary>Recent updates</summary>
    <ol class="compact-activity"><?php foreach ($recentActivity as $activity): ?><li><strong><a href="<?= BASE_URL ?>/requester/ticket_detail.php?id=<?= (int) $activity['ticket_id'] ?>">#<?= (int) $activity['ticket_id'] ?> <?= e($activity['action_type']) ?></a></strong><span><?= e($activity['new_value'] ?: $activity['created_at']) ?></span></li><?php endforeach; ?></ol>
</details>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
