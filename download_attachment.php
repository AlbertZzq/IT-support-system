<?php
require_once __DIR__ . '/includes/functions.php';
$role = require_portal_role();
$pdo = db();
$ticketId = (int) ($_GET['ticket_id'] ?? 0);
$ticket = get_ticket($pdo, $ticketId);
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
ensure_ticket_access($ticket, $role, (int) current_user()['user_id']);
$name = $ticket['attachment_path'];
if (isset($_GET['comment_id'])) {
    $stmt = $pdo->prepare('SELECT attachment_path FROM comments WHERE comment_id = ? AND ticket_id = ?');
    $stmt->execute([(int) $_GET['comment_id'], $ticketId]);
    $name = $stmt->fetchColumn();
}
$path = attachment_file_path($name ?: null);
if (!$path) {
    http_response_code(404); exit('Attachment not found.');
}
session_write_close();
header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: attachment; filename="ticket-' . $ticketId . '-' . $name . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
