<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
require_once __DIR__.'/../includes/ui.php';
foreach ($_GET as $value) if (!is_string($value)) { http_response_code(400); exit('Invalid queue filter. Return to the dashboard and reset filters.'); }
$triageNow = triage_clock($pdo);
$triageDay = $triageNow->setTime(0, 0);
$keyword = trim($_GET['keyword'] ?? '');
$status = trim($_GET['status'] ?? '');
$priority = trim($_GET['priority'] ?? '');
$category = (int) ($_GET['category'] ?? 0);
$technician = (int) ($_GET['technician'] ?? 0);
$slaFilter = trim($_GET['sla'] ?? '');
$dateScope=[];
if (isset($_GET['created_from']) || isset($_GET['created_to'])) {
    foreach (['created_from','created_to'] as $key) {
        $value=$_GET[$key] ?? '';
        if (!is_string($value) || strlen($value)!==10 || !triage_timestamp($value,$triageNow->getTimezone())) {
            http_response_code(400); exit('Invalid queue date range.');
        }
        $dateScope[$key]=$value;
    }
    if ($dateScope['created_from']>$dateScope['created_to']) { http_response_code(400); exit('Invalid queue date order.'); }
}

// One snapshot feeds both the operational queue and Smart Triage. Do not load ticket bodies.
$viewerId=current_user()['user_id'];
$allTickets=auto_query($pdo,'SELECT t.ticket_id,t.title,t.status,t.priority_id,t.category_id,t.assigned_to,t.created_at,t.due_date,t.escalated,t.reopened_count,
    UNIX_TIMESTAMP(t.created_at) created_epoch, UNIX_TIMESTAMP(t.due_date+INTERVAL 1 DAY) deadline_epoch,
    c.category_name,p.priority_name,r.full_name requester_name,tech.full_name technician_name,a.asset_tag
    FROM tickets t JOIN categories c USING(category_id) JOIN priorities p USING(priority_id)
    JOIN users r ON r.user_id=t.requester_id LEFT JOIN users tech ON tech.user_id=t.assigned_to LEFT JOIN assets a USING(asset_id)
    WHERE '.QUEUE_VISIBLE_SQL.'
    ORDER BY t.created_at DESC,t.ticket_id DESC',[$viewerId])->fetchAll();
$matches=$keyword===''?null:array_flip(auto_query($pdo,'SELECT ticket_id FROM tickets WHERE title LIKE ? OR description LIKE ?',['%'.$keyword.'%','%'.$keyword.'%'])->fetchAll(PDO::FETCH_COLUMN));
$tickets=array_values(array_filter($allTickets,fn($t)=>
    ($matches===null || isset($matches[$t['ticket_id']])) && (!$status || $status===$t['status']) &&
    (!$priority || $priority===$t['priority_name']) && (!$category || $category==$t['category_id']) &&
    (!$technician || $technician==$t['assigned_to']) && (!$dateScope || (substr($t['created_at'],0,10)>=$dateScope['created_from'] && substr($t['created_at'],0,10)<=$dateScope['created_to'])) &&
    (!$slaFilter || calculate_sla_status($t['status'],$t['due_date'],$triageDay)===$slaFilter)));
$total=count($tickets); $page=queue_page($total);
$tickets=array_slice($tickets,($page-1)*QUEUE_PAGE_SIZE,QUEUE_PAGE_SIZE);
$riskCounts = sla_risk_counts($allTickets, $triageNow);
$riskQueue = sla_risk_queue($allTickets, $triageNow);
$triageFilter = is_string($_GET['triage'] ?? null) ? $_GET['triage'] : 'all';
if (!in_array($triageFilter, ['all', 'high', 'risk', 'overdue', 'unassigned'], true)) { $triageFilter = 'all'; }
$smartQueue = sort_smart_tickets($allTickets, $triageNow);
$smartQueue = array_values(array_filter($smartQueue, fn($ticket) => match ($triageFilter) {
    'high' => $ticket['smart']['score'] >= 70,
    'risk' => in_array(sla_risk($ticket, $triageNow), ['At Risk', 'Urgent'], true),
    'overdue' => sla_risk($ticket, $triageNow) === 'Overdue',
    'unassigned' => empty($ticket['assigned_to']),
    default => true,
}));
$countStatus = fn(string $value) => count(array_filter($allTickets, fn($ticket) => $ticket['status'] === $value));
$overdue = $riskCounts['Overdue'];
$escalated = count(array_filter($allTickets, fn($ticket) => (int) $ticket['escalated'] === 1));
$reopened = array_sum(array_map(fn($ticket) => (int) $ticket['reopened_count'], $allTickets));
$assigned = count(array_filter($allTickets, fn($ticket) => !empty($ticket['assigned_to'])));
$open = count(array_filter($allTickets, fn($ticket) => !in_array($ticket['status'], ['Resolved', 'Closed'], true)));
$assetsUnderRepair = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE asset_status = 'Under Repair'")->fetchColumn();
$categories = select_options($pdo, 'categories', 'category_id', 'category_name');
$technicians = technicians($pdo);
$technicianWorkload = auto_query($pdo,
    "SELECT u.full_name, COUNT(t.ticket_id) total
     FROM users u
     JOIN roles r ON r.role_id = u.role_id AND r.role_name = 'Technician'
     LEFT JOIN tickets t ON t.assigned_to = u.user_id AND t.status NOT IN ('Resolved', 'Closed') AND ".QUEUE_VISIBLE_SQL."
     GROUP BY u.user_id, u.full_name
     ORDER BY total DESC, u.full_name
     LIMIT 3", [$viewerId]
)->fetchAll();
$recentActivity = $pdo->query(
    "SELECT h.ticket_id, h.action_type, h.old_value, h.new_value, h.created_at, IF(h.automated,'Workflow automation',u.full_name) full_name
     FROM ticket_history h
     JOIN users u ON u.user_id = h.changed_by
     ORDER BY h.created_at DESC, h.history_id DESC
     LIMIT 4"
)->fetchAll();
$lastFailure=$pdo->query("SELECT executed_at,ticket_id FROM automation_jobs WHERE result='Failed' AND executed_at>=NOW()-INTERVAL 1 DAY ORDER BY executed_at DESC LIMIT 1")->fetch();
$unassignedTickets = auto_query($pdo,
    "SELECT ticket_id, title, due_date, created_at
     FROM tickets t
     WHERE assigned_to IS NULL AND status = 'Submitted' AND ".QUEUE_VISIBLE_SQL."
     ORDER BY due_date, created_at
     LIMIT 5", [$viewerId]
)->fetchAll();
$escalatedTickets = auto_query($pdo,
    "SELECT ticket_id, title, escalation_reason
     FROM tickets t
     WHERE escalated = 1 AND ".QUEUE_VISIBLE_SQL."
     ORDER BY updated_at DESC
     LIMIT 5", [$viewerId]
)->fetchAll();

$pageTitle = 'Dashboard';
$pageClass = 'admin-dashboard-page';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-page-header">
    <div>
        <p class="eyebrow">Administrator workspace</p>
        <h1>Support overview</h1>
        <p class="muted">Counts reflect your queue before search filters. Archived and library-only tickets are excluded.</p>
    </div>
    <div class="inline-form"><a class="button secondary" href="<?= BASE_URL ?>/admin/reports.php"><?= ui_icon('reports') ?> View reports</a><a class="button" href="#ticket-queue"><?= ui_icon('tickets') ?> Open ticket queue</a></div>
</div>
<div class="cards kpi-five">
    <div class="card"><?= ui_icon('tickets') ?><strong>Total tickets</strong><span><?= count($allTickets) ?></span></div>
    <div class="card"><?= ui_icon('dashboard') ?><strong>Open tickets</strong><span><?= $open ?></span></div>
    <div class="card"><?= ui_icon('clock') ?><strong>In progress</strong><span><?= $countStatus('In Progress') ?></span></div>
    <div class="card kpi-danger"><?= ui_icon('alert') ?><strong>Overdue</strong><span><?= $overdue ?></span></div>
    <a class="card" href="?triage=risk#smart-triage"><?= ui_icon('clock') ?><strong>SLA at risk</strong><span><?= $riskCounts['At Risk']+$riskCounts['Urgent'] ?></span></a>
</div>
<section class="dashboard-grid overview-grid">
    <article class="panel dashboard-widget">
        <div class="panel-heading"><h2>Ticket status overview</h2><a href="reports.php?range=7&amp;group=day#ticket-analytics">7-day volume trend &rarr;</a></div>
        <div class="status-bars">
            <?php foreach (workflow_steps() as $step): $stepCount = $countStatus($step); ?>
            <div><span><?= e($step) ?></span><strong><?= $stepCount ?></strong><em><i style="width:<?= progress_width($stepCount, max(1, count($allTickets))) ?>"></i></em></div>
            <?php endforeach; ?>
        </div>
    </article>
    <article class="panel dashboard-widget">
        <div class="panel-heading"><h2>Technician workload</h2><span class="muted">Active tickets</span></div>
        <div class="workload-list">
            <?php foreach ($technicianWorkload as $workload): ?>
                <div><?= ui_avatar($workload['full_name']) ?><span><?= e($workload['full_name']) ?></span><strong><?= (int) $workload['total'] ?> tickets</strong></div>
            <?php endforeach; ?>
            <?php if (!$technicianWorkload): ?><p class="muted">No technicians found.</p><?php endif; ?>
        </div>
    </article>
</section>
<nav class="queue-context" aria-label="Queue highlights">
    <?php if ($allTickets): $latest=$allTickets[0]; ?><span>Newest request</span><a href="ticket_detail.php?id=<?= (int)$latest['ticket_id'] ?>">#<?= (int)$latest['ticket_id'] ?> <?= e($latest['title']) ?></a><?php endif; ?>
    <?php if ($lastFailure): ?><a href="automation.php#history">Review automation failure for #<?= (int)$lastFailure['ticket_id'] ?> at <?= e($lastFailure['executed_at']) ?></a><?php endif; ?>
</nav>
<section class="panel triage-panel" id="smart-triage">
    <div class="panel-heading"><div><h2>Smart Triage Queue</h2><p class="muted triage-caption">Advisory scores; original priority and status are unchanged. Expand a score to see why.</p></div><span class="muted triage-caption">As of <?= e($triageNow->format('Y-m-d H:i T')) ?> &middot; refresh to recalculate</span></div>
    <nav class="triage-filters" aria-label="Smart Triage filters">
        <?php foreach (['all' => 'All Active', 'high' => 'High Score', 'risk' => 'At Risk', 'overdue' => 'Overdue', 'unassigned' => 'Unassigned'] as $value => $label): ?>
        <a href="?<?= e(http_build_query($dateScope+['keyword' => $keyword, 'status' => $status, 'priority' => $priority, 'category' => $category, 'technician' => $technician, 'sla' => $slaFilter, 'triage' => $value])) ?>#smart-triage" <?= $triageFilter === $value ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="table-wrap"><table class="smart-triage-table">
        <thead><tr><th>ID</th><th>Ticket</th><th>Priority</th><th>Smart Score</th><th>SLA Risk</th><th>Technician</th><th>Recommended action</th></tr></thead>
        <tbody><?php foreach ($smartQueue as $triageTicket): ?>
        <tr data-ticket-id="<?= (int) $triageTicket['ticket_id'] ?>">
            <td>#<?= (int) $triageTicket['ticket_id'] ?></td>
            <td class="ticket-title"><a href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $triageTicket['ticket_id'] ?>"><?= e($triageTicket['title']) ?></a></td>
            <td><span class="badge <?= priority_badge_class($triageTicket['priority_name']) ?>"><?= e($triageTicket['priority_name']) ?></span></td>
            <td><?= ui_smart_score($triageTicket['smart']) ?></td>
            <td><?= ui_sla_risk(sla_risk($triageTicket, $triageNow)) ?><small class="triage-time"><?= e(triage_time_label($triageTicket, $triageNow)) ?></small></td>
            <td><?= e($triageTicket['technician_name'] ?: 'Unassigned') ?></td>
            <td class="triage-action"><a href="<?= BASE_URL ?>/admin/<?= empty($triageTicket['assigned_to']) ? 'assign_ticket' : 'ticket_detail' ?>.php?id=<?= (int) $triageTicket['ticket_id'] ?>"><?= e(triage_recommended_action($triageTicket, $triageNow)) ?></a></td>
        </tr>
        <?php endforeach; ?><?php if (!$smartQueue): ?><tr><td colspan="7">No active tickets match this Smart Triage filter.</td></tr><?php endif; ?></tbody>
    </table></div>
</section>
<?php $showRiskQueue = true; require __DIR__ . '/../includes/sla_risk_overview.php'; ?>

<div class="section-heading"><h2>Needs attention</h2><span>Priority and SLA review</span></div>
<section class="dashboard-grid attention-grid triage-attention">
    <article class="panel dashboard-widget">
        <h2>Unassigned tickets</h2>
        <?php if (!$unassignedTickets): ?><p class="muted">Every submitted ticket has an owner.</p><?php endif; ?>
        <ul class="detail-list">
            <?php foreach ($unassignedTickets as $item): ?>
                <li><strong><a href="<?= BASE_URL ?>/admin/assign_ticket.php?id=<?= (int) $item['ticket_id'] ?>">#<?= (int) $item['ticket_id'] ?> <?= e($item['title']) ?></a></strong><span><?= e(ticket_age_label($item['created_at'],$triageDay)) ?> &middot; Assign technician</span></li>
            <?php endforeach; ?>
        </ul>
    </article>
    <article class="panel dashboard-widget">
        <h2>Escalated tickets <span class="badge danger"><?= $escalated ?></span></h2>
        <?php if (!$escalatedTickets): ?><p class="muted">No escalated tickets at the moment.</p><?php endif; ?>
        <ul class="detail-list">
            <?php foreach ($escalatedTickets as $item): ?>
                <li><strong><a href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $item['ticket_id'] ?>">#<?= (int) $item['ticket_id'] ?> <?= e($item['title']) ?></a></strong><span><?= e($item['escalation_reason'] ?: 'Management review requested') ?></span></li>
            <?php endforeach; ?>
        </ul>
    </article>
</section>

<div id="ticket-queue" class="section-heading"><h2>Ticket queue</h2><span><?= $total ?> matching tickets</span></div>
<?php if ($dateScope): ?><p class="muted">Created <?= e($dateScope['created_from'].' through '.$dateScope['created_to']) ?>. <a href="dashboard.php#ticket-queue">Reset queue filters</a></p><?php endif; ?>
    <section class="panel filter-panel">
        <form method="get" action="#ticket-queue" class="filters filter-toolbar">
            <?php foreach ($dateScope as $name=>$date): ?><input type="hidden" name="<?= $name ?>" value="<?= e($date) ?>"><?php endforeach; ?>
            <label>Search<input name="keyword" value="<?= e($keyword) ?>" placeholder="Search tickets..."></label>
            <label>Status<select name="status"><option value="">All</option><?php foreach (['Submitted','Assigned','In Progress','Resolved','Closed'] as $item): ?><option <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
            <label>Priority<select name="priority"><option value="">All</option><?php foreach (['Low','Medium','High','Critical'] as $item): ?><option <?= $priority === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
            <label>Category<select name="category"><option value="0">All</option><?php foreach ($categories as $item): ?><option value="<?= (int) $item['category_id'] ?>" <?= $category === (int) $item['category_id'] ? 'selected' : '' ?>><?= e($item['category_name']) ?></option><?php endforeach; ?></select></label>
            <label>Technician<select name="technician"><option value="0">All</option><?php foreach ($technicians as $item): ?><option value="<?= (int) $item['user_id'] ?>" <?= $technician === (int) $item['user_id'] ? 'selected' : '' ?>><?= e($item['full_name']) ?></option><?php endforeach; ?></select></label>
            <label>SLA<select name="sla"><option value="">All</option><?php foreach (['On Time','Close to Due','Overdue','Completed'] as $item): ?><option <?= $slaFilter === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
            <button type="submit">Apply filters</button>
        </form>
    </section>
    <details class="panel recent-activity compact-recent">
        <summary>Recent activity</summary>
        <ol>
            <?php foreach ($recentActivity as $activity): ?>
                <li><a href="ticket_detail.php?id=<?= (int)$activity['ticket_id'] ?>">#<?= (int)$activity['ticket_id'] ?> <?= e($activity['action_type']) ?></a> &middot; <?= e($activity['full_name']) ?> <time><?= e($activity['created_at']) ?></time></li>
            <?php endforeach; ?>
            <?php if (!$recentActivity): ?><li>No recent activity yet.</li><?php endif; ?>
        </ol>
    </details>
<section class="panel table-wrap ticket-table-panel">
    <div class="panel-heading compact-heading"><h2>Ticket Queue</h2><span class="muted"><?= count($tickets) ?> ticket(s) shown</span></div>
    <table>
        <thead><tr><th>ID</th><th>Ticket</th><th>Requester</th><th>Priority</th><th>Status</th><th>Technician</th><th>Due</th><th>SLA Risk</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): $sla = sla_risk($ticket, $triageNow); ?>
            <tr class="<?= $sla === 'Overdue' ? 'is-overdue' : '' ?>" data-ticket-id="<?= (int) $ticket['ticket_id'] ?>">
                <td>#<?= (int) $ticket['ticket_id'] ?></td>
                <td class="ticket-title"><a href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>"><?= e($ticket['title']) ?></a><small><?= e($ticket['category_name']) ?><?= $ticket['asset_tag'] ? ' / ' . e($ticket['asset_tag']) : '' ?></small><?php if (!empty($ticket['escalated'])): ?><span class="badge danger">Escalated</span><?php endif; ?><?php if ((int) $ticket['reopened_count'] > 0): ?> <span class="badge neutral">Reopened <?= (int) $ticket['reopened_count'] ?>x</span><?php endif; ?></td>
                <td><?= e($ticket['requester_name']) ?></td>
                <td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td>
                <td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td>
                <td><span class="person"><?php if ($ticket['technician_name']): ?><?= ui_avatar($ticket['technician_name']) ?><?php endif; ?><?= e($ticket['technician_name'] ?: 'Unassigned') ?></span></td>
                <td class="due-cell <?= $sla === 'Overdue' ? 'due-warning' : '' ?>"><?= e($ticket['due_date']) ?></td>
                <td><?= ui_sla_risk($sla) ?></td>
                <td><a class="button small secondary" href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">Manage</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="9">No tickets match these filters. <a href="<?= BASE_URL ?>/admin/dashboard.php#ticket-queue">Clear filters</a></td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<p class="muted secondary-metrics"><?= $assigned ?> tickets with an assignee &middot; <?= $reopened ?> reopens &middot; <?= $assetsUnderRepair ?> assets under repair</p>
<?php queue_pager($total,$page,'ticket-queue'); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
