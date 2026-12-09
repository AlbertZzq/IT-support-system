<?php

require_once __DIR__ . '/../includes/functions.php';
require_role('Administrator');
$pdo = db();
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';

$stmt = $pdo->prepare(
    'SELECT a.*, u.full_name assigned_user,
            COUNT(t.ticket_id) ticket_count,
            SUM(CASE WHEN t.status NOT IN ("Resolved", "Closed") THEN 1 ELSE 0 END) open_ticket_count
     FROM assets a
     LEFT JOIN users u ON u.user_id = a.assigned_user_id
     LEFT JOIN tickets t ON t.asset_id = a.asset_id
     WHERE (? = "" OR a.asset_status = ?)
       AND (? = "" OR a.asset_type = ?)
     GROUP BY a.asset_id
     ORDER BY open_ticket_count DESC, ticket_count DESC, a.asset_name'
);
$stmt->execute([$status, $status, $type, $type]);
$assets = $stmt->fetchAll();
$underRepair = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE asset_status = 'Under Repair'")->fetchColumn();
$active = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE asset_status = 'Active'")->fetchColumn();
$retired = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE asset_status = 'Retired'")->fetchColumn();

$pageTitle = 'Asset Inventory';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Management</p><h1>Asset inventory</h1><p class="muted">Devices, ownership and related support requests.</p></div></div>
<div class="cards">
    <div class="card"><?= ui_icon('assets') ?><strong>Active assets</strong><span><?= $active ?></span></div>
    <div class="card"><?= ui_icon('alert') ?><strong>Under repair</strong><span><?= $underRepair ?></span></div>
    <div class="card"><?= ui_icon('check') ?><strong>Retired</strong><span><?= $retired ?></span></div>
</div>
<section class="panel filter-panel">
    <form class="filters" method="get">
        <label>Status<select name="status"><option value="">All</option><?php foreach (['Active','Under Repair','Retired'] as $item): ?><option <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Type<select name="type"><option value="">All</option><?php foreach (['Laptop','Desktop','Printer','Router','Server','Software License','Other'] as $item): ?><option <?= $type === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <button type="submit">Filter assets</button>
    </form>
</section>
<section class="panel table-wrap ticket-table-panel">
    <div class="panel-heading"><h2>Devices</h2><span class="muted"><?= count($assets) ?> assets</span></div>
    <table>
        <thead><tr><th>Asset ID</th><th>Device</th><th>Type</th><th>Status</th><th>Assigned user</th><th>Related tickets</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($assets as $asset): ?>
            <tr>
                <td><?= e($asset['asset_tag']) ?></td>
                <td class="ticket-title"><a href="<?= BASE_URL ?>/admin/asset_detail.php?id=<?= (int) $asset['asset_id'] ?>"><?= e($asset['asset_name']) ?></a><small><?= e($asset['location']) ?></small></td>
                <td><?= e($asset['asset_type']) ?></td>
                <td><span class="badge <?= asset_badge_class($asset['asset_status']) ?>"><?= e($asset['asset_status']) ?></span></td>
                <td><span class="person"><?php if ($asset['assigned_user']): ?><?= ui_avatar($asset['assigned_user']) ?><?php endif; ?><?= e($asset['assigned_user'] ?: 'Shared asset') ?></span></td>
                <td><?= (int) $asset['ticket_count'] ?> total <small class="muted">/ <?= (int) $asset['open_ticket_count'] ?> open</small></td>
                <td><a class="button small secondary" href="<?= BASE_URL ?>/admin/asset_detail.php?id=<?= (int) $asset['asset_id'] ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$assets): ?><tr><td colspan="7">No assets match these filters. <a href="<?= BASE_URL ?>/admin/assets.php">Clear filters</a></td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
