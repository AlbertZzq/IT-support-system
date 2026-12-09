<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator'); $p=db(); $pageTitle='Automation';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf(); $rule=$_POST['rule']??''; $enabled=$_POST['enabled']??'';
    if (!is_string($rule)||!isset(AUTOMATION_RULES[$rule])||!in_array($enabled,['0','1'],true)) { http_response_code(400); exit('Invalid rule change.'); }
    admin_transaction($p,function() use($p,$enabled,$rule) {
        $changed=auto_query($p,'UPDATE automation_rules SET enabled=? WHERE rule_key=? AND enabled<>?',[(int)$enabled,$rule,(int)$enabled]);
        if ($changed->rowCount()) audit_event($p,current_user(),'Automation Rule Changed','Rule',$rule,$enabled==='1'?'Disabled -> Enabled':'Enabled -> Disabled');
    });
    flash('success','Rule updated.'); redirect('/admin/automation.php');
}
$rules=$p->query("SELECT r.*,j.result,j.executed_at FROM automation_rules r LEFT JOIN automation_jobs j ON j.job_id=(
 SELECT job_id FROM automation_jobs WHERE rule_key=r.rule_key AND executed_at IS NOT NULL ORDER BY executed_at DESC,job_id DESC LIMIT 1)")->fetchAll();
$filter=$_GET['rule']??''; $where=''; $args=[];
if ($filter!=='') {
    if (!is_string($filter)||!isset(AUTOMATION_RULES[$filter])) { http_response_code(400); exit('Invalid rule.'); }
    $where=' WHERE rule_key=?'; $args[]=$filter;
}
$pages=max(1,(int)ceil(auto_query($p,'SELECT COUNT(*) FROM automation_jobs'.$where,$args)->fetchColumn()/25));
$page=max(1,min($pages,(int)($_GET['page']??1)));
$jobs=auto_query($p,'SELECT * FROM automation_jobs'.$where.' ORDER BY job_id DESC LIMIT 25 OFFSET '.(25*($page-1)),$args)->fetchAll();
require __DIR__.'/../includes/header.php'; ?>
<div class="page-heading"><div><p class="eyebrow">Workflow settings</p><h1>Automation</h1><p class="muted">Manage assignment, delivery and deadline rules. Changes apply to new events; pending jobs check again before running.</p></div></div>
<section class="panel"><h2>Automation rules</h2><div class="table-wrap"><table><thead><tr><th>Rule / trigger</th><th>Action</th><th>Last execution</th><th>State</th></tr></thead><tbody>
<?php foreach ($rules as $r): $key=$r['rule_key']; if (!isset(AUTOMATION_RULES[$key])) continue; [$name,$trigger,$action]=AUTOMATION_RULES[$key]; ?>
<tr><td><a href="?rule=<?= e($key) ?>#history"><?= e($name) ?></a><br><small><?= e($trigger) ?></small></td><td><?= e($action) ?></td><td><?= e($r['executed_at']??'Not yet run') ?><br><?= e($r['result']??'') ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="rule" value="<?= e($key) ?>"><input type="hidden" name="enabled" value="<?= $r['enabled']?0:1 ?>"><button class="small secondary" aria-label="<?= e(($r['enabled']?'Disable ':'Enable ').$name) ?>"><?= $r['enabled']?'Enabled · Disable':'Disabled · Enable' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div></section><section class="panel" id="history"><div class="panel-heading"><h2>Execution history</h2><a href="automation.php#history">All rules</a></div>
<?php if (!$jobs): ?><p class="muted">No executions for this view.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Event</th><th>Ticket</th><th>Executed</th><th>Result</th><th>Details</th></tr></thead><tbody>
<?php foreach ($jobs as $j): ?><tr><td><?= e(AUTOMATION_RULES[$j['rule_key']][0]??ucfirst($j['rule_key'])) ?><br><small><?= e($j['event_key']) ?></small></td><td><a href="ticket_detail.php?id=<?= (int)$j['ticket_id'] ?>">#<?= (int)$j['ticket_id'] ?></a></td><td><?= e($j['executed_at']??'Queued') ?></td><td><span class="badge neutral"><?= e($j['result']) ?></span></td><td><?= e($j['detail']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<nav>Page <?= $page ?> of <?= $pages ?> <?php foreach ([-1=>'Previous',1=>'Next'] as $step=>$label): if ($page+$step<1||$page+$step>$pages) continue; ?><a href="?<?= e(http_build_query(['page'=>$page+$step,'rule'=>$filter])) ?>#history"><?= $label ?></a> <?php endforeach; ?></nav></section>
<?php require __DIR__.'/../includes/footer.php';
