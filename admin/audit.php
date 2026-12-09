<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator');
if ($_SERVER['REQUEST_METHOD']!=='GET') { header('Allow: GET'); http_response_code(405); exit('Audit records are read-only.'); }
$p=db(); $pageTitle='Audit Logs'; $pageClass='admin-controls';
foreach ($_GET as $value) if (!is_string($value)) { http_response_code(400); exit('Invalid filter.'); }
$q=trim($_GET['q']??''); $action=$_GET['action']??''; $actor=$_GET['actor']??''; $result=$_GET['result']??'';
$from=$_GET['from']??''; $to=$_GET['to']??'';
$where=[]; $args=[];
foreach (['action'=>$action,'actor_id'=>$actor,'result'=>$result] as $col=>$v) {
    if ($v!=='') { $where[]="$col=?"; $args[]=$v; }
}
foreach ([$from,$to] as $date) {
    if ($date!=='' && (strlen($date)!==10 || !triage_timestamp($date,new DateTimeZone('UTC')))) { http_response_code(400); exit('Invalid calendar date.'); }
}
if (($from && $to && $from>$to)||($actor!==''&&!ctype_digit($actor))||!in_array($result,['','Success','Failure'],true)||mb_strlen($q)>120) {
    http_response_code(400); exit('Invalid audit filters.');
}
if ($from!=='') { $where[]='occurred_at>=?'; $args[]=$from; }
if ($to!=='') { $where[]='occurred_at<DATE_ADD(?, INTERVAL 1 DAY)'; $args[]=$to; }
if ($q!=='') {
    $where[]='(actor_name LIKE ? OR action LIKE ? OR target LIKE ? OR summary LIKE ? OR entity LIKE ?)';
    array_push($args,...array_fill(0,5,'%'.$q.'%'));
}
$sql=' FROM audit_events'.($where?' WHERE '.implode(' AND ',$where):'');
$count=(int)auto_query($p,'SELECT COUNT(*)'.$sql,$args)->fetchColumn();
$pages=max(1,(int)ceil($count/25)); $page=max(1,min($pages,(int)($_GET['page']??1)));
$filters=array_filter(compact('q','action','actor','result','from','to'),fn($v)=>$v!=='');
$link=fn($extra)=>'?'.http_build_query($extra+$filters);
if (isset($_GET['export'])) {
    if ($_GET['export']!=='csv') { http_response_code(400); exit('Unknown export format.'); }
    require_once __DIR__.'/../includes/analytics.php';
    $rows=auto_query($p,'SELECT log_id,occurred_at,actor_id,actor_name,action,entity,target,result,summary,request_ip'.$sql.' ORDER BY log_id DESC LIMIT 5000',$args)->fetchAll(PDO::FETCH_NUM);
    audit_event($p,current_user(),'Audit Export','Audit',null,count($rows).' filtered rows exported.');
    header('Cache-Control: no-store'); header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="audit-log.csv"');
    $out=fopen('php://output','w'); analytics_csv_row($out,['ID','Timestamp (database time)','Actor ID','Actor','Action','Entity','Target ID','Result','Change summary','Request IP']);
    foreach ($rows as $row) analytics_csv_row($out,$row); exit;
}
$rows=auto_query($p,'SELECT *'.$sql.' ORDER BY log_id DESC LIMIT 25 OFFSET '.(25*($page-1)),$args)->fetchAll();
$actions=$p->query('SELECT DISTINCT action FROM audit_events ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$actors=$p->query('SELECT user_id,full_name FROM users ORDER BY full_name')->fetchAll();
require __DIR__.'/../includes/header.php'; ?>
<div class="page-heading"><div><p class="eyebrow">Administration</p><h1>Audit Logs</h1><p class="muted">Recorded events in database time. Expand a summary to inspect its source.</p></div><a class="button secondary" href="<?= e($link(['export'=>'csv'])) ?>">Export CSV (up to 5,000)</a></div>
<section class="panel"><form class="filters" method="get">
<label>Search<input name="q" maxlength="120" value="<?= e($q) ?>"></label><label>From<input type="date" name="from" value="<?= e($from) ?>"></label><label>Through<input type="date" name="to" value="<?= e($to) ?>"></label>
<label>Event<select name="action"><option value="">All events</option><?php foreach ($actions as $v): ?><option <?= $action===$v?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
<label>User<select name="actor"><option value="">All actors</option><?php foreach ($actors as $a): ?><option value="<?= (int)$a['user_id'] ?>" <?= $actor==(string)$a['user_id']?'selected':'' ?>><?= e($a['full_name']) ?></option><?php endforeach; ?></select></label>
<label>Result<select name="result"><option value="">All results</option><?php foreach (['Success','Failure'] as $v): ?><option <?= $result===$v?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></label><button>Apply filters</button><a href="audit.php">Reset</a></form></section>
<section class="panel"><h2>Events (<?= $count ?>)</h2><?php if (!$rows): ?><p>No matching events.</p><?php else: ?><div class="table-wrap"><table><thead><tr><?php foreach (['Timestamp','User','Action','Target','Result','Details'] as $col): ?><th><?= $col ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($rows as $r): ?>
<tr><td><?= e($r['occurred_at']) ?></td><td><?= e($r['actor_name']) ?></td><td><?= e($r['action']) ?></td><td><?= e($r['entity'].' '.$r['target']) ?></td><td><span class="badge <?= $r['result']==='Failure'?'danger':'neutral' ?>"><?= e($r['result']) ?></span></td><td><details><summary>Event #<?= (int)$r['log_id'] ?></summary><p><?= e($r['summary']) ?></p><small>Actor ID: <?= e($r['actor_id']??'N/A') ?> · IP: <?= e($r['request_ip']??'Not recorded') ?></small></details></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?><nav>Page <?= $page ?> of <?= $pages ?> <?php if ($page>1): ?><a href="<?= e($link(['page'=>$page-1])) ?>">Previous</a><?php endif; ?> <?php if ($page<$pages): ?><a href="<?= e($link(['page'=>$page+1])) ?>">Next</a><?php endif; ?></nav></section>
<?php require __DIR__.'/../includes/footer.php';
