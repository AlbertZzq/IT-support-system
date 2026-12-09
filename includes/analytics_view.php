<?php
function report_value($n,string $unit=''): string
{
    if ($n===null) { return 'N/A'; }
    if ($unit==='h' && $n>0 && $n<0.1) { return round($n*3600).' s'; }
    return $unit==='' ? number_format((int)$n) : number_format((float)$n,1).$unit;
}

function report_bars(string $title,array $rows,string $unit='tickets',?callable $link=null): void
{
    $max=max(1,...array_column($rows ?: [['total'=>0]],'total'));
    echo '<section class="panel an-bars"><h2>'.e($title).'</h2>';
    if (!$rows) { echo '<p class="muted">No matching records.</p>'; }
    foreach ($rows as $row) {
        $label=e($row['label']); $value=$row['total'];
        $caption=report_value($value,$unit==='hours'?'h':'');
        echo '<div class="an-bar" title="'.e($row['label'].': '.$caption.' '.$unit).'"><div>';
        echo $link ? '<a href="'.e($link($row)).'">'.$label.'</a>' : $label;
        echo '<strong>'.e($caption).'</strong></div><meter aria-label="'.$label.'" min="0" max="'.$max.'" value="'.(float)$value.'"></meter></div>';
    }
    echo '</section>';
}

function report_plot(string $kind,string $title,string $note,array $trend): void
{
    $sla=$kind==='sla';
    $has=$sla ? array_sum(array_column($trend,'known')) : array_sum(array_map(fn($r)=>$r['created']+$r['resolved']+$r['closed'],$trend));
    echo '<section class="panel an-plot" data-kind="'.e($kind).'"><h2>'.e($title).'</h2><p class="muted">'.e($note).'</p>';
    if (!$has) { echo '<p class="an-empty">No qualifying events in this period.</p></section>'; return; }
    echo '<div class="an-visual" hidden><div class="an-legend"></div><svg role="img" aria-label="'.e($title).'" viewBox="0 0 600 155"></svg><label>Inspect period <input aria-label="Inspect '.e($title).' period" type="range" min="0" max="'.(count($trend)-1).'" value="0"></label><output></output></div>';
    echo '<details><summary>View period data</summary><table><thead><tr><th>Period starting</th>'.($sla?'<th>Met</th><th>Evaluable</th><th>Rate</th>':'<th>Created</th><th>First resolved</th><th>First closed</th>').'</tr></thead><tbody>';
    foreach ($trend as $r) {
        echo '<tr><td>'.e($r['date']).'</td>';
        foreach (($sla ? [$r['met'],$r['known'],report_value($r['known']?100*$r['met']/$r['known']:null,'%')] : [$r['created'],$r['resolved'],$r['closed']]) as $v) { echo '<td>'.e((string)$v).'</td>'; }
        echo '</tr>';
    }
    echo '</tbody></table></details></section>';
}
