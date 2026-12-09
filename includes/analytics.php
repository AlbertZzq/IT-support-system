<?php

function analytics_options(PDO $db): array
{
    return [
        'status' => array_combine(workflow_steps(), workflow_steps()),
        'priority' => array_column(select_options($db,'priorities','priority_id','priority_name'),'priority_name','priority_id'),
        'category' => array_column(select_options($db,'categories','category_id','category_name'),'category_name','category_id'),
        'technician' => array_column(technicians($db),'full_name','user_id'),
    ];
}

function analytics_filters(array $query, array $options, DateTimeImmutable $now): array
{
    foreach ($query as $key => $value) {
        if (!in_array($key,['range','start','end','group','status','priority','category','technician','export'],true) || !is_string($value)) {
            throw new InvalidArgumentException('Unsupported report parameter.');
        }
    }
    $range = $query['range'] ?? '30';
    $group = $query['group'] ?? 'day';
    if (!in_array($range,['7','30','90','month','custom'],true) || !in_array($group,['day','week','month'],true)) {
        throw new InvalidArgumentException('Choose a listed date range and grouping.');
    }
    $today = $now->setTime(0,0);
    $start = $range === 'month' ? $today->modify('first day of this month') : $today;
    $end = $today;
    if (in_array($range,['7','30','90'],true)) { $start=$today->modify('-'.((int)$range-1).' days'); }
    foreach (['start','end'] as $key) {
        if ($range !== 'custom' && ($query[$key] ?? '') === '') { continue; }
        $s=$query[$key] ?? '';
        $d=preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s) ? DateTimeImmutable::createFromFormat('!Y-m-d',$s,$now->getTimezone()) : false;
        if (!$d || $d->format('Y-m-d') !== $s || $s < '1000-01-01' || $s > '9998-12-31') {
            throw new InvalidArgumentException('Enter a valid start and end date.');
        }
        if ($range === 'custom') { if ($key === 'start') { $start=$d; } else { $end=$d; } }
    }
    if ($start > $end || $start->diff($end)->days >= 366) { throw new InvalidArgumentException('Choose an ordered range of at most 366 calendar days.'); }
    $f=['range'=>$range,'group'=>$group,'start'=>$start->format('Y-m-d'),'end'=>$end->format('Y-m-d')];
    foreach ($options as $key=>$choices) {
        $value=$query[$key] ?? '';
        if ($value !== '' && !array_key_exists($value,$choices)) { throw new InvalidArgumentException("Invalid $key filter."); }
        $f[$key]=$value;
    }
    if (isset($query['export']) && !in_array($query['export'],['tickets','sla','technicians'],true)) { throw new InvalidArgumentException('Unknown export format.'); }
    return $f;
}

