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
    try {
        if (($_POST['action'] ?? '') === 'comment') {
            add_comment($pdo, $ticketId, current_user()['user_id'], $_POST['comment_text'] ?? '');
            flash('success', 'Comment added.');
        } elseif (($_POST['action'] ?? '') === 'status') {
            $newStatus = $_POST['status'] ?? '';
            if (!technician_can_set_status($ticket['status'], $newStatus)) {
                throw new InvalidArgumentException('That status transition is not allowed.');
            }
            if ($newStatus !== $ticket['status']) {
                $resolvedAt = $newStatus === 'Resolved' ? date('Y-m-d H:i:s') : null;
                $pdo->prepare('UPDATE tickets SET status = ?, resolved_at = ? WHERE ticket_id = ?')->execute([$newStatus, $resolvedAt, $ticketId]);
                record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', $ticket['status'], $newStatus);
            }
            flash('success', 'Ticket status updated.');
        }
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('/technician/ticket_detail.php?id=' . $ticketId);
}

$comments = ticket_comments($pdo, $ticketId);
$history = ticket_history($pdo, $ticketId);
$pageTitle = 'Ticket #' . $ticketId;
require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <h2>Update workflow status</h2>
    <form method="post" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="status">
        <select name="status">
            <?php foreach (['Assigned','In Progress','Resolved'] as $item): ?><option <?= $ticket['status'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
        </select>
        <button type="submit">Update status</button>
    </form>
</section>
<?php
require_once __DIR__ . '/../includes/ticket_view.php';
require_once __DIR__ . '/../includes/footer.php';
