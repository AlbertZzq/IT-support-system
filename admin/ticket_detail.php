<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$ticketId = (int) ($_GET['id'] ?? 0);
$ticket = get_ticket($pdo, $ticketId);
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
$revision=static fn(array $t)=>hash('sha256',serialize(array_intersect_key($t,array_flip(['ticket_id','status','priority_id','category_id','assigned_to','asset_id','impact','urgency','due_date','reopened_count']))));
$statusChoices = static fn($status) => match ($status) {
    'Submitted' => ['Submitted', 'Assigned'],
    'Assigned' => ['Assigned', 'In Progress', 'Submitted'],
    'In Progress' => ['In Progress', 'Resolved', 'Submitted'],
    default => [$status], // Requester confirms closure or reopens with a reason.
};
$allowedStatuses=$statusChoices($ticket['status']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $attachment = null;
    try {
        $pdo->beginTransaction();
        auto_query($pdo,'SELECT ticket_id FROM tickets WHERE ticket_id=? FOR UPDATE',[$ticketId]);
        $ticket=get_ticket($pdo,$ticketId);
        $allowedStatuses=$statusChoices($ticket['status']);
        $action = $_POST['action'] ?? '';
        if ($action === 'comment') {
            $attachment = store_attachment($_FILES['attachment'] ?? []);
            add_comment($pdo, $ticketId, current_user()['user_id'], $_POST['comment_text'] ?? '', $attachment);
            flash('success', 'Comment added.');
        } elseif ($action === 'internal_note') {
            add_internal_note($pdo, $ticketId, current_user()['user_id'], $_POST['internal_note'] ?? '');
            flash('success', 'Internal note saved.');
        } elseif ($action === 'escalate') {
            $reason = trim($_POST['escalation_reason'] ?? '');
            if ($reason === '') {
                throw new InvalidArgumentException('Enter an escalation reason.');
            }
            $pdo->prepare('UPDATE tickets SET escalated = 1, escalation_reason = ? WHERE ticket_id = ?')->execute([$reason, $ticketId]);
            record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Escalated', $ticket['escalated'] ? 'Escalated' : 'Normal', $reason);
            flash('success', 'Ticket escalated.');
        } elseif ($action === 'clear_escalation') {
            $pdo->prepare('UPDATE tickets SET escalated = 0, escalation_reason = NULL WHERE ticket_id = ?')->execute([$ticketId]);
            record_history($pdo, $ticketId, current_user()['user_id'], 'Escalation Cleared', $ticket['escalation_reason'] ?: 'Escalated', 'Normal');
            flash('success', 'Escalation cleared.');
        } elseif ($action === 'update') {
            if (($_POST['revision']??null)!==$revision($ticket)) {
                throw new InvalidArgumentException('This ticket changed since you opened it. Review the current details and apply your changes again.');
            }
            $newStatus = $_POST['status'] ?? '';
            $priorityId = (int) ($_POST['priority_id'] ?? 0);
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $impact = $_POST['impact'] ?? 'Medium';
            $urgency = $_POST['urgency'] ?? 'Medium';
            $assetId = (int) ($_POST['asset_id'] ?? 0) ?: null;
            $assignedTo = (int) ($_POST['assigned_to'] ?? 0) ?: null;
            $dueDate = $_POST['due_date'] ?? '';
            if (!in_array($newStatus, $allowedStatuses, true)) {
                throw new InvalidArgumentException('That status transition is not allowed.');
            }
            if ($assignedTo && $newStatus === 'Submitted' && $ticket['status'] === 'Submitted') { $newStatus = 'Assigned'; }
            if (($newStatus === 'Submitted' && $assignedTo) || (in_array($newStatus, ['Assigned', 'In Progress'], true) && !$assignedTo)) {
                throw new InvalidArgumentException('Choose a technician for assigned work, or select Submitted and Unassigned to return it to the queue.');
            }
            if (!$priorityId || !$categoryId || !in_array($impact, ['Low', 'Medium', 'High'], true) || !in_array($urgency, ['Low', 'Medium', 'High'], true) || !is_string($dueDate) || strlen($dueDate)!==10 || !triage_timestamp($dueDate,new DateTimeZone('UTC'))) {
                throw new InvalidArgumentException('Enter valid workflow values.');
            }
            $priorityStmt = $pdo->prepare('SELECT priority_name FROM priorities WHERE priority_id = ?');
            $priorityStmt->execute([$priorityId]);
            $newPriority = $priorityStmt->fetchColumn();
            $categoryStmt = $pdo->prepare('SELECT category_name FROM categories WHERE category_id = ?');
            $categoryStmt->execute([$categoryId]);
            $newCategory = $categoryStmt->fetchColumn();
            if (!$newPriority || !$newCategory) { throw new InvalidArgumentException('Select valid category and priority values.'); }
            $technicianName = 'Unassigned';
            if ($assignedTo) {
                $technicianName = assignment_name($pdo,$assignedTo,$ticket['assigned_to']);
                if (!$technicianName) { throw new InvalidArgumentException('Select a valid technician.'); }
            }
            $resolution = $newStatus === 'Resolved' && $ticket['status'] !== 'Resolved' ? workflow_reason($_POST['resolution_note'] ?? '', 'Resolution note') : null;
            $newAsset = $assetId ? get_asset($pdo, $assetId) : null;
            if ($assetId && !$newAsset) { throw new InvalidArgumentException('Select a valid asset.'); }
            $pdo->prepare('UPDATE tickets SET status = ?, priority_id = ?, category_id = ?, impact = ?, urgency = ?, asset_id = ?, assigned_to = ?, due_date = ?, resolved_at = IF(?, CURRENT_TIMESTAMP, resolved_at) WHERE ticket_id = ?')->execute([$newStatus, $priorityId, $categoryId, $impact, $urgency, $assetId, $assignedTo, $dueDate, (int) ($resolution !== null), $ticketId]);
            if ($ticket['status'] !== $newStatus) record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', $ticket['status'], $newStatus);
            if ($resolution !== null) record_history($pdo, $ticketId, current_user()['user_id'], 'Resolution Note', null, $resolution);
            if ($ticket['priority_name'] !== $newPriority) record_history($pdo, $ticketId, current_user()['user_id'], 'Priority Changed', $ticket['priority_name'], $newPriority);
            if ($ticket['category_name'] !== $newCategory) record_history($pdo, $ticketId, current_user()['user_id'], 'Category Changed', $ticket['category_name'], $newCategory);
            if (($ticket['impact'] ?? 'Medium') !== $impact) record_history($pdo, $ticketId, current_user()['user_id'], 'Impact Changed', $ticket['impact'] ?? 'Medium', $impact);
            if (($ticket['urgency'] ?? 'Medium') !== $urgency) record_history($pdo, $ticketId, current_user()['user_id'], 'Urgency Changed', $ticket['urgency'] ?? 'Medium', $urgency);
            if ((int) ($ticket['asset_id'] ?? 0) !== (int) $assetId) {
                $oldAsset = $ticket['asset_tag'] ? $ticket['asset_tag'] . ' - ' . $ticket['asset_name'] : 'No asset';
                $newAssetName = $newAsset ? $newAsset['asset_tag'] . ' - ' . $newAsset['asset_name'] : 'No asset';
                record_history($pdo, $ticketId, current_user()['user_id'], 'Asset Changed', $oldAsset, $newAssetName);
            }
            if ($ticket['due_date'] !== $dueDate) record_history($pdo, $ticketId, current_user()['user_id'], 'Due Date Changed', $ticket['due_date'], $dueDate);
            if ((int) $ticket['assigned_to'] !== (int) $assignedTo) record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Assigned', $ticket['technician_name'] ?: 'Unassigned', $technicianName);
            flash('success', 'Ticket updated successfully.');
        } else {
            throw new InvalidArgumentException('That action is not allowed.');
        }
        $pdo->commit();
        automation_after_commit($pdo,$ticketId);
    } catch (InvalidArgumentException | RuntimeException $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        discard_attachment($attachment);
        flash('error', $exception instanceof PDOException ? 'Could not save changes. Please try again.' : $exception->getMessage());
    }
    redirect('/admin/ticket_detail.php?id=' . $ticketId);
}

