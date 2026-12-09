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
    $pdo->beginTransaction();
    auto_query($pdo,'SELECT ticket_id FROM tickets WHERE ticket_id=? FOR UPDATE',[$ticketId]);
    $name=assignment_name($pdo,$technicianId);
    if (!$name) {
        $pdo->rollBack();
        flash('error', 'Select a valid technician.');
    } else {
        $ticket=get_ticket($pdo,$ticketId);
        if ((int)$ticket['assigned_to']===$technicianId) {
            $pdo->commit();
            redirect('/admin/ticket_detail.php?id=' . $ticketId);
        }
        $oldName = $ticket['technician_name'] ?: 'Unassigned';
        $newStatus = $ticket['status'] === 'Submitted' ? 'Assigned' : $ticket['status'];
        $pdo->prepare('UPDATE tickets SET assigned_to = ?, status = ? WHERE ticket_id = ?')->execute([$technicianId, $newStatus, $ticketId]);
        record_history($pdo, $ticketId, current_user()['user_id'], 'Ticket Assigned', $oldName, $name);
        if ($newStatus !== $ticket['status']) {
            record_history($pdo, $ticketId, current_user()['user_id'], 'Status Changed', $ticket['status'], $newStatus);
        }
        flash('success', 'Ticket assigned successfully.');
        $pdo->commit();
        automation_after_commit($pdo,$ticketId);
        redirect('/admin/ticket_detail.php?id=' . $ticketId);
    }
}

$technicians = technicians($pdo);
$triageNow = triage_clock($pdo);
$recommendations = rank_technicians($technicians, triage_tickets($pdo), $triageNow);
$recommended = $recommendations[0] ?? null;
$pageTitle = 'Assign Ticket';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="assignment-layout">
<section class="panel narrow-panel">
    <p class="eyebrow">Ticket #<?= $ticketId ?></p><h1>Assign technician</h1>
    <p><?= e($ticket['title']) ?></p>
    <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
        <label>Technician<select name="assigned_to" required><option value="">Select technician</option><?php foreach ($technicians as $technician): ?><option value="<?= (int) $technician['user_id'] ?>"><?= e($technician['full_name']) ?></option><?php endforeach; ?></select></label>
        <div class="form-actions"><button type="submit">Assign ticket</button><a class="button secondary" href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= $ticketId ?>">Cancel</a></div>
    </form>
</section>
<section class="panel technician-recommendation" aria-labelledby="recommendation-title">
    <h2 id="recommendation-title">Technician Recommendation</h2>
    <?php if (!$recommended): ?>
        <p class="muted">No eligible technician accounts are available. An administrator must review the accounts before assigning this ticket.</p>
    <?php else: ?>
        <p><strong><?= e($recommended['full_name']) ?></strong> <span class="badge info">Recommended</span></p>
        <p class="triage-caption">Recommended because this technician currently has the lowest active workload.</p>
        <div class="table-wrap"><table><thead><tr><th>Technician</th><th>Active tickets</th><th>Workload score</th><th>Result</th></tr></thead><tbody>
        <?php foreach ($recommendations as $index => $candidate): ?>
        <tr data-technician-id="<?= $candidate['user_id'] ?>" data-active-count="<?= $candidate['active_tickets'] ?>" data-workload-score="<?= $candidate['workload_score'] ?>"><td><?= e($candidate['full_name']) ?></td><td><?= $candidate['active_tickets'] ?></td><td><?= $candidate['workload_score'] ?></td><td><?= $index === 0 ? 'Recommended' : 'Alternative' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p class="muted triage-caption">Ties: fewer active tickets, then lower user ID. Assigned work +1; In Progress +2 instead. High +1, Critical +2, overdue +1. Resolved/Closed excluded.</p>
        <p class="muted triage-caption">As of <?= e($triageNow->format('Y-m-d H:i T')) ?>. Select any eligible technician to assign manually.</p>
    <?php endif; ?>
</section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
