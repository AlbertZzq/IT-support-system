<?php
require_once __DIR__.'/includes/functions.php';
$role=require_portal_role(); $p=db(); $uid=current_user()['user_id'];
$url=portal_url('notifications.php');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=$_POST['action']??'';
    if ($action==='read_all') {
        auto_query($p,'UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0',[$uid]);
    } elseif (in_array($action,['read','unread'],true)) {
        $key=$_POST['event_key']??'';
        if (!is_string($key) || !auto_query($p,'SELECT 1 FROM notifications WHERE user_id=? AND event_key=?',[$uid,$key])->fetchColumn()) {
            access_failure('Notification',null,'Personal notification not available to this user.');
            http_response_code(403); exit('Notification not available.');
        }
        auto_query($p,'UPDATE notifications SET is_read=? WHERE user_id=? AND event_key=?',[(int)($action==='read'),$uid,$key]);
    } else { http_response_code(400); exit('Invalid notification action.'); }
    header('Location: '.$url); exit;
}
$unread=(int)auto_query($p,'SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0',[$uid])->fetchColumn();
$folder=dirname(role_dashboard($role));
if (isset($_GET['preview'])) {
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    if ($_GET['preview']==='count') { echo json_encode(['unread'=>$unread]); exit; }
    $recent=auto_query($p,'SELECT ticket_id,title,message,created_at,is_read FROM notifications WHERE user_id=? ORDER BY notification_id DESC LIMIT 4',[$uid])->fetchAll();
    foreach ($recent as &$item) { $item['url']=BASE_URL.$folder.'/ticket_detail.php?id='.$item['ticket_id']; }
    echo json_encode(['unread'=>$unread,'recent'=>$recent]); exit;
}
$types=['Ticket Created','Ticket Assigned','Ticket Reassigned','Ticket Status Changed','New Ticket Comment','SLA Warning','SLA Breach','Automation Failure','Assignment review','Ticket Escalated','Ticket Update'];
$type=$_GET['type']??''; $only=($_GET['view']??'')==='unread';
$where='user_id=?'; $args=[$uid];
if ($only) { $where.=' AND is_read=0'; }
if ($type!=='') {
    if (!in_array($type,$types,true)) { http_response_code(400); exit('Invalid type'); }
    $where.=' AND title=?'; $args[]=$type;
}
$count=(int)auto_query($p,"SELECT COUNT(*) FROM notifications WHERE $where",$args)->fetchColumn();
$pages=max(1,(int)ceil($count/20)); $page=max(1,min($pages,(int)($_GET['page']??1)));
$rows=auto_query($p,"SELECT * FROM notifications WHERE $where ORDER BY notification_id DESC LIMIT 20 OFFSET ".(20*($page-1)),$args)->fetchAll();
$pageTitle='Notifications';
require __DIR__.'/includes/header.php';
?>
<div class="page-heading"><div><p class="eyebrow">Personal inbox</p><h1>Notifications</h1><p class="muted"><?= $unread ?> unread updates</p></div>
<form method="post"><?= csrf_field() ?><button name="action" value="read_all" <?= !$unread?'disabled':'' ?>>Mark all as read</button></form></div>
<section class="panel"><form class="filters" method="get"><input type="hidden" name="role" value="<?= e($role) ?>"><label>Show<select name="view"><option>All</option><option value="unread" <?= $only?'selected':'' ?>>Unread</option></select></label>
<label>Type<select name="type"><option value="">All types</option><?php foreach ($types as $v): ?><option <?= $type===$v?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label><button>Filter</button></form></section>
<section class="panel"><?php if (!$rows): ?><p class="muted">No notifications match this view.</p><?php endif; ?>
<?php foreach ($rows as $n): ?><article class="comment" data-event-key="<?= e($n['event_key']) ?>">
<div class="panel-heading"><strong><?= ui_icon('bell') ?> <?= e($n['title']) ?> · <a href="<?= BASE_URL.$folder ?>/ticket_detail.php?id=<?= (int)$n['ticket_id'] ?>">Ticket #<?= (int)$n['ticket_id'] ?></a></strong><span class="badge <?= $n['is_read']?'neutral':'info' ?>"><?= $n['is_read']?'Read':'Unread' ?></span></div>
<p><?= e($n['message']) ?></p><div class="panel-heading"><time><?= e($n['created_at']) ?></time><form method="post"><?= csrf_field() ?><input type="hidden" name="event_key" value="<?= e($n['event_key']) ?>"><button class="small secondary" name="action" value="<?= $n['is_read']?'unread':'read' ?>">Mark <?= $n['is_read']?'unread':'read' ?></button></form></div></article><?php endforeach; ?>
<nav aria-label="Inbox pages">Page <?= $page ?> of <?= $pages ?> <?php foreach ([-1=>'Previous',1=>'Next'] as $step=>$label): if ($page+$step<1 || $page+$step>$pages) continue; ?><a href="<?= e(portal_url('notifications.php',['page'=>$page+$step,'type'=>$type,'view'=>$only?'unread':'all'])) ?>"><?= $label ?></a> <?php endforeach; ?></nav></section>
<?php require __DIR__.'/includes/footer.php';
