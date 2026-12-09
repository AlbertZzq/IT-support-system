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
    try {
        if (($_POST['action'] ?? '') === 'comment') {
            add_comment($pdo, $ticketId, current_user()['user_id'], $_POST['comment_text'] ?? '');
            flash('success', 'Comment added.');
        } elseif (($_POST['action'] ?? '') === 'close' && $ticket['status'] === 'Resolved') {
            $pdo->prepare("UPDATE tickets SET status = 'Closed' WHERE ticket_id = ?")->execute([$ticketId]);
            record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', 'Resolved', 'Closed');
            flash('success', 'Ticket closed.');
        }
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('/requester/ticket_detail.php?id=' . $ticketId);
}

$comments = ticket_comments($pdo, $ticketId);
$history = ticket_history($pdo, $ticketId);
$pageTitle = 'Ticket #' . $ticketId;
require_once __DIR__ . '/../includes/header.php';
if ($ticket['status'] === 'Resolved'): ?>
    <form method="post" class="panel inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="close"><span>This ticket is resolved. Close it when you are satisfied with the result.</span><button type="submit">Close ticket</button></form>
<?php endif;
require_once __DIR__ . '/../includes/ticket_view.php';
require_once __DIR__ . '/../includes/footer.php';
