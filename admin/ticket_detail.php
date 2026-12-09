<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$ticketId = (int) ($_GET['id'] ?? 0);
$ticket = get_ticket($pdo, $ticketId);
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'comment') {
            add_comment($pdo, $ticketId, current_user()['user_id'], $_POST['comment_text'] ?? '');
            flash('success', 'Comment added.');
        } elseif ($action === 'update') {
            $newStatus = $_POST['status'] ?? '';
            $priorityId = (int) ($_POST['priority_id'] ?? 0);
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $assignedTo = (int) ($_POST['assigned_to'] ?? 0) ?: null;
            $dueDate = $_POST['due_date'] ?? '';
            if (!in_array($newStatus, ['Submitted','Assigned','In Progress','Resolved','Closed'], true) || !$priorityId || !$categoryId || !DateTimeImmutable::createFromFormat('Y-m-d', $dueDate)) {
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
                $techStmt = $pdo->prepare("SELECT u.full_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND r.role_name = 'Technician'");
                $techStmt->execute([$assignedTo]);
                $technicianName = $techStmt->fetchColumn();
                if (!$technicianName) { throw new InvalidArgumentException('Select a valid technician.'); }
            }
            $resolvedAt = in_array($newStatus, ['Resolved','Closed'], true) ? ($ticket['resolved_at'] ?: date('Y-m-d H:i:s')) : null;
            $pdo->prepare('UPDATE tickets SET status = ?, priority_id = ?, category_id = ?, assigned_to = ?, due_date = ?, resolved_at = ? WHERE ticket_id = ?')->execute([$newStatus, $priorityId, $categoryId, $assignedTo, $dueDate, $resolvedAt, $ticketId]);
            if ($ticket['status'] !== $newStatus) record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', $ticket['status'], $newStatus);
            if ($ticket['priority_name'] !== $newPriority) record_history($pdo, $ticketId, current_user()['user_id'], 'Priority Changed', $ticket['priority_name'], $newPriority);
            if ($ticket['category_name'] !== $newCategory) record_history($pdo, $ticketId, current_user()['user_id'], 'Category Changed', $ticket['category_name'], $newCategory);
            if ($ticket['due_date'] !== $dueDate) record_history($pdo, $ticketId, current_user()['user_id'], 'Due Date Changed', $ticket['due_date'], $dueDate);
            if ((int) $ticket['assigned_to'] !== (int) $assignedTo) record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Assigned', $ticket['technician_name'] ?: 'Unassigned', $technicianName);
            flash('success', 'Ticket updated successfully.');
        }
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('/admin/ticket_detail.php?id=' . $ticketId);
}

$comments = ticket_comments($pdo, $ticketId);
$history = ticket_history($pdo, $ticketId);
$categories = select_options($pdo, 'categories', 'category_id', 'category_name');
$priorities = select_options($pdo, 'priorities', 'priority_id', 'priority_name');
$technicians = technicians($pdo);
$pageTitle = 'Manage Ticket #' . $ticketId;
require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-heading"><h2>Administrator controls</h2><a class="button small secondary" href="<?= BASE_URL ?>/admin/assign_ticket.php?id=<?= $ticketId ?>">Quick assign</a></div>
    <form method="post" class="filters">
        <?= csrf_field() ?><input type="hidden" name="action" value="update">
        <label>Status<select name="status"><?php foreach (['Submitted','Assigned','In Progress','Resolved','Closed'] as $item): ?><option <?= $ticket['status'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Priority<select name="priority_id"><?php foreach ($priorities as $item): ?><option value="<?= (int) $item['priority_id'] ?>" <?= (int) $ticket['priority_id'] === (int) $item['priority_id'] ? 'selected' : '' ?>><?= e($item['priority_name']) ?></option><?php endforeach; ?></select></label>
        <label>Category<select name="category_id"><?php foreach ($categories as $item): ?><option value="<?= (int) $item['category_id'] ?>" <?= (int) $ticket['category_id'] === (int) $item['category_id'] ? 'selected' : '' ?>><?= e($item['category_name']) ?></option><?php endforeach; ?></select></label>
        <label>Technician<select name="assigned_to"><option value="">Unassigned</option><?php foreach ($technicians as $item): ?><option value="<?= (int) $item['user_id'] ?>" <?= (int) $ticket['assigned_to'] === (int) $item['user_id'] ? 'selected' : '' ?>><?= e($item['full_name']) ?></option><?php endforeach; ?></select></label>
        <label>Due date<input type="date" name="due_date" value="<?= e($ticket['due_date']) ?>" required></label>
        <button type="submit">Save changes</button>
    </form>
</section>
<?php
require_once __DIR__ . '/../includes/ticket_view.php';
require_once __DIR__ . '/../includes/footer.php';
