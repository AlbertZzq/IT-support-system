<?php
function analytics_export(PDO $db,string $type,array $f,array $options,DateTimeImmutable $now): void
{
    $headers=match($type) {
        'tickets'=>['Ticket ID','Title','Current status','Priority','Category','Current owner','Created','First resolved','First closed','Hours to first resolution'],
        'sla'=>['Ticket ID','Priority','Status','Current due date','Active risk','Latest resolution','Due at resolution','Completed outcome'],
        'technicians'=>['Technician','Currently assigned','Ever assigned (known)','Active','In progress','First resolutions','Closed (final resolver)','Mean first resolution hours','Completed SLA percent'],
    };
    $meta=[$now->format('Y-m-d H:i:s P'),$f['start'],$f['end'],$f['status'] ?: 'All'];
    foreach (['priority','category','technician'] as $key) { $meta[]=$options[$key][$f[$key]] ?? 'All'; }
    if ($type==='technicians') {
        $rows=analytics_team($db,$options['technician'],$f['technician']);
    } else {
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
        $rows=$db->query('SELECT * FROM report_scope WHERE cohort=1 ORDER BY ticket_id');
    }
    session_write_close();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$type.'-'.$f['start'].'-to-'.$f['end'].'.csv"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    $out=fopen('php://output','wb');
    analytics_csv_row($out,array_merge($headers,['Generated (DB time)','Created from','Created through','Status filter','Priority filter','Category filter','Current owner filter']));
    foreach ($rows as $r) {
        $row=match($type) {
            'tickets'=>[$r['ticket_id'],$r['title'],$r['status'],$r['priority_name'],$r['category_name'],$r['owner_name'] ?? 'Unassigned',$r['created_at'],$r['first_res'],$r['first_close'],$r['duration_s']===null ? null : round($r['duration_s']/3600,6)],
            'sla'=>[$r['ticket_id'],$r['priority_name'],$r['status'],$r['due_date'],sla_risk($r,$now),$r['last_res'],$r['completed'] ? $r['outcome_due'] : null,$r['completed'] ? ($r['met']===null ? 'Unknown' : ($r['met'] ? 'Compliant' : 'Breached')) : 'Pending'],
            'technicians'=>array_values($r),
        };
        analytics_csv_row($out,array_merge($row,$meta));
    }
    fclose($out);
}