$comments = ticket_comments($pdo, $ticketId);
$history = ticket_history($pdo, $ticketId);
$internalNotes = internal_notes($pdo, $ticketId);
$categories = select_options($pdo, 'categories', 'category_id', 'category_name');
$priorities = select_options($pdo, 'priorities', 'priority_id', 'priority_name');
$technicians = technicians($pdo);
$eligible=$technicians;
if ($ticket['assigned_to'] && !in_array($ticket['assigned_to'],array_column($technicians,'user_id'))) {
    $technicians[]=['user_id'=>$ticket['assigned_to'],'full_name'=>$ticket['technician_name'].' (previous owner)'];
}
$assets = asset_options($pdo);
$pageTitle = 'Manage Ticket #' . $ticketId;
$triageNow = triage_clock($pdo);
$recommended = triage_is_active($ticket) ? (rank_technicians($eligible, triage_tickets($pdo), $triageNow)[0] ?? null) : null;
require_once __DIR__ . '/../includes/header.php';
ob_start();
?>
<section class="panel">
    <div class="panel-heading"><h3>Manage ticket</h3><?php if (triage_is_active($ticket)): ?><a class="button small secondary" href="<?= BASE_URL ?>/admin/assign_ticket.php?id=<?= $ticketId ?>"><?= $ticket['assigned_to'] ? 'Reassign technician' : 'Assign technician' ?></a><?php endif; ?></div>
    <form method="post" class="filters" data-existing-owner="<?= e((string)$ticket['assigned_to']) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="revision" value="<?= e($revision($ticket)) ?>">
        <label>Status<select name="status"><?php foreach ($allowedStatuses as $item): ?><option <?= $ticket['status'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Priority<select name="priority_id"><?php foreach ($priorities as $item): ?><option value="<?= (int) $item['priority_id'] ?>" <?= (int) $ticket['priority_id'] === (int) $item['priority_id'] ? 'selected' : '' ?>><?= e($item['priority_name']) ?></option><?php endforeach; ?></select></label>
        <label>Category<select name="category_id"><?php foreach ($categories as $item): ?><option value="<?= (int) $item['category_id'] ?>" <?= (int) $ticket['category_id'] === (int) $item['category_id'] ? 'selected' : '' ?>><?= e($item['category_name']) ?></option><?php endforeach; ?></select></label>
        <label>Impact<select name="impact"><?php foreach (['Low','Medium','High'] as $item): ?><option <?= ($ticket['impact'] ?? 'Medium') === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Urgency<select name="urgency"><?php foreach (['Low','Medium','High'] as $item): ?><option <?= ($ticket['urgency'] ?? 'Medium') === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Related asset<select name="asset_id"><option value="">No asset</option><?php foreach ($assets as $asset): ?><option value="<?= (int) $asset['asset_id'] ?>" <?= (int) ($ticket['asset_id'] ?? 0) === (int) $asset['asset_id'] ? 'selected' : '' ?>><?= e($asset['asset_tag'] . ' - ' . $asset['asset_name'] . ' (' . $asset['asset_status'] . ')') ?></option><?php endforeach; ?></select></label>
        <label>Technician<select name="assigned_to"><option value="">Unassigned</option><?php foreach ($technicians as $item): ?><option value="<?= (int) $item['user_id'] ?>" <?= (int) $ticket['assigned_to'] === (int) $item['user_id'] ? 'selected' : '' ?>><?= e($item['full_name']) ?></option><?php endforeach; ?></select></label>
        <label>Due date<input type="date" name="due_date" value="<?= e($ticket['due_date']) ?>" required></label>
        <?php if ($ticket['status'] === 'In Progress'): ?><label>Resolution note (required when resolving)<textarea name="resolution_note" maxlength="255" rows="2"></textarea></label><?php endif; ?>
        <button type="submit">Save changes</button>
    </form>
</section>
<section class="panel">
    <h2>Escalation management</h2>
    <?php $sla = calculate_sla_status($ticket['status'], $ticket['due_date'], $triageNow->setTime(0, 0)); ?>
    <?php if (triage_is_active($ticket) && ticket_should_escalate($ticket['priority_name'], $sla) && empty($ticket['escalated'])): ?>
        <p class="muted">This ticket is eligible for escalation because it is <?= e($ticket['priority_name']) ?> priority or has <?= e($sla) ?> SLA status.</p>
    <?php endif; ?>
    <?php if (!empty($ticket['escalated'])): ?>
        <form method="post" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="clear_escalation">
            <span>Current reason: <?= e($ticket['escalation_reason']) ?></span>
            <button type="submit" class="button secondary">Clear escalation</button>
        </form>
    <?php elseif (triage_is_active($ticket)): ?>
        <form method="post" class="stack">
            <?= csrf_field() ?><input type="hidden" name="action" value="escalate">
            <label>Escalation reason<input name="escalation_reason" maxlength="255" placeholder="Example: Critical payroll outage or overdue SLA" required></label>
            <button type="submit">Escalate ticket</button>
        </form>
    <?php else: ?><p class="muted">No active escalation.</p><?php endif; ?>
</section>
<?php
$ticketActions = ob_get_clean();
require_once __DIR__ . '/../includes/ticket_view.php';
require_once __DIR__ . '/../includes/footer.php';
