<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/functions.php';
require __DIR__.'/../includes/analytics.php';
$p=db();
$p->exec("SET time_zone='+00:00'");
$now=new DateTimeImmutable('2026-11-19 12:00:00 +00:00');
$o=analytics_options($p);
$checks=0;
function same($expected,$actual):void {
    global $checks;
    if ($expected!==$actual) { throw new RuntimeException('Expected '.json_encode($expected).', got '.json_encode($actual)); }
    $checks++;
}
foreach ([['range'=>'custom','start'=>'2026-02-30','end'=>'2026-03-02'],['range'=>'custom','start'=>'2026-11-20','end'=>'2026-11-19'],
          ['range'=>'custom','start'=>'2020-01-01','end'=>'2026-01-01'],['start'=>"2026\0"],['group'=>'year'],['category'=>'-1'],['technician'=>[]],['export'=>'other']] as $bad) {
    try {analytics_filters($bad,$o,$now); throw new RuntimeException('Invalid filter accepted');} catch (InvalidArgumentException) {$checks++;}
}
foreach (['7'=>'2026-11-13','30'=>'2026-10-21','90'=>'2026-08-22','month'=>'2026-11-01'] as $preset=>$date) {
    same($date,analytics_filters(['range'=>(string)$preset],$o,$now)['start']);
}
// These connection-local fixtures shadow the real tables. No shared rows are inserted or changed.
$p->exec('CREATE TEMPORARY TABLE fixture_ticket_shape LIKE tickets');
$p->exec('CREATE TEMPORARY TABLE tickets LIKE fixture_ticket_shape');
$p->exec('CREATE TEMPORARY TABLE fixture_history_shape LIKE ticket_history');
$p->exec('CREATE TEMPORARY TABLE ticket_history LIKE fixture_history_shape');
$p->exec('ALTER TABLE tickets MODIFY due_date DATE NULL');
$sam=array_search('Sam Technician',$o['technician'],true);
$taylor=array_search('Taylor Technician',$o['technician'],true);
if (!$sam || !$taylor) { throw new RuntimeException('Demo technician accounts required'); }
$pri=array_search('High',$o['priority'],true);
$cat=array_key_first($o['category']);
$ticket=$p->prepare("INSERT INTO tickets(ticket_id,title,description,status,created_at,due_date,resolved_at,assigned_to,reopened_count,requester_id,priority_id,category_id)
 VALUES (?,'Fixture','Local only',?,?,?,?,?,?,3,?,?)");
foreach ([
 [1,'Closed','2026-11-18 00:00:00','2026-11-30',null,$sam,1],
 [2,'In Progress','2026-11-18 15:00:00','2026-11-18',null,$taylor,0],
 [3,'Resolved','2026-11-01 08:00:00','2026-11-17','2026-11-18 00:00:00',$sam,0],
 [4,'Resolved','2026-11-19 00:00:00',null,null,null,0],
 [5,'Assigned','2026-11-18 00:00:00','2026-11-19',null,$taylor,0],
 [6,'Resolved','2026-11-18 12:00:00','2026-11-19','2026-11-18 13:00:00',$sam,0],
 [7,'Submitted','2026-11-20 00:00:00','2026-11-30',null,null,0],
] as $row) { $ticket->execute([...$row,$pri,$cat]); }
$e=$p->prepare('INSERT INTO ticket_history(ticket_id,changed_by,action_type,old_value,new_value,created_at) VALUES(?,?,?,?,?,?)');
foreach ([
 [1,1,'Ticket Assigned',null,'Taylor Technician','2026-11-18 00:00:00'],
 [1,$taylor,'Status Changed','In Progress','Resolved','2026-11-18 02:00:00'],
 [1,3,'Ticket Reopened','Resolved','In Progress','2026-11-18 08:00:00'],
 [1,1,'Ticket Assigned','Taylor Technician','Sam Technician','2026-11-18 09:00:00'],
 [1,$sam,'Status Changed','In Progress','Resolved','2026-11-19 00:00:00'],
 [1,3,'Status Changed','Resolved','Closed','2026-11-19 04:00:00'],
 [1,1,'Due Date Changed','2026-11-18','2026-11-30','2026-11-19 05:00:00'],
 [4,$taylor,'Status Changed','In Progress','Resolved','2026-10-01 00:00:00'],
] as $row) { $e->execute($row); }
$params=['range'=>'custom','start'=>'2026-11-18','end'=>'2026-11-19'];
$f=analytics_filters($params,$o,$now);
analytics_scope($p,$f,$now);
$k=analytics_overview($p);
foreach (['total'=>5,'open_count'=>2,'progressing'=>1,'resolved'=>2,'closed'=>1,'timed'=>2,'tracked'=>4,'compliant'=>1,'breached'=>1,'unknown_outcome'=>1] as $key=>$expected) { same($expected,(int)$k[$key]); }
same(1.5,(float)$k['avg_hours']); same(50.0,(float)$k['compliance']); same(60.0,(float)$k['resolution_rate']);
$risk=analytics_risks($p,$now);
same(1,$risk['At Risk']); same(1,$risk['Overdue']);
$series=analytics_trends($p,$f);
same([4,1],array_column($series,'created')); same([3,0],array_column($series,'resolved')); same([0,1],array_column($series,'closed'));
same([1,0],array_column($series,'met')); same([2,1],array_column($series,'known'));
foreach (['week'=>'2026-11-16','month'=>'2026-11-01'] as $g=>$date) {
    $s=analytics_trends($p,['group'=>$g]+$f);
    same(1,count($s)); same($date,$s[0]['date']); same(3,$s[0]['resolved']);
}
$team=analytics_team($p,$o['technician'],'');
same(1,(int)$team[$taylor]['resolved']); same(3,(int)$team[$taylor]['ever']); same(2,(int)$team[$taylor]['active']);
same(0,(int)$team[$sam]['resolved']); same(1,(int)$team[$sam]['closed']); same(0.0,(float)$team[$sam]['sla']);
// A missing reopen cycle makes the visible audit insufficient for first-resolution credit.
$p->exec("UPDATE tickets SET reopened_count=2, resolved_at='2026-11-19 00:00:00' WHERE ticket_id=1");
analytics_scope($p,$f,$now);
$partial=$p->query('SELECT first_res,first_actor,last_res,last_actor FROM report_scope WHERE ticket_id=1')->fetch();
same(null,$partial['first_res']); same(null,$partial['first_actor']);
same('2026-11-19 00:00:00',$partial['last_res']); same((int)$sam,(int)$partial['last_actor']);
analytics_scope($p,analytics_filters($params+['technician'=>(string)$taylor],$o,$now),$now);
same(2,(int)analytics_overview($p)['total']);
analytics_scope($p,analytics_filters(['status'=>'Submitted']+$params,$o,$now),$now);
same(0,(int)analytics_overview($p)['total']); same(null,analytics_overview($p)['compliance']);
$stream=fopen('php://temp','w+b');
analytics_csv_row($stream,['=1+1',"\tunsafe",'  -value','＋value','a,"b"','line'.PHP_EOL.'two',null]);
rewind($stream);
same(["'=1+1","'\tunsafe","'  -value","'＋value",'a,"b"','line'.PHP_EOL.'two',''],fgetcsv($stream,0,',','"',''));
echo "PASS: $checks deterministic analytics, historical attribution, filter and CSV checks; connection-local fixtures only.\n";
