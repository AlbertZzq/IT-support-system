<?php
if (!isset($pdo, $ticket, $comments, $history)) { http_response_code(404); exit; }
$triageNow = $triageNow ?? triage_clock($pdo);
$sla = calculate_sla_status($ticket['status'], $ticket['due_date'], $triageNow->setTime(0, 0));
$ticketRisk = sla_risk($ticket, $triageNow);
$viewerRole = current_user()['role_name'] ?? '';
$staff = in_array($viewerRole, ['Administrator', 'Technician'], true);
$completed = !triage_is_active($ticket);
$resolution = $completed ? resolution_events($history) : [];
$attachments = array_filter(array_merge([[
    'attachment_path' => $ticket['attachment_path'], 'full_name' => $ticket['requester_name'],
    'created_at' => $ticket['created_at'], 'comment_id' => null,
]], $comments), fn($item) => !empty($item['attachment_path']));
?>
<div class="ticket-page-heading">
    <p class="breadcrumb"><a href="<?= e(BASE_URL . role_dashboard($viewerRole)) ?>#<?= $viewerRole === 'Requester' ? 'ticket-list' : 'ticket-queue' ?>">Back to ticket queue</a><span>/</span> Ticket #<?= (int) $ticket['ticket_id'] ?></p>
    <div class="ticket-title-row"><h1><?= e($ticket['title']) ?></h1><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?> priority</span></div>
    <div class="case-header-meta"><p class="ticket-byline">Created by <strong><?= e($ticket['requester_name']) ?></strong> &middot; <time><?= e($ticket['created_at']) ?></time></p><a class="button small secondary" href="#ticket-actions">Ticket actions</a></div>
    <?php if ($viewerRole === 'Technician' && !$completed && technician_can_set_status($ticket['status'], 'Resolved')): ?>
    <details class="ticket-completion">
        <summary class="button small">Complete ticket</summary>
        <form method="post" class="panel stack">
            <?= csrf_field() ?><input type="hidden" name="action" value="complete">
            <label>Resolution note<textarea name="resolution_note" rows="2" maxlength="255" placeholder="Describe the fix and how you verified it." required></textarea></label>
            <div><button type="submit">Mark as resolved</button></div>
        </form>
    </details>
    <?php endif; ?>
    <div class="workflow-tracker" aria-label="Ticket workflow progress">
        <?php foreach (workflow_steps() as $step): ?><span class="<?= workflow_step_class($ticket['status'], $step) ?>"><?= e($step) ?></span><?php endforeach; ?>
    </div>
