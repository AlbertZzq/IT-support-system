<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Requester');
$pdo = db();
$categories = $pdo->query('SELECT c.*, kb.solution_text FROM categories c LEFT JOIN knowledge_base kb ON kb.category_id = c.category_id ORDER BY c.category_name')->fetchAll();
$priorities = select_options($pdo, 'priorities', 'priority_id', 'priority_name');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $priorityId = (int) ($_POST['priority_id'] ?? 0);
    $dueDate = trim($_POST['due_date'] ?? '');
    $priorityStmt = $pdo->prepare('SELECT priority_name FROM priorities WHERE priority_id = ?');
    $priorityStmt->execute([$priorityId]);
    $priority = $priorityStmt->fetchColumn();

    if ($title === '' || $description === '' || !$categoryId || !$priority) {
        $error = 'Complete all required fields.';
    } elseif ($dueDate !== '' && !DateTimeImmutable::createFromFormat('Y-m-d', $dueDate)) {
        $error = 'Enter a valid due date.';
    } else {
        try {
            $attachment = store_attachment($_FILES['attachment'] ?? []);
            $dueDate = $dueDate ?: default_due_date($priority);
            $stmt = $pdo->prepare('INSERT INTO tickets (title, description, category_id, priority_id, requester_id, due_date, attachment_path) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$title, $description, $categoryId, $priorityId, current_user()['user_id'], $dueDate, $attachment]);
            $ticketId = (int) $pdo->lastInsertId();
            record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Created', null, 'Submitted');
            flash('success', 'Ticket submitted successfully.');
            redirect('/requester/ticket_detail.php?id=' . $ticketId);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }
}

$pageTitle = 'Submit Ticket';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Requester workflow</p><h1>Submit a support ticket</h1></div></div>
<section class="panel">
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <label>Title<input name="title" maxlength="200" required value="<?= e($_POST['title'] ?? '') ?>"></label>
        <label>Description<textarea name="description" rows="6" required><?= e($_POST['description'] ?? '') ?></textarea></label>
        <label>Category
            <select name="category_id" required data-kb-category>
                <option value="">Select a category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['category_id'] ?>" data-suggestion="<?= e($category['solution_text']) ?>"><?= e($category['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="kb-box" hidden><strong>Suggested first step</strong><div data-kb-suggestion></div></div>
        <label>Priority
            <select name="priority_id" required>
                <option value="">Select priority</option>
                <?php foreach ($priorities as $priority): ?><option value="<?= (int) $priority['priority_id'] ?>"><?= e($priority['priority_name']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Optional due date<input type="date" name="due_date"><span class="muted">Leave blank to use an SLA date based on priority.</span></label>
        <label>Optional attachment<input type="file" name="attachment" accept=".pdf,.png,.jpg,.jpeg,.txt,.doc,.docx"><span class="muted">Maximum 5 MB.</span></label>
        <button type="submit">Submit ticket</button>
    </form>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