// A connection-local, indexed result (one row per ticket) is reused by all aggregates.
// Include older tickets with in-range events, even if created outside the KPI cohort.
function analytics_scope(PDO $db,array $f,DateTimeImmutable $now): void
{
    $conditions=[];
    $args=[$f['start'],$f['end'],$now->format('Y-m-d H:i:s')];
    foreach (['status'=>'status','priority'=>'priority_id','category'=>'category_id','technician'=>'assigned_to'] as $key=>$column) {
        if ($f[$key] !== '') { $conditions[]="t.$column = ?"; $args[]=$f[$key]; }
    }
    $dimensions=$conditions ? ' AND '.implode(' AND ',$conditions) : '';
    $db->exec('DROP TEMPORARY TABLE IF EXISTS report_scope');
    $sql="CREATE TEMPORARY TABLE report_scope (PRIMARY KEY(ticket_id)) ENGINE=InnoDB AS
        WITH bounds AS (SELECT CAST(? AS DATE) lo, DATE_ADD(CAST(? AS DATE),INTERVAL 1 DAY) hi, CAST(? AS DATETIME) stamp),
        candidates AS (
          SELECT t.ticket_id,t.title,t.status,t.created_at,t.resolved_at,t.priority_id,t.category_id,
            t.assigned_to,t.asset_id,t.due_date,t.escalated,t.reopened_count,b.lo,b.hi,b.stamp
          FROM tickets t CROSS JOIN bounds b
          WHERE t.created_at < b.hi AND t.created_at <= b.stamp $dimensions
          AND (t.created_at >= b.lo OR (t.resolved_at >= b.lo AND t.resolved_at < b.hi) OR EXISTS
            (SELECT 1 FROM ticket_history h WHERE h.ticket_id=t.ticket_id AND h.action_type='Status Changed'
             AND h.new_value IN ('Resolved','Closed') AND h.created_at >= b.lo AND h.created_at < b.hi))
        ), milestones AS (
          SELECT h.ticket_id,h.changed_by,h.history_id,h.created_at,
            CASE WHEN h.action_type='Ticket Reopened' OR h.new_value NOT IN ('Resolved','Closed')
              THEN 'Reopen' ELSE h.new_value END kind
          FROM ticket_history h JOIN candidates t USING(ticket_id)
          WHERE (h.action_type='Ticket Reopened' OR (h.action_type='Status Changed'
              AND (h.new_value IN ('Resolved','Closed') OR h.old_value IN ('Resolved','Closed'))))
            AND h.created_at BETWEEN t.created_at AND t.stamp
        ), events AS (
          SELECT m.*,COUNT(*) OVER(PARTITION BY ticket_id,kind) n_events,
            ROW_NUMBER() OVER(PARTITION BY ticket_id,kind ORDER BY created_at,history_id) seq,
            ROW_NUMBER() OVER(PARTITION BY ticket_id,kind ORDER BY created_at DESC,history_id DESC) rev
          FROM milestones m
        ), times AS (
          SELECT t.*, r.changed_by first_actor,z.changed_by last_actor,z.history_id last_event,
            COALESCE(r.created_at,CASE WHEN t.reopened_count=0 AND b.history_id IS NULL AND t.status IN ('Resolved','Closed')
              AND t.resolved_at BETWEEN t.created_at AND t.stamp THEN t.resolved_at END) first_res,
            COALESCE(z.created_at,CASE WHEN t.status IN ('Resolved','Closed') AND t.resolved_at BETWEEN t.created_at AND t.stamp
              AND (a.history_id IS NULL OR t.resolved_at>=a.created_at) THEN t.resolved_at END) last_res,
            c.created_at first_close
          FROM candidates t LEFT JOIN events b ON b.ticket_id=t.ticket_id AND b.kind='Reopen' AND b.seq=1
          LEFT JOIN events a ON a.ticket_id=t.ticket_id AND a.kind='Reopen' AND a.rev=1
          LEFT JOIN events r ON r.ticket_id=t.ticket_id AND r.kind='Resolved' AND r.seq=1
            AND COALESCE(b.n_events,0)>=t.reopened_count
            AND (b.history_id IS NULL OR (r.created_at,r.history_id)<(b.created_at,b.history_id))
          LEFT JOIN events z ON z.ticket_id=t.ticket_id AND z.kind='Resolved' AND z.rev=1
            AND (COALESCE(a.n_events,0)>=t.reopened_count OR z.created_at=t.resolved_at)
            AND (a.history_id IS NULL OR (z.created_at,z.history_id)>(a.created_at,a.history_id))
          LEFT JOIN events c ON c.ticket_id=t.ticket_id AND c.kind='Closed' AND c.seq=1
        ), facts AS (
          SELECT t.*, CASE WHEN d.history_id IS NULL THEN t.due_date
            WHEN d.old_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN CAST(d.old_value AS DATE) END outcome_due
          FROM times t LEFT JOIN ticket_history d ON d.history_id=(
            SELECT h.history_id FROM ticket_history h WHERE h.ticket_id=t.ticket_id AND h.action_type='Due Date Changed'
            AND h.created_at <= t.stamp
            AND (h.created_at > t.last_res OR (h.created_at=t.last_res AND h.history_id>COALESCE(t.last_event,0)))
            ORDER BY h.created_at,h.history_id LIMIT 1)
        )
        SELECT t.ticket_id,t.title,t.status,CAST(t.created_at AS DATETIME) created_at,t.priority_id,t.category_id,t.assigned_to,t.asset_id,t.due_date,
          t.escalated,t.reopened_count,t.first_res,t.last_res,CAST(t.first_close AS DATETIME) first_close,t.first_actor,t.last_actor,t.outcome_due,
          p.priority_name,c.category_name,u.full_name owner_name,t.created_at>=t.lo cohort,
          t.status IN ('Resolved','Closed') completed,
          UNIX_TIMESTAMP(t.first_res)-UNIX_TIMESTAMP(t.created_at) duration_s,
          UNIX_TIMESTAMP(DATE_ADD(t.due_date,INTERVAL 1 DAY)) deadline_epoch,
          CASE WHEN t.status IN ('Resolved','Closed') AND t.last_res IS NOT NULL AND t.outcome_due IS NOT NULL
            THEN t.last_res < DATE_ADD(t.outcome_due,INTERVAL 1 DAY) END met
        FROM facts t JOIN priorities p USING(priority_id) JOIN categories c USING(category_id)
        LEFT JOIN users u ON u.user_id=t.assigned_to";
    $db->prepare($sql)->execute($args);
}

