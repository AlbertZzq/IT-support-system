<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator'); $p=db(); $pageTitle='Security Overview';
if ($_SERVER['REQUEST_METHOD']!=='GET') { header('Allow: GET'); http_response_code(405); exit('Security overview is read-only.'); }
$groups=[
 'Failed logins'=>['Login Failed'],
 'Permission failures'=>['Permission Denied','Account Change Rejected'],
 'Account status changes'=>['Account Deactivated','Account Reactivated','Role Changed'],
 'Administrative activity'=>['Account Created','Profile Updated','Role Changed','Account Deactivated','Account Reactivated','Settings Changed','Automation Rule Changed','Audit Export','Publication Changed','Article Updated','Article Created']
];
require __DIR__.'/../includes/header.php'; ?>
<div class="page-heading"><div><p class="eyebrow">Administration</p><h1>Security Overview</h1><p class="muted">Recorded in the last seven days. Counts start at Phase 8 installation.</p></div><a class="button secondary" href="audit.php">Audit Logs</a></div>
<?php foreach ($groups as $label=>$actions):
$where=' FROM audit_events WHERE occurred_at>=NOW()-INTERVAL 7 DAY AND action IN ('.implode(',',array_fill(0,count($actions),'?')).')';
if ($label==='Administrative activity') $where.=" AND NOT (action='Account Created' AND target=actor_id)";
$total=(int)auto_query($p,'SELECT COUNT(*)'.$where,$actions)->fetchColumn();
$recent=auto_query($p,'SELECT occurred_at,actor_name,action,entity,target'.$where.' ORDER BY log_id DESC LIMIT 5',$actions)->fetchAll();
?><section class="panel"><div class="panel-heading"><h2><?= e($label) ?></h2><span class="badge info"><?= $total ?> events</span></div><?php if (!$recent): ?><p class="muted">No matching events recorded in this period.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Timestamp</th><th>Actor</th><th>Event</th><th>Target</th></tr></thead><tbody><?php foreach ($recent as $r): ?><tr><td><?= e($r['occurred_at']) ?></td><td><?= e($r['actor_name']) ?></td><td><a href="audit.php?action=<?= rawurlencode($r['action']) ?>"><?= e($r['action']) ?></a></td><td><?= e($r['entity'].' '.$r['target']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section><?php endforeach; ?>
<?php require __DIR__.'/../includes/footer.php';
