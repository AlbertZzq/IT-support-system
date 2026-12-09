<?php if (!isset($riskCounts, $triageNow)) { http_response_code(404); exit; } ?>
<section class="panel triage-panel" id="sla-risk-overview" data-evaluated-at="<?= $triageNow->getTimestamp() ?>">
    <div class="panel-heading"><h2>SLA Risk Overview</h2><span class="muted triage-caption">Active tickets only</span></div>
    <div class="risk-counts">
        <?php foreach (['On Track', 'At Risk', 'Urgent', 'Overdue'] as $riskLevel): ?>
        <div data-risk-level="<?= e($riskLevel) ?>" data-risk-count="<?= (int) $riskCounts[$riskLevel] ?>"><?= ui_sla_risk($riskLevel) ?><strong><?= (int) $riskCounts[$riskLevel] ?></strong></div>
        <?php endforeach; ?>
    </div>
    <?php if ($riskCounts['No Due Date']): ?><p class="muted triage-caption"><?= (int) $riskCounts['No Due Date'] ?> active ticket(s) have no due date and are not classified as overdue.</p><?php endif; ?>
    <p class="muted triage-caption">Due dates cover the full day, ending at next midnight. As of <?= e($triageNow->format('Y-m-d H:i T')) ?> (database clock). Refresh to update.</p>
    <?php if (!empty($showRiskQueue)): ?>
    <div class="table-wrap"><table class="sla-review-table"><thead><tr><th>Ticket</th><th>Priority</th><th>Due date</th><th>Time remaining / overdue</th><th>SLA Risk</th><th>Action</th></tr></thead><tbody>
        <?php foreach (array_slice($riskQueue, 0, 5) as $riskTicket): ?>
        <tr data-ticket-id="<?= (int) $riskTicket['ticket_id'] ?>"><td class="ticket-title"><a href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $riskTicket['ticket_id'] ?>">#<?= (int) $riskTicket['ticket_id'] ?> <?= e($riskTicket['title']) ?></a></td><td><span class="badge <?= priority_badge_class($riskTicket['priority_name']) ?>"><?= e($riskTicket['priority_name']) ?></span></td><td><?= e($riskTicket['due_date']) ?></td><td><?= e(triage_time_label($riskTicket, $triageNow)) ?></td><td><?= ui_sla_risk($riskTicket['sla_risk']) ?></td><td><a href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $riskTicket['ticket_id'] ?>">View ticket</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$riskQueue): ?><tr><td colspan="6">No active tickets are at risk, urgent or overdue.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
