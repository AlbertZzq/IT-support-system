<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$ticketId = (int) ($_GET['id'] ?? $_POST['ticket_id'] ?? 0);
$ticket = get_ticket($pdo, $ticketId);
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $technicianId = (int) ($_POST['assigned_to'] ?? 0);
    $stmt = $pdo->prepare("SELECT u.full_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND r.role_name = 'Technician'");
    $stmt->execute([$technicianId]);
    $name = $stmt->fetchColumn();
    if (!$name) {
        flash('error', 'Select a valid technician.');
    } else {
        $oldName = $ticket['technician_name'] ?: 'Unassigned';
        $newStatus = $ticket['status'] === 'Submitted' ? 'Assigned' : $ticket['status'];
        $pdo->prepare('UPDATE tickets SET assigned_to = ?, status = ? WHERE ticket_id = ?')->execute([$technicianId, $newStatus, $ticketId]);
        record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Assigned', $oldName, $name);
        if ($newStatus !== $ticket['status']) {
            record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', $ticket['status'], $newStatus);
        }
        flash('success', 'Ticket assigned successfully.');
        redirect('/admin/ticket_detail.php?id=' . $ticketId);
    }
}

$technicians = technicians($pdo);
$pageTitle = 'Assign Ticket';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <p class="eyebrow">Ticket #<?= $ticketId ?></p><h1>Assign technician</h1>
    <p><?= e($ticket['title']) ?></p>
    <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
        <label>Technician<select name="assigned_to" required><option value="">Select technician</option><?php foreach ($technicians as $technician): ?><option value="<?= (int) $technician['user_id'] ?>"><?= e($technician['full_name']) ?></option><?php endforeach; ?></select></label>
        <button type="submit">Assign ticket</button>
    </form>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
