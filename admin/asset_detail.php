<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$assetId = (int) ($_GET['id'] ?? 0);
$asset = get_asset($pdo, $assetId);
if (!$asset) { http_response_code(404); exit('Asset not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newStatus = $_POST['asset_status'] ?? '';
    if (in_array($newStatus, ['Active','Under Repair','Retired'], true) && $newStatus !== $asset['asset_status']) {
        $pdo->beginTransaction();
        $previous=auto_query($pdo,'SELECT asset_status FROM assets WHERE asset_id=? FOR UPDATE',[$assetId])->fetchColumn();
        if ($previous===$newStatus) { $pdo->commit(); redirect('/admin/asset_detail.php?id='.$assetId); }
        $pdo->prepare('UPDATE assets SET asset_status = ? WHERE asset_id = ?')->execute([$newStatus, $assetId]);
        $tickets = asset_tickets($pdo, $assetId);
        foreach ($tickets as $ticket) {
            record_history($pdo, (int) $ticket['ticket_id'], current_user()['user_id'], 'Asset Status Changed', $previous, $newStatus);
        }
        audit_event($pdo,current_user(),'Asset Updated','Asset',(string)$assetId,$previous.' -> '.$newStatus);
        $pdo->commit();
        flash('success', 'Asset status updated.');
        redirect('/admin/asset_detail.php?id=' . $assetId);
    }
}

$tickets = asset_tickets($pdo, $assetId);
$openTickets = count(array_filter($tickets, fn($ticket) => !in_array($ticket['status'], ['Resolved','Closed'], true)));
$pageTitle = $asset['asset_tag'];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Asset detail</p><h1><?= e($asset['asset_tag'] . ' - ' . $asset['asset_name']) ?></h1></div><a class="button secondary" href="<?= BASE_URL ?>/admin/assets.php">Back to assets</a></div>
<section class="panel asset-detail-panel">
    <div class="detail-grid">
        <div><strong>Type</strong><span><?= e($asset['asset_type']) ?></span></div>
        <div><strong>Status</strong><span class="badge <?= asset_badge_class($asset['asset_status']) ?>"><?= e($asset['asset_status']) ?></span></div>
        <div><strong>Location</strong><span><?= e($asset['location']) ?></span></div>
        <div><strong>Purchase date</strong><span><?= e($asset['purchase_date'] ?: 'Unknown') ?></span></div>
        <div><strong>Warranty expires</strong><span><?= e($asset['warranty_expiration'] ?: 'Unknown') ?></span></div>
        <div><strong>Total linked tickets</strong><span><?= count($tickets) ?></span></div>
        <div><strong>Open issues</strong><span><?= $openTickets ?></span></div>
    </div>
    <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <label>Update status<select name="asset_status"><?php foreach (['Active','Under Repair','Retired'] as $item): ?><option <?= $asset['asset_status'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <button type="submit">Save asset status</button>
    </form>
</section>
<section class="panel table-wrap ticket-table-panel">
    <div class="panel-heading"><h2>Related tickets</h2><span class="muted"><?= count($tickets) ?> linked requests</span></div>
    <table>
        <thead><tr><th>ID</th><th>Title</th><th>Requester</th><th>Technician</th><th>Priority</th><th>Status</th><th>Due date</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): ?>
            <tr>
                <td>#<?= (int) $ticket['ticket_id'] ?></td>
                <td><?= e($ticket['title']) ?></td>
                <td><?= e($ticket['requester_name']) ?></td>
                <td><?= e($ticket['technician_name'] ?: 'Unassigned') ?></td>
                <td><span class="badge <?= priority_badge_class($ticket['priority_name']) ?>"><?= e($ticket['priority_name']) ?></span></td>
                <td><span class="badge <?= status_badge_class($ticket['status']) ?>"><?= e($ticket['status']) ?></span></td>
                <td><?= e($ticket['due_date']) ?></td>
                <td><a class="button small secondary" href="<?= BASE_URL ?>/admin/ticket_detail.php?id=<?= (int) $ticket['ticket_id'] ?>">Manage</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="8">No tickets are linked to this asset yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
