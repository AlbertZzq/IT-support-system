<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Technician');
$pdo = db();
$ticketId = (int) ($_GET['id'] ?? 0);
$ticket = get_ticket($pdo, $ticketId);
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
ensure_ticket_access($ticket, 'Technician', current_user()['user_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $attachment = null;
    try {
        $pdo->beginTransaction();
        auto_query($pdo,'SELECT ticket_id FROM tickets WHERE ticket_id=? FOR UPDATE',[$ticketId]);
        $ticket=get_ticket($pdo,$ticketId);
        ensure_ticket_access($ticket,'Technician',current_user()['user_id']);
        if (($_POST['action'] ?? '') === 'comment') {
            $attachment = store_attachment($_FILES['attachment'] ?? []);
            add_comment($pdo, $ticketId, current_user()['user_id'], $_POST['comment_text'] ?? '', $attachment);
            flash('success', 'Comment added.');
        } elseif (($_POST['action'] ?? '') === 'internal_note') {
            add_internal_note($pdo, $ticketId, current_user()['user_id'], $_POST['internal_note'] ?? '');
            flash('success', 'Internal note saved.');
        } elseif (($_POST['action'] ?? '') === 'asset_status' && !empty($ticket['asset_id'])) {
            $newAssetStatus = $_POST['asset_status'] ?? '';
            if (!in_array($newAssetStatus, ['Active', 'Under Repair', 'Retired'], true)) {
                throw new InvalidArgumentException('Select a valid asset status.');
            }
            if ($newAssetStatus !== $ticket['asset_status']) {
                $pdo->prepare('UPDATE assets SET asset_status = ? WHERE asset_id = ?')->execute([$newAssetStatus, $ticket['asset_id']]);
                record_history($pdo, $ticketId, current_user()['user_id'], 'Asset Status Changed', $ticket['asset_status'], $newAssetStatus);
            }
            flash('success', 'Asset status updated.');
        } elseif (in_array($_POST['action'] ?? '', ['status', 'complete'], true)) {
            $newStatus = $_POST['action'] === 'complete' ? 'Resolved' : ($_POST['status'] ?? '');
            if ($_POST['action'] === 'complete' && $ticket['status'] === 'Resolved') {
                throw new InvalidArgumentException('This ticket is already resolved.');
            }
            if (!technician_can_set_status($ticket['status'], $newStatus)) {
                throw new InvalidArgumentException('That status transition is not allowed.');
            }
            if ($newStatus !== $ticket['status']) {
                $resolution = $newStatus === 'Resolved' ? workflow_reason($_POST['resolution_note'] ?? '', 'Resolution note') : null;
                $pdo->prepare('UPDATE tickets SET status = ?, resolved_at = IF(?, CURRENT_TIMESTAMP, NULL) WHERE ticket_id = ?')->execute([$newStatus, (int) ($newStatus === 'Resolved'), $ticketId]);
                record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', $ticket['status'], $newStatus);
                if ($resolution !== null) { record_history($pdo, $ticketId, current_user()['user_id'], 'Resolution Note', null, $resolution); }
                if (!empty($ticket['asset_id'])) {
                    $assetStatus = asset_status_after_ticket_resolution($newStatus, $ticket['asset_status']);
                    if ($assetStatus !== $ticket['asset_status']) {
                        $pdo->prepare('UPDATE assets SET asset_status = ? WHERE asset_id = ?')->execute([$assetStatus, $ticket['asset_id']]);
                        record_history($pdo, $ticketId, current_user()['user_id'], 'Asset Status Changed', $ticket['asset_status'], $assetStatus);
                    }
                }
            }
            flash('success', $newStatus === 'Resolved' ? 'Ticket resolved and ready for confirmation.' : 'Ticket status updated.');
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
    redirect('/technician/ticket_detail.php?id=' . $ticketId);
}

$comments = ticket_comments($pdo, $ticketId);
$history = ticket_history($pdo, $ticketId);
$internalNotes = internal_notes($pdo, $ticketId);
$pageTitle = 'Ticket #' . $ticketId;
require_once __DIR__ . '/../includes/header.php';
ob_start();
?>
<?php if (in_array($ticket['status'], ['Assigned', 'In Progress'], true)): ?>
<section class="panel">
    <h2>Update status</h2>
    <form method="post" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="status">
        <select name="status" aria-label="Work status">
            <?php foreach (['Assigned','In Progress','Resolved'] as $item): if (!technician_can_set_status($ticket['status'], $item)) { continue; } ?><option <?= $ticket['status'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
        </select>
        <label>Resolution note (required when resolving)<textarea name="resolution_note" maxlength="255" rows="2" placeholder="Describe the fix and verification."></textarea></label>
        <button type="submit">Update status</button>
    </form>
</section>
<?php endif; ?>
<?php if (!empty($ticket['asset_id'])): ?>
<section class="panel">
    <h2>Update linked asset status</h2>
    <form method="post" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="asset_status">
        <select name="asset_status">
            <?php foreach (['Active','Under Repair','Retired'] as $item): ?><option <?= $ticket['asset_status'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
        </select>
        <button type="submit">Update asset</button>
    </form>
</section>
<?php endif; ?>
<?php
$ticketActions = ob_get_clean();
require_once __DIR__ . '/../includes/ticket_view.php';
require_once __DIR__ . '/../includes/footer.php';
