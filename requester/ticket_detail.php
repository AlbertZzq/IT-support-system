<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Requester');
$pdo = db();
$ticketId = (int) ($_GET['id'] ?? 0);
$ticket = get_ticket($pdo, $ticketId);
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
ensure_ticket_access($ticket, 'Requester', current_user()['user_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $attachment = null;
    try {
        $pdo->beginTransaction();
        auto_query($pdo,'SELECT ticket_id FROM tickets WHERE ticket_id=? FOR UPDATE',[$ticketId]);
        $ticket=get_ticket($pdo,$ticketId);
        ensure_ticket_access($ticket,'Requester',current_user()['user_id']);
        if (($_POST['action'] ?? '') === 'comment') {
            $attachment = store_attachment($_FILES['attachment'] ?? []);
            add_comment($pdo, $ticketId, current_user()['user_id'], $_POST['comment_text'] ?? '', $attachment);
            flash('success', 'Comment added.');
        } elseif (($_POST['action'] ?? '') === 'close' && $ticket['status'] === 'Resolved') {
            $pdo->prepare("UPDATE tickets SET status = 'Closed' WHERE ticket_id = ?")->execute([$ticketId]);
            record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', 'Resolved', 'Closed');
            flash('success', 'Ticket closed.');
        } elseif (($_POST['action'] ?? '') === 'reopen' && in_array($ticket['status'], ['Resolved', 'Closed'], true)) {
            $reason = workflow_reason($_POST['reopen_reason'] ?? '', 'Reopen reason');
            $newStatus = reopen_target_status($ticket['assigned_to'] ? (int) $ticket['assigned_to'] : null);
            $pdo->prepare('UPDATE tickets SET status = ?, resolved_at = NULL, reopened_count = reopened_count + 1 WHERE ticket_id = ?')->execute([$newStatus, $ticketId]);
            record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Reopened', $ticket['status'], $newStatus);
            record_history($pdo, $ticketId, current_user()['user_id'], 'Reopen Reason', null, $reason);
            flash('success', 'Ticket reopened and sent back to support.');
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
    redirect('/requester/ticket_detail.php?id=' . $ticketId);
}

$comments = ticket_comments($pdo, $ticketId);
$history = ticket_history($pdo, $ticketId);
$pageTitle = 'Ticket #' . $ticketId;
require_once __DIR__ . '/../includes/header.php';
ob_start();
if ($ticket['status'] === 'Resolved'): ?>
    <form method="post" class="panel stack"><?= csrf_field() ?><input type="hidden" name="action" value="close"><h2>Confirm resolution</h2><p class="muted">Working again? Confirm the fix to close this request.</p><button type="submit">Close ticket</button></form>
<?php endif; ?>
<?php if (in_array($ticket['status'], ['Resolved', 'Closed'], true)): ?>
    <form method="post" class="panel stack"><?= csrf_field() ?><input type="hidden" name="action" value="reopen"><label>Reopen reason<textarea name="reopen_reason" maxlength="255" rows="2" placeholder="Explain what is still not working." required></textarea></label><button type="submit">Reopen ticket</button></form>
<?php endif;
$ticketActions = ob_get_clean();
require_once __DIR__ . '/../includes/ticket_view.php';
require_once __DIR__ . '/../includes/footer.php';