function analytics_overview(PDO $db): array
{
    return $db->query("SELECT COUNT(*) total,COUNT(CASE WHEN completed=0 THEN 1 END) open_count,
        COUNT(CASE WHEN status='In Progress' THEN 1 END) progressing,
        COUNT(CASE WHEN status='Resolved' THEN 1 END) resolved,COUNT(CASE WHEN status='Closed' THEN 1 END) closed,
        AVG(completed)*100 resolution_rate,AVG(duration_s)/3600 avg_hours, COUNT(duration_s) timed,
        AVG(met)*100 compliance, COUNT(CASE WHEN met=1 THEN 1 END) compliant,
        COUNT(CASE WHEN met=0 THEN 1 END) breached,COUNT(CASE WHEN completed=1 AND met IS NULL THEN 1 END) unknown_outcome,
        COUNT(CASE WHEN (completed=1 AND outcome_due IS NOT NULL) OR (completed=0 AND due_date IS NOT NULL) THEN 1 END) tracked,
        COALESCE(SUM(escalated),0) escalated, COALESCE(SUM(reopened_count),0) reopens
        FROM report_scope WHERE cohort=1")->fetch();
}

function analytics_risks(PDO $db,DateTimeImmutable $now): array
{
    $counts=sla_risk_counts([], $now);
    $groups=$db->query('SELECT status,due_date,deadline_epoch,COUNT(*) n FROM report_scope WHERE cohort=1 AND completed=0 GROUP BY status,due_date,deadline_epoch');
    foreach ($groups as $row) { $counts[sla_risk($row,$now)]+=(int)$row['n']; }
    return $counts;
}

function analytics_trends(PDO $db,array $f): array
{
    $bucket=match($f['group']){
        'week'=>'DATE_SUB(DATE(at_time),INTERVAL WEEKDAY(at_time) DAY)',
        'month'=>"DATE_FORMAT(at_time,'%Y-%m-01')", default=>'DATE(at_time)',
    };
    $result=[];
    $step=match($f['group']){'week'=>'+1 week','month'=>'+1 month',default=>'+1 day'};
    $date=new DateTimeImmutable($f['start'],new DateTimeZone('UTC'));
    if ($f['group']==='week') { $date=$date->modify('monday this week'); }
    if ($f['group']==='month') { $date=$date->modify('first day of this month'); }
    while (($label=$date->format('Y-m-d')) <= $f['end']) {
        $result[$label]=['date'=>$label,'created'=>0,'resolved'=>0,'closed'=>0,'met'=>0,'known'=>0];
        $date=$date->modify($step);
    }
    foreach (['created'=>'created_at','resolved'=>'first_res','closed'=>'first_close','outcomes'=>'last_res'] as $key=>$col) {
        $stmt=$db->prepare("SELECT $bucket period,COUNT(*) n, SUM(met) hits, COUNT(met) known FROM
            (SELECT $col at_time,met FROM report_scope WHERE $col>=? AND $col<DATE_ADD(?,INTERVAL 1 DAY)) s GROUP BY period");
        $stmt->execute([$f['start'],$f['end']]);
        foreach ($stmt as $row) {
            if ($key==='outcomes') { $result[$row['period']]['met']=(int)$row['hits']; $result[$row['period']]['known']=(int)$row['known']; }
            else { $result[$row['period']][$key]=(int)$row['n']; }
        }
    }
    return array_values($result);
}

function analytics_team(PDO $db,array $names,string $ownerFilter): array
{
    $team=[];
    foreach ($names as $id=>$name) {
        $team[$id]=['name'=>$name,'assigned'=>0,'ever'=>0,'active'=>0,'progress'=>0,'resolved'=>0,'closed'=>0,'hours'=>null,'sla'=>null];
    }
    $queries=[
        "SELECT assigned_to id, COUNT(*) assigned, SUM(1-completed) active, SUM(status='In Progress') progress
         FROM report_scope WHERE cohort=1 GROUP BY assigned_to",
        "SELECT first_actor id,COUNT(*) resolved, AVG(duration_s)/3600 hours FROM report_scope
         WHERE cohort=1 AND first_actor IS NOT NULL GROUP BY first_actor",
        "SELECT last_actor id,SUM(status='Closed') closed, AVG(met)*100 sla FROM report_scope
         WHERE cohort=1 AND completed=1 GROUP BY last_actor",
        "SELECT owners.id, COUNT(DISTINCT owners.ticket_id) ever FROM (
           SELECT assigned_to id,ticket_id FROM report_scope WHERE cohort=1 AND assigned_to IS NOT NULL UNION ALL
           SELECT names.id,s.ticket_id FROM report_scope s JOIN ticket_history h USING(ticket_id)
           JOIN (SELECT MIN(user_id) id,full_name FROM users JOIN roles USING(role_id)
             WHERE role_name='Technician' GROUP BY full_name HAVING COUNT(*)=1) names ON names.full_name=h.new_value
           WHERE s.cohort=1 AND h.action_type='Ticket Assigned' AND h.created_at >= s.created_at
         ) owners GROUP BY owners.id",
    ];
    foreach ($queries as $query) {
        foreach ($db->query($query) as $r) {
            $id=$r['id']; unset($r['id']);
            if (isset($team[$id])) { $team[$id]=array_replace($team[$id],$r); }
        }
    }
    return array_filter($team,fn($r,$id)=>$ownerFilter==='' || (string)$id===$ownerFilter || $r['ever'] || $r['resolved'] || $r['closed'],ARRAY_FILTER_USE_BOTH);
}

function analytics_csv_row($stream,array $row): void
{
    foreach ($row as &$v) {
        if (is_string($v) && preg_match('/^(?:[\t\r\n]|[\p{Z}\p{Cc}\x{FEFF}]*[=+@\-＝＋＠－])/u',$v)) { $v="'".$v; }
    }
    fputcsv($stream,$row,',','"','');
}
