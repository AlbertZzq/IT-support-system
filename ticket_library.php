<?php
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/ui.php';
$role = require_portal_role();
$pdo = db();
$uid = (int)current_user()['user_id'];
$scope = match ($role) {
    'Administrator' => '1=1',
    'Requester' => 't.requester_id=?',
    'Technician' => 't.assigned_to=?',
};
$scopeArgs = $role === 'Administrator' ? [] : [$uid];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $action = $_POST['action'] ?? '';
    if (!$id || !in_array($action, ['archive','restore'], true)) { http_response_code(400); exit('Invalid library action.'); }
    $pdo->beginTransaction();
    try {
        $expired = auto_query($pdo, 'SELECT '.QUEUE_EXPIRED_SQL." FROM tickets t WHERE t.ticket_id=? AND $scope FOR UPDATE", [$id,...$scopeArgs])->fetchColumn();
        if ($expired === false) {
            $pdo->rollBack(); http_response_code(404); exit('Ticket not available.');
        }
        if ($expired) {
            $pdo->rollBack();
            flash('info', 'This ticket is library-only under the queue retention rules. Its details and history are still available.');
            header('Location: '.portal_url('ticket_library.php',['q'=>'#'.$id]),true,303); exit;
        }
        if ($action === 'archive') {
            auto_query($pdo, 'INSERT INTO ticket_archives(user_id,ticket_id) VALUES (?,?) ON DUPLICATE KEY UPDATE ticket_id=VALUES(ticket_id)', [$uid,$id]);
        } else {
            auto_query($pdo, 'DELETE FROM ticket_archives WHERE user_id=? AND ticket_id=?', [$uid,$id]);
        }
        $pdo->commit();
    } catch (Throwable $err) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $err;
    }
    flash('success', $action === 'archive' ? "Ticket #$id removed from your queue. Its history is still available here." : "Ticket #$id restored to your queue.");
    if ($action === 'archive' && ($_POST['source'] ?? '') === 'queue') {
        flash('success', "Ticket #$id removed from your queue. Restore it in Ticket Library.");
        http_response_code(204); exit;
    }
    header('Location: '.portal_url('ticket_library.php',['view'=>$action==='archive'?'archived':'all']),true,303); exit;
}

$view = in_array($_GET['view'] ?? '', ['archived','completed','old_due'], true) ? $_GET['view'] : 'all';
$q = is_string($_GET['q'] ?? '') ? trim($_GET['q'] ?? '') : '';
$from = " FROM tickets t LEFT JOIN ticket_archives a ON a.ticket_id=t.ticket_id AND a.user_id=? WHERE $scope";
$args = [$uid,...$scopeArgs];
if ($view === 'archived') $from .= ' AND a.ticket_id IS NOT NULL';
if ($view === 'completed') $from .= ' AND '.QUEUE_COMPLETED_EXPIRED_SQL;
if ($view === 'old_due') $from .= ' AND '.QUEUE_DUE_EXPIRED_SQL;
if ($q !== '') {
    $from .= ' AND (t.title LIKE ? OR t.ticket_id=?)';
    array_push($args, '%'.$q.'%', ctype_digit(ltrim($q,'#')) ? (int)ltrim($q,'#') : 0);
}
$total = (int)auto_query($pdo,'SELECT COUNT(*)'.$from,$args)->fetchColumn();
$page = queue_page($total);
$rows = auto_query($pdo,'SELECT t.ticket_id,t.title,t.status,t.created_at,a.archived_at,'.QUEUE_EXPIRED_SQL.' AS queue_expired'.$from.' ORDER BY t.created_at DESC,t.ticket_id DESC LIMIT '.QUEUE_PAGE_SIZE.' OFFSET '.(($page-1)*QUEUE_PAGE_SIZE),$args)->fetchAll();
$detail = BASE_URL.dirname(role_dashboard($role)).'/ticket_detail.php?id=';
$pageTitle = 'Ticket Library';
require __DIR__.'/includes/header.php';
?>
<div class="page-heading"><div><h1>Ticket Library</h1><p>Browse current and past tickets you can access. Deleting from your queue only archives your copy. It does not close the ticket or stop SLA tracking.</p></div></div>
<section class="panel" id="library">
<form class="filters" method="get">
    <input type="hidden" name="role" value="<?= e($role) ?>">
    <label>Search<input name="q" placeholder="Ticket ID or title" value="<?= e($q) ?>"></label>
    <label>Show<select name="view"><option value="all">All tickets</option><option value="archived" <?= $view==='archived'?'selected':'' ?>>Archived by me</option><option value="completed" <?= $view==='completed'?'selected':'' ?>>Completed over 7 days ago</option><option value="old_due" <?= $view==='old_due'?'selected':'' ?>>Due over a year ago</option></select></label>
    <button>Apply filters</button>
</form>
<h2><?= match($view) {'archived'=>'Archived by me', 'completed'=>'Completed over 7 days ago', 'old_due'=>'Due over a year ago', default=>'All accessible tickets'} ?> (<?= $total ?>)</h2>
<div class="table-wrap"><table><thead><tr><th>Ticket</th><th>Status</th><th>Created</th><th>My queue</th><th>Action</th></tr></thead><tbody>
<?php foreach ($rows as $ticket): $archived = $ticket['archived_at'] !== null; ?>
<tr><td><a href="<?= e($detail.(int)$ticket['ticket_id']) ?>">#<?= (int)$ticket['ticket_id'] ?> <?= e($ticket['title']) ?></a></td>
<td><?= e($ticket['status']) ?></td><td><?= e($ticket['created_at']) ?></td><td><?= $ticket['queue_expired']?'Library only':($archived?'Archived':'In my queue') ?></td>
<td><?php require __DIR__.'/includes/library_action.php'; ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5">No matching tickets.</td></tr><?php endif; ?>
</tbody></table></div>
<?php queue_pager($total,$page,'library'); ?>
</section>
<?php require __DIR__.'/includes/footer.php'; ?>
