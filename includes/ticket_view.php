<?php
$sla = calculate_sla_status($ticket['status'], $ticket['due_date']);
?>
<section class="panel">
    <div class="panel-heading">
        <div>
            <p class="eyebrow">Ticket #<?= (int) $ticket['ticket_id'] ?></p>
            <h1><?= e($ticket['title']) ?></h1>
        </div>
        <span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span>
    </div>
    <div class="detail-grid">
        <div><strong>Requester</strong><span><?= e($ticket['requester_name']) ?></span></div>
        <div><strong>Technician</strong><span><?= e($ticket['technician_name'] ?: 'Unassigned') ?></span></div>
        <div><strong>Category</strong><span><?= e($ticket['category_name']) ?></span></div>
        <div><strong>Priority</strong><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></div>
        <div><strong>Due date</strong><span><?= e($ticket['due_date']) ?></span></div>
        <div><strong>SLA</strong><span class="badge <?= sla_badge_class($sla) ?>"><?= e($sla) ?></span></div>
        <div><strong>Created</strong><span><?= e($ticket['created_at']) ?></span></div>
        <div><strong>Updated</strong><span><?= e($ticket['updated_at']) ?></span></div>
    </div>
    <div class="description">
        <strong>Description</strong>
        <p><?= nl2br(e($ticket['description'])) ?></p>
    </div>
    <?php if ($ticket['attachment_path']): ?>
        <p><a href="<?= BASE_URL ?>/uploads/<?= rawurlencode($ticket['attachment_path']) ?>" target="_blank">View attachment</a></p>
    <?php endif; ?>
</section>

<section class="two-column">
    <div class="panel">
        <h2>Conversation</h2>
        <?php if (!$comments): ?><p class="muted">No comments yet.</p><?php endif; ?>
        <?php foreach ($comments as $comment): ?>
            <article class="comment">
                <div class="comment-meta"><strong><?= e($comment['full_name']) ?></strong> · <?= e($comment['role_name']) ?> · <?= e($comment['created_at']) ?></div>
                <p><?= nl2br(e($comment['comment_text'])) ?></p>
            </article>
        <?php endforeach; ?>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="comment">
            <label>Add comment<textarea name="comment_text" rows="4" required></textarea></label>
            <button type="submit">Post comment</button>
        </form>
    </div>
    <div class="panel">
        <h2>Ticket history</h2>
        <?php foreach ($history as $entry): ?>
            <article class="history-entry">
                <strong><?= e($entry['action_type']) ?></strong>
                <span><?= e($entry['full_name']) ?> · <?= e($entry['created_at']) ?></span>
                <?php if ($entry['old_value'] !== null || $entry['new_value'] !== null): ?>
                    <small><?= e($entry['old_value'] ?: '—') ?> → <?= e($entry['new_value'] ?: '—') ?></small>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
