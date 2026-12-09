<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Requester');
$pdo = db();
$categories = select_options($pdo, 'categories', 'category_id', 'category_name');
$defaults=site_settings($pdo);
$initialCategory = (int) ($_POST['category_id'] ?? $defaults['default_category']);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['article'])) {
    $source = $pdo->prepare("SELECT category_id FROM knowledge_base WHERE kb_id=? AND status='Published'");
    $source->execute([(int) $_GET['article']]);
    $initialCategory = (int) $source->fetchColumn();
}
$priorities = select_options($pdo, 'priorities', 'priority_id', 'priority_name');
$assets = asset_options($pdo);
$error = '';
$drafts=&$_SESSION['request_drafts'];
if (!is_array($drafts)) $drafts=[];
$draft=is_string($_POST['draft']??null)?$_POST['draft']:'';
$known=isset($drafts[$draft]);
if (!$known) {
    $draft=bin2hex(random_bytes(16));
    if (count($drafts)>=32) array_shift($drafts);
    $drafts[$draft]=0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($known && $drafts[$draft]) redirect('/requester/ticket_detail.php?id='.$drafts[$draft]);
    $title = is_string($_POST['title']??null)?trim($_POST['title']):'';
    $description = is_string($_POST['description']??null)?trim($_POST['description']):'';
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $priorityId = (int) ($_POST['priority_id'] ?? 0);
    $impact = $_POST['impact'] ?? 'Medium';
    $urgency = $_POST['urgency'] ?? 'Medium';
    $assetId = (int) ($_POST['asset_id'] ?? 0) ?: null;
    $dueDate = is_string($_POST['due_date']??'')?trim($_POST['due_date']??''):'invalid';
    $priorityStmt = $pdo->prepare('SELECT priority_name FROM priorities WHERE priority_id = ?');
    $priorityStmt->execute([$priorityId]);
    $priority = $priorityStmt->fetchColumn();

    if (!$known) {
        $error='This form has expired. Review your entries and submit again.';
    } elseif (mb_strlen($title)>200 || strlen($description)>65535) {
        $error='Shorten the title to 200 characters or the description to 65,535 bytes.';
    } elseif ($title === '' || $description === '' || !in_array($categoryId,array_map('intval',array_column($categories,'category_id')),true) || !$priority || !in_array($impact, ['Low', 'Medium', 'High'], true) || !in_array($urgency, ['Low', 'Medium', 'High'], true)) {
        $error = 'Complete all required fields.';
    } elseif ($dueDate !== '' && (strlen($dueDate)!==10 || !triage_timestamp($dueDate,new DateTimeZone('UTC')))) {
        $error = 'Enter a valid due date.';
    } else {
        $attachment = null;
        try {
            $pdo->beginTransaction();
            $attachment = store_attachment($_FILES['attachment'] ?? []);
            $dueDate = $dueDate ?: default_due_date($priority, triage_clock($pdo));
            $stmt = $pdo->prepare('INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, requester_id, due_date, attachment_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$title, $description, $categoryId, $priorityId, $impact, $urgency, $assetId, current_user()['user_id'], $dueDate, $attachment]);
            $ticketId = (int) $pdo->lastInsertId();
            record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Created', null, 'Submitted');
            if ($attachment) { record_history($pdo, $ticketId, current_user()['user_id'], 'Attachment Added', null, 'Evidence attached when ticket was created'); }
            record_history($pdo, $ticketId, current_user()['user_id'], 'Impact/Urgency Set', null, $impact . ' impact / ' . $urgency . ' urgency');
            if ($assetId) {
                $asset = get_asset($pdo, $assetId);
                record_history($pdo, $ticketId, current_user()['user_id'], 'Asset Linked', 'No asset', $asset['asset_tag'] . ' - ' . $asset['asset_name']);
            }
            $pdo->commit();
            $drafts[$draft]=$ticketId;
            automation_after_commit($pdo,$ticketId);
            flash('success', 'Ticket submitted successfully.');
            redirect('/requester/ticket_detail.php?id=' . $ticketId);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            discard_attachment($attachment);
            $error = $exception instanceof PDOException ? 'Could not submit ticket. Check the selected values and try again.' : $exception->getMessage();
        }
    }
}

$pageTitle = 'Submit Ticket';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">New support request</p><h1>Create a ticket</h1><p class="muted">Tell us what happened. Your support team will take it from here.</p></div><a class="button secondary" href="<?= BASE_URL ?>/requester/dashboard.php">Back to my tickets</a></div>
<div class="create-ticket-layout">
<section class="panel create-ticket-panel">
    <h2>Ticket information</h2>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?><?php if (!empty($_FILES['attachment']['name'])): ?> Select your attachment again before submitting.<?php endif; ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="stack" id="ticket-draft" data-suggestions="article_suggestions.php">
        <?= csrf_field() ?><input type="hidden" name="draft" value="<?= e($draft) ?>">
        <div class="form-grid">
            <label class="full-width">Title<input name="title" maxlength="200" required placeholder="For example: Unable to connect to office Wi-Fi" value="<?= e($title ?? '') ?>"></label>
            <label>Category<select name="category_id" required>
                <option value="">Select a category</option>
                <?php foreach ($categories as $category): ?><option value="<?= (int) $category['category_id'] ?>" <?= $initialCategory === (int) $category['category_id'] ? 'selected' : '' ?>><?= e($category['category_name']) ?></option><?php endforeach; ?>
            </select></label>
            <label>Priority<select name="priority_id" required data-priority-select>
                <option value="">Select priority</option>
                <?php foreach ($priorities as $priority): ?><option value="<?= (int) $priority['priority_id'] ?>" <?= $priority['priority_id']==($_POST['priority_id']??$defaults['default_priority'])?'selected':'' ?> data-priority-name="<?= e($priority['priority_name']) ?>"><?= e($priority['priority_name']) ?></option><?php endforeach; ?>
            </select></label>
            <label class="full-width">Description<textarea name="description" rows="4" required placeholder="Describe the issue, any error messages, and what you have already tried."><?= e($description ?? '') ?></textarea></label>
        </div>
        <div class="form-grid">
            <label>Impact<select name="impact" data-impact><?php foreach (['Low','Medium','High'] as $item): ?><option <?= ($_POST['impact'] ?? 'Medium') === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select><span class="muted">How many people or operations are affected?</span></label>
            <label>Urgency<select name="urgency" data-urgency><?php foreach (['Low','Medium','High'] as $item): ?><option <?= ($_POST['urgency'] ?? 'Medium') === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select><span class="muted">How quickly do you need help?</span></label>
        </div>
        <p class="priority-hint" data-priority-suggestion>Medium priority recommended.</p>
        <div class="form-grid">
            <label>Related asset<select name="asset_id"><option value="">No specific asset / not sure</option><?php foreach ($assets as $asset): ?><option value="<?= (int) $asset['asset_id'] ?>" <?= ($assetId??null)==$asset['asset_id']?'selected':'' ?>><?= e($asset['asset_tag'] . ' - ' . $asset['asset_name'] . ' (' . $asset['asset_type'] . ', ' . $asset['asset_status'] . ')') ?></option><?php endforeach; ?></select></label>
            <label><span>Due date <span class="optional-label">Optional</span></span><input type="date" name="due_date" value="<?= e($dueDate??'') ?>"><span class="muted">Leave blank to use the support team's standard deadline.</span></label>
            <label class="full-width upload-field"><span>Attachment <span class="optional-label">Optional</span></span><input type="file" name="attachment" accept=".pdf,.png,.jpg,.jpeg,.txt,.log"><span class="muted">Add a screenshot or diagnostic file. PNG, JPG, PDF, TXT or LOG, up to 5 MB.</span></label>
        </div>
        <div class="form-actions"><button type="submit">Submit Ticket</button><a class="button secondary" href="<?= BASE_URL ?>/requester/dashboard.php">Cancel</a></div>
    </form>
</section>
<aside class="create-help">
    <?= ui_icon('book') ?><h2>Suggested articles</h2><p id="suggestion-status" role="status">Enter a title, describe the problem or choose a category to find relevant guides.</p><ul id="suggestion-results" class="kb-suggestions"></ul>
    <a href="<?= e(portal_url('knowledge_base.php')) ?>" data-open-guide target="_blank" rel="noopener">Browse Knowledge Base &rarr;</a>
    <hr><h2>What happens next</h2><ol><li>Your request is reviewed.</li><li>A technician is assigned.</li><li>Follow updates in My Tickets.</li></ol>
</aside>
</div>
<dialog id="guide-dialog" aria-labelledby="guide-label"><header><strong id="guide-label">Self-service guide</strong><button type="button" class="secondary" id="close-guide">Return to ticket</button></header>
    <iframe title="Knowledge Base reader" src="about:blank"></iframe></dialog>
<script defer src="<?= BASE_URL ?>/assets/ticket-guides.js?v=1"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