</div>
<div class="ticket-workspace">
    <div class="ticket-main">
        <section class="panel ticket-description">
            <h2>Description</h2><p><?= nl2br(e($ticket['description'])) ?></p>
            <?php if (!$completed && ($reason = latest_history_value($history, 'Reopen Reason')) !== null): ?><p><strong>Last reopen reason:</strong> <?= nl2br(e($reason)) ?></p><?php endif; ?>
            <nav class="case-links" aria-label="Ticket sections"><a href="#conversation">Conversation</a><a href="#ticket-actions">Actions</a><?php if ($attachments): ?><a href="#ticket-files">Attachments (<?= count($attachments) ?>)</a><?php endif; ?><a href="#activity">Activity timeline</a><?php if ($completed): ?><a href="#resolution">Resolution</a><?php endif; ?></nav>
        </section>
        <section class="panel conversation-panel" id="conversation">
            <div class="panel-heading"><h2>Conversation <span class="count-pill"><?= count($comments) ?></span></h2><span class="muted">Public replies</span></div>
            <?php if (!$comments): ?><div class="empty-state">No replies yet. Add a message to start the conversation.</div><?php endif; ?>
            <?php foreach ($comments as $comment): ?>
            <article class="comment message">
                <?= ui_avatar($comment['full_name']) ?>
                <div class="message-body">
                    <div class="message-heading"><strong><?= e($comment['full_name']) ?></strong><span class="message-role"><?= e($comment['role_name']) ?></span><time><?= e($comment['created_at']) ?></time></div>
                    <p><?= nl2br(e($comment['comment_text'])) ?></p>
                    <?php if (!empty($comment['attachment_path'])): ?><a class="attachment-link" href="#file-<?= (int) $comment['comment_id'] ?>"><?= ui_icon('tickets') ?> See attached file</a><?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
            <form method="post" enctype="multipart/form-data" class="stack reply-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="comment">
                <label>Public reply<textarea id="public-reply" name="comment_text" rows="3" placeholder="Write a reply..." required></textarea></label>
                <div class="reply-actions"><label>Optional attachment<input type="file" name="attachment" accept=".png,.jpg,.jpeg,.pdf,.txt,.log"><span class="muted">PNG, JPG, PDF, TXT or LOG. Up to 5 MB.</span></label><button type="submit">Post Reply</button></div>
            </form>
        </section>
        <?php if ($staff): ?>
        <section class="panel staff-panel">
            <div class="panel-heading"><h2>Internal Notes</h2><span class="badge neutral">Staff only</span></div>
            <p class="muted">Private to the support team. To contact the requester, use <a href="#public-reply">Public reply</a>.</p>
            <?php if (!$internalNotes): ?><p class="muted">No internal notes. Notes are never shared with the requester.</p><?php endif; ?>
            <?php foreach ($internalNotes as $note): ?>
            <article class="comment message internal-note">
                <?= ui_avatar($note['full_name']) ?><div class="message-body"><div class="message-heading"><strong><?= e($note['full_name']) ?></strong><span class="message-role"><?= e($note['role_name']) ?></span><time><?= e($note['created_at']) ?></time></div><p><?= nl2br(e($note['note_text'])) ?></p></div>
            </article>
            <?php endforeach; ?>
            <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="internal_note"><label>Add internal note<textarea name="internal_note" id="staff-note" rows="3" placeholder="Troubleshooting details for support staff..." required></textarea></label><div><button type="submit" class="secondary">Save internal note</button></div></form>
        </section>
        <?php endif; ?>
        <details class="panel case-files" id="ticket-files" <?= $attachments ? 'open' : '' ?>><summary>Attachments <span class="count-pill"><?= count($attachments) ?></span></summary>
            <?php if (!$attachments): ?><p class="muted">No files attached.</p><?php endif; ?>
            <?php foreach ($attachments as $file):
                $filePath = attachment_file_path($file['attachment_path']);
                $params = ['ticket_id' => $ticket['ticket_id']];
                if ($file['comment_id']) { $params['comment_id'] = $file['comment_id']; }
            ?>
            <article class="case-file" id="file-<?= (int) $file['comment_id'] ?>">
                <?= ui_icon('tickets') ?><div><strong><?= $file['comment_id'] ? 'Reply attachment' : 'Original attachment' ?></strong>
                <?php if ($filePath): ?><small>Stored name: <?= e(basename($filePath)) ?> &middot; <?= e(strtoupper(pathinfo($filePath, PATHINFO_EXTENSION))) ?> &middot; <?= number_format(filesize($filePath)) ?> bytes</small><?php endif; ?>
                <small><?= e($file['full_name']) ?> &middot; <?= e($file['created_at']) ?></small></div>
                <?php if ($filePath): ?><a href="<?= e(portal_url('download_attachment.php', $params)) ?>">Download <?= $file['comment_id'] ? 'comment' : 'ticket' ?> attachment</a><?php else: ?><span class="muted">File unavailable</span><?php endif; ?>
            </article><?php endforeach; ?>
        </details>
        <?php if ($completed): ?>
        <section class="panel resolution-panel" id="resolution"><h2>Resolution</h2>
            <p><?= isset($resolution['note']) ? nl2br(e($resolution['note']['new_value'])) : 'No resolution note was recorded.' ?></p>
            <dl class="case-outcome">
                <?php if (isset($resolution['resolved']) || $ticket['resolved_at']): ?><div><dt>Resolved</dt><dd><?= e($resolution['resolved']['created_at'] ?? $ticket['resolved_at']) ?><?php if (isset($resolution['resolved'])): ?> by <?= e($resolution['resolved']['full_name']) ?><?php endif; ?></dd></div><?php endif; ?>
                <?php if (isset($resolution['closed'])): ?><div><dt>Closed</dt><dd><?= e($resolution['closed']['created_at']) ?> by <?= e($resolution['closed']['full_name']) ?></dd></div><?php endif; ?>
            </dl>
        </section>
        <?php endif; ?>
        <details class="panel activity-panel" id="activity" <?= count($history)<=8?'open':'' ?>><summary>Activity Timeline <span class="count-pill"><?= count($history) ?></span></summary>
            <p class="muted">Oldest to newest &middot; <?= $viewerRole === 'Requester' ? 'Public events' : 'Staff audit trail' ?></p>
            <?php if (!$history): ?><p class="muted">No activity recorded yet.</p><?php endif; ?>
            <?php foreach ($history as $entry): ?>
            <article class="history-entry" data-history-id="<?= (int) $entry['history_id'] ?>">
                <time datetime="<?= e($entry['created_at']) ?>"><?= e($entry['created_at']) ?></time>
                <div><strong><?= e(activity_label($entry)) ?></strong><span><?= e($entry['full_name']) ?></span>
                <?php if ($entry['old_value'] !== null || $entry['new_value'] !== null): ?><small><?php if ($entry['old_value'] !== null): ?><?= e($entry['old_value']) ?> &rarr; <?php endif; ?><?= e($entry['new_value'] ?? '') ?></small><?php endif; ?></div>
            </article>
            <?php endforeach; ?>
        </details>
    </div>
    <aside class="ticket-aside" aria-label="Ticket information and actions">
        <section class="panel">
            <h2>Ticket Information</h2>
            <dl class="ticket-properties">
                <div><dt>Status</dt><dd><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></dd></div>
                <div><dt>Priority</dt><dd><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></dd></div>
                <div><dt>Assignee</dt><dd><span class="person"><?php if ($ticket['technician_name']): ?><?= ui_avatar($ticket['technician_name']) ?><?php endif; ?><?= e($ticket['technician_name'] ?: 'Unassigned') ?></span></dd></div>
                <div><dt>SLA Risk</dt><dd><?= ui_sla_risk($ticketRisk) ?><small><?= e(triage_time_label($ticket, $triageNow)) ?></small></dd></div>
                <div><dt>Requester</dt><dd><span class="person"><?= ui_avatar($ticket['requester_name']) ?><?= e($ticket['requester_name']) ?></span></dd></div>
                <div><dt>Category</dt><dd><?= e($ticket['category_name']) ?></dd></div>
                <div><dt>Created</dt><dd><?= e($ticket['created_at']) ?></dd></div>
                <div><dt>Due date</dt><dd class="<?= $sla === 'Overdue' ? 'due-warning' : '' ?>"><?= e($ticket['due_date'] ?: 'No due date') ?></dd></div>
                <?php if (!empty($ticket['asset_id'])): ?>
                <div><dt>Asset</dt><dd><?php if ($viewerRole === 'Administrator'): ?><a href="<?= BASE_URL ?>/admin/asset_detail.php?id=<?= (int) $ticket['asset_id'] ?>"><?= e($ticket['asset_tag']) ?></a><?php else: ?><?= e($ticket['asset_tag']) ?><?php endif; ?><small><?= e($ticket['asset_name']) ?></small><span class="badge <?= asset_badge_class($ticket['asset_status']) ?>"><?= e($ticket['asset_status']) ?></span></dd></div>
                <?php endif; ?>
            </dl>
            <details class="extra-properties"><summary>Additional details</summary><dl class="ticket-properties">
                <div><dt>Calendar SLA</dt><dd><?= e($ticket['due_date'] || $completed ? $sla : 'No due date') ?></dd></div>
                <div><dt>Impact / urgency</dt><dd><?= e(($ticket['impact'] ?? 'Medium') . ' / ' . ($ticket['urgency'] ?? 'Medium')) ?></dd></div>
                <div><dt>Reopened</dt><dd><?= (int) ($ticket['reopened_count'] ?? 0) ?> times</dd></div>
                <div><dt>Updated</dt><dd><?= e($ticket['updated_at']) ?></dd></div>
                <?php if (!empty($ticket['asset_id'])): ?><div><dt>Asset type</dt><dd><?= e($ticket['asset_type']) ?></dd></div><div><dt>Location</dt><dd><?= e($ticket['asset_location']) ?></dd></div><?php endif; ?>
            </dl></details>
            <?php if (!empty($ticket['escalated'])): ?><div class="escalation-note"><span class="badge danger">Escalated</span><p><?= e($ticket['escalation_reason'] ?: 'Management attention required.') ?></p></div><?php endif; ?>
        </section>
        <?php if ($staff): ?>
        <section class="panel support-insights"><h2><?= ui_icon('clock') ?> Smart Support Insights</h2>
            <?php if (!$completed): ?>
            <div class="insight-score"><strong>Smart Priority Score</strong><?= ui_smart_score(smart_priority($ticket, $triageNow)) ?></div>
            <p><?= ui_sla_risk($ticketRisk) ?> <?= e(triage_time_label($ticket, $triageNow)) ?></p>
            <?php if ($viewerRole === 'Administrator'): ?><div class="case-recommendation"><strong>Recommended technician</strong><p><?= $recommended ? e($recommended['full_name']) . ' has the lowest weighted workload (' . (int) $recommended['workload_score'] . ' points, ' . (int) $recommended['active_tickets'] . ' active).' : 'No eligible technician is available.' ?> <a href="<?= BASE_URL ?>/admin/assign_ticket.php?id=<?= (int) $ticket['ticket_id'] ?>">Review workloads</a></p></div><?php endif; ?>
            <?php else: ?><p><?= ui_sla_risk($ticketRisk) ?> No active score or assignment recommendation.</p><?php endif; ?>
            <p class="case-next"><strong>Next action</strong> <?= e(triage_recommended_action($ticket, $triageNow)) ?></p>
        </section>
        <?php endif; ?>
        <section class="panel case-actions" id="ticket-actions"><h2>Actions</h2>
            <nav aria-label="Discussion actions" class="case-links"><a href="#public-reply">Write a reply</a><?php if ($staff): ?><a href="#staff-note">Add internal note</a><?php endif; ?></nav>
            <?= $ticketActions ?? '' ?>
            <p class="muted">Removing this ticket from your queue keeps its history in your Ticket Library.</p>
            <?php $archived = (bool)auto_query($pdo, 'SELECT 1 FROM ticket_archives WHERE user_id=? AND ticket_id=?', [current_user()['user_id'],$ticket['ticket_id']])->fetchColumn();
            require __DIR__.'/library_action.php'; ?>
        </section>
    </aside>
</div>
