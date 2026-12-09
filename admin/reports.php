<?php
require_once __DIR__.'/../includes/functions.php';
require_role('Administrator');
require_once __DIR__.'/../includes/analytics.php';
require_once __DIR__.'/../includes/analytics_view.php';
$pageTitle='Analytics & Reports';
$pageClass='analytics-page';
try {
    $pdo=db();
    $triageNow=triage_clock($pdo);
    $options=analytics_options($pdo);
    $f=analytics_filters($_GET,$options,$triageNow);
    $pdo->beginTransaction();
    analytics_scope($pdo,$f,$triageNow);
    if (isset($_GET['export'])) {
        require_once __DIR__.'/../includes/analytics_export.php';
        analytics_export($pdo,$_GET['export'],$f,$options,$triageNow);
        $pdo->commit(); exit;
    }
    $k=analytics_overview($pdo);
    $riskCounts=analytics_risks($pdo,$triageNow);
    $trend=analytics_trends($pdo,$f);
    $team=analytics_team($pdo,$options['technician'],$f['technician']);
    $grouped=fn($sql)=>$pdo->query($sql)->fetchAll();
    $statuses=$grouped('SELECT status label,COUNT(*) total FROM report_scope WHERE cohort=1 GROUP BY status ORDER BY total DESC,status');
    $priorities=$grouped('SELECT priority_id id,priority_name label,COUNT(*) total FROM report_scope WHERE cohort=1 GROUP BY priority_id,priority_name ORDER BY priority_id');
    $categories=$grouped('SELECT category_id id,category_name label,COUNT(*) total FROM report_scope WHERE cohort=1 GROUP BY category_id,category_name ORDER BY total DESC,label');
    $byPriority=$grouped('SELECT priority_name label,AVG(duration_s)/3600 total FROM report_scope WHERE cohort=1 GROUP BY priority_id,priority_name ORDER BY priority_id');
    $breaches=$grouped('SELECT priority_name label,SUM(CASE WHEN met=0 THEN 1 ELSE 0 END) total FROM report_scope WHERE cohort=1 GROUP BY priority_id,priority_name ORDER BY priority_id');
    $assetTypes=$grouped("SELECT COALESCE(a.asset_type,'No asset') label,COUNT(*) total FROM report_scope s LEFT JOIN assets a USING(asset_id) WHERE cohort=1 GROUP BY label ORDER BY total DESC");
    $assetIssues=$grouped("SELECT CONCAT(a.asset_tag,' / ',a.asset_name) label,COUNT(*) total FROM report_scope s JOIN assets a USING(asset_id) WHERE cohort=1 GROUP BY a.asset_id ORDER BY total DESC,label LIMIT 5");
    $inventory=$grouped('SELECT asset_status label,COUNT(*) total FROM assets GROUP BY asset_status');
    $weekly=$pdo->query('SELECT COUNT(*) FROM report_scope WHERE cohort=1 AND last_res BETWEEN NOW()-INTERVAL 7 DAY AND NOW()')->fetchColumn();
    $pdo->commit();
} catch (InvalidArgumentException | PDOException $err) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $invalid=$err instanceof InvalidArgumentException;
    http_response_code($invalid?400:503);
    if (!$invalid) { error_log($err->getMessage()); }
    require __DIR__.'/../includes/header.php';
    echo '<section class="panel"><h1>Report unavailable</h1><p>'.e($invalid?$err->getMessage():'The database could not prepare this report. Please retry.').'</p><a href="reports.php">Reset filters and retry</a></section>';
    require __DIR__.'/../includes/footer.php'; exit;
}
$queue=function(array $override) use ($options,$f): string {
    return 'dashboard.php?'.http_build_query($override+['status'=>$f['status'],'priority'=>$options['priority'][$f['priority']]??'','category'=>$f['category'],'technician'=>$f['technician'],'created_from'=>$f['start'],'created_to'=>$f['end']]).'#ticket-queue';
};
$labels=['status'=>'Current status','priority'=>'Priority','category'=>'Category','technician'=>'Current owner'];
require __DIR__.'/../includes/header.php';
?>
<div class="dashboard-page-header"><div><p class="eyebrow">Management workspace</p><h1>Analytics &amp; Reports</h1><p class="muted">Ticket demand, service deadlines and team workload.</p></div><a class="button secondary" href="dashboard.php">Operational dashboard</a></div>
<form class="panel an-filters" method="get" id="analytics-filters">
<label>Date range<select name="range"><?php foreach (['7'=>'Last 7 days','30'=>'Last 30 days','90'=>'Last 90 days','month'=>'This month','custom'=>'Custom range'] as $value=>$label): ?><option value="<?= e((string)$value) ?>" <?= (string)$value===$f['range']?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Start (custom)<input type="date" name="start" value="<?= e($f['start']) ?>"></label><label>End (custom)<input type="date" name="end" value="<?= e($f['end']) ?>"></label>
<label>Trend interval<select name="group"><?php foreach (['day'=>'Daily','week'=>'Weekly','month'=>'Monthly'] as $value=>$label): ?><option value="<?= $value ?>" <?= $value===$f['group']?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
<?php foreach ($options as $key=>$choices): ?><label><?= e($labels[$key]) ?><select name="<?= $key ?>"><option value="">All</option><?php foreach ($choices as $id=>$label): ?><option value="<?= e((string)$id) ?>" <?= (string)$id===$f[$key]?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
<div class="an-tools"><button type="submit">Apply filters</button><a href="reports.php">Reset filters</a><span role="status" class="muted"></span></div></form>
<section class="panel executive-summary"><h2>Reporting window</h2><p><strong><?= e($f['start'].' through '.$f['end']) ?></strong> &middot; database time, as of <?= e($triageNow->format('Y-m-d H:i P')) ?>. Cards, distributions and exports describe tickets created in this window using their current attributes. Trends count events in the window, including work created earlier.</p>
<nav class="an-links" aria-label="Report sections"><a href="#ticket-analytics">Ticket analytics</a><a href="#sla-performance">SLA performance</a><a href="#technicians">Technicians</a><a href="#csv">Export CSV</a></nav></section>
<div class="cards an-kpis">
<?php foreach ([
    ['total','Total tickets','tickets',''],['open_count','Open tickets','tickets',''],['progressing','In progress','clock',''],['resolved','Resolved tickets','check',''],
    ['closed','Closed tickets','check',''],['resolution_rate','Resolution rate','reports','%'],['avg_hours','Avg. first resolution','clock','h'],['compliance','SLA compliance','reports','%'],
] as [$key,$label,$icon,$unit]): ?><div class="card" data-metric="<?= $key ?>"><?= ui_icon($icon) ?><strong><?= e($label) ?></strong><span><?= e(report_value($k[$key],$unit)) ?></span></div><?php endforeach; ?></div>
<?php if (!(int)$k['total']): ?><p class="panel an-empty">No tickets were created with these filters. Event trends may still show earlier tickets reaching resolution or closure.</p><?php endif; ?>
<section id="ticket-analytics"><h2>Ticket analytics</h2><div class="an-grid">
<?php report_plot('volume','Ticket volume','One creation, first resolution and first recorded closure per ticket. Weeks start Monday.',$trend);
report_bars('Current status',$statuses,'tickets',fn($r)=>$queue(['status'=>$r['label']]));
report_bars('Priority distribution',$priorities,'tickets',fn($r)=>$queue(['priority'=>$r['label']]));
report_bars('Category distribution',$categories,'tickets',fn($r)=>$queue(['category'=>$r['id']])); ?></div></section>
<section id="sla-performance"><h2>SLA performance</h2>
<div class="panel reports-insights an-stats"><?php foreach (['SLA tracked'=>$k['tracked'],'Completed: met'=>$k['compliant'],'Completed: breached'=>$k['breached'],'Completed: unknown'=>$k['unknown_outcome'],'Active: overdue'=>$riskCounts['Overdue'],'Active: at risk or urgent'=>$riskCounts['At Risk']+$riskCounts['Urgent']] as $label=>$value): ?><div><strong><?= (int)$value ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?></div>
<p class="muted">Compliance = completed on time / completed with a known outcome. A due date expires at next midnight. Active warnings are not historical breaches.</p>
<?php $showRiskQueue=false; require __DIR__.'/../includes/sla_risk_overview.php'; ?>
<div class="an-grid"><?php report_plot('sla','SLA compliance trend','Currently completed tickets by latest resolution date and deadline then in effect. Gaps mean no evaluable outcomes.',$trend);
report_bars('Confirmed breaches by priority',$breaches); report_bars('Mean first resolution by priority',$byPriority,'hours'); ?>
<section class="panel"><h2>Operational context</h2><dl class="ticket-properties"><div><dt>Escalated</dt><dd><?= (int)$k['escalated'] ?></dd></div><div><dt>Reopens</dt><dd><?= (int)$k['reopens'] ?></dd></div><div><dt>Resolved in last 7 days</dt><dd><?= (int)$weekly ?> of this cohort</dd></div></dl></section></div></section>
<section id="technicians"><h2>Technician performance</h2>
<?php report_bars('Active workload',array_map(fn($r)=>['label'=>$r['name'],'total'=>$r['active']],array_values($team))); ?>
<div class="panel"><label class="an-search">Find a technician<input type="search" id="find-tech" placeholder="Filter table by name"></label>
<p class="muted">Assignment columns describe ownership. First resolutions and their hours credit the recorded actor. Closed and compliance credit the final resolver, not the person confirming closure.</p>
<table class="an-team"><thead><tr><?php $teamLabels=['name'=>'Technician','assigned'=>'Assigned now','ever'=>'Ever assigned','active'=>'Active','progress'=>'In progress','resolved'=>'First resolved','closed'=>'Closed','hours'=>'Avg. time','sla'=>'SLA met']; foreach ($teamLabels as $key=>$label): ?><th scope="col"><button type="button" data-sort="<?= $key ?>"><?= e($label) ?></button></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($team as $r): ?><tr><?php foreach ($teamLabels as $key=>$label): ?><td data-label="<?= e($label) ?>" data-value="<?= e((string)$r[$key]) ?>"><?= e($key==='name'?$r[$key]:report_value($r[$key],$key==='hours'?'h':($key==='sla'?'%':''))) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<p id="no-tech" class="muted" <?= $team?'hidden':'' ?>>No matching technicians.</p></div></section>
<details class="report-details"><summary>Asset-related support</summary><div class="an-grid"><?php report_bars('Tickets by asset type',$assetTypes); report_bars('Most reported assets',$assetIssues); report_bars('Inventory by status (all assets; not ticket-filtered)',$inventory,'assets'); ?></div></details>
<section class="panel" id="csv"><h2>Export filtered reports</h2><p class="muted">CSV uses the same creation cohort as the cards. Internal notes, comments and requester contact information are not included.</p><div class="an-links"><?php foreach (['tickets'=>'Ticket summary','sla'=>'SLA performance','technicians'=>'Technician workload'] as $key=>$label): ?><a class="button secondary small" href="?<?= e(http_build_query($f+['export'=>$key])) ?>"><?= e($label) ?> CSV</a><?php endforeach; ?></div></section>
<details class="report-details"><summary>Metric definitions and data coverage</summary><p>Open includes Submitted, Assigned and In Progress. Resolution rate is (Resolved + Closed) / Total. Average time uses <?= (int)$k['timed'] ?> tickets with a known first resolution, including later reopens. Unknown durations are excluded, not counted as zero.</p><p>Current-owner filters select tickets, not historical workers. Ever assigned counts distinct tickets owned now or named in an unambiguous assignment event. Missing actors are never inferred from current ownership. Historical risk snapshots are not available.</p></details>
<script type="application/json" id="analytics-series"><?= json_encode($trend,JSON_HEX_TAG|JSON_THROW_ON_ERROR) ?></script>
<script defer src="<?= BASE_URL ?>/assets/analytics.js?v=1"></script>
<?php require __DIR__.'/../includes/footer.php'; ?>
