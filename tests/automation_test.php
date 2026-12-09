<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/functions.php';
$p=db(); $checks=0;
function check7(bool $ok,string $message): void { global $checks; $checks++; if (!$ok) throw new RuntimeException($message); }
foreach (['tickets','ticket_history','notifications','automation_jobs','automation_rules'] as $name) {
    $p->exec("CREATE TEMPORARY TABLE fixture_shape LIKE $name");
    $p->exec("CREATE TEMPORARY TABLE $name LIKE fixture_shape");
    $p->exec("DROP TEMPORARY TABLE fixture_shape");
}
foreach (AUTOMATION_RULES as $key=>$unused) auto_query($p,'INSERT INTO automation_rules VALUES(?,1)',[$key]);
$requester=(int)$p->query("SELECT MIN(user_id) FROM users JOIN roles USING(role_id) WHERE role_name='Requester'")->fetchColumn();
$tech=technicians($p);
check7(count($tech)>=2,'Requires at least two demo technicians');
$category=(int)$p->query('SELECT MIN(category_id) FROM categories')->fetchColumn();
$priority=(int)$p->query('SELECT MIN(priority_id) FROM priorities')->fetchColumn();
function ticket7(): int {
    global $p,$requester,$category,$priority;
    auto_query($p,"INSERT INTO tickets(title,description,requester_id,category_id,priority_id,due_date) VALUES('Automation test','fixture',?,?,?,CURDATE()+INTERVAL 4 DAY)",[$requester,$category,$priority]);
    return (int)$p->lastInsertId();
}
function scalar7(string $sql,array $args=[]): int { global $p; return (int)auto_query($p,$sql,$args)->fetchColumn(); }
function notice7(int $ticket,string $type,int $uid): int { return scalar7('SELECT COUNT(*) FROM notifications WHERE ticket_id=? AND title=? AND user_id=?',[$ticket,$type,$uid]); }
foreach ([1,2] as $iteration) {
    $id=ticket7(); $expected=rank_technicians($tech,triage_tickets($p),triage_clock($p))[0]['user_id'];
    record_history($p,$id,$requester,'Ticket Created',null,'Submitted');
    automation_drain($p);
    check7(scalar7('SELECT assigned_to FROM tickets WHERE ticket_id=?',[$id])===$expected,'Lowest workload selected');
    check7(notice7($id,'Ticket Assigned',$expected)===1,'Single assignment alert');
    check7(scalar7("SELECT COUNT(*) FROM ticket_history WHERE ticket_id=? AND automated=1",[$id])===2,'Automatic assignment and status audited');
}
$manual=ticket7();
record_history($p,$manual,$requester,'Ticket Created',null,'Submitted');
auto_query($p,"UPDATE tickets SET assigned_to=?,status='Assigned' WHERE ticket_id=?",[$expected,$manual]);
automation_drain($p);
check7(scalar7("SELECT COUNT(*) FROM automation_jobs WHERE ticket_id=? AND rule_key='auto_assign' AND result='Skipped'",[$manual])===1,'Manual assignment protected');
$p->exec("UPDATE automation_rules SET enabled=0 WHERE rule_key='auto_assign'");
$new=ticket7(); record_history($p,$new,$requester,'Ticket Created',null,'Submitted'); automation_drain($p);
check7(!get_ticket($p,$new)['assigned_to'],'Disabled assignment respected');
auto_query($p,"UPDATE tickets SET due_date=CURDATE() WHERE ticket_id=?",[$id]);
automation_scan($p); automation_drain($p); automation_scan($p); automation_drain($p);
check7(notice7($id,'SLA Warning',$expected)===1,'Warn just once in the Phase 3 risk window');
auto_query($p,"UPDATE tickets SET due_date=CURDATE()-INTERVAL 1 DAY WHERE ticket_id=?",[$id]);
automation_scan($p); automation_drain($p); automation_scan($p); automation_drain($p);
check7(notice7($id,'SLA Breach',$expected)===1,'Breach just once');
auto_query($p,"UPDATE tickets SET status='Closed',reopened_count=1 WHERE ticket_id=?",[$id]);
automation_scan($p); automation_drain($p); check7(notice7($id,'SLA Breach',$expected)===1,'No alert while closed');
auto_query($p,"UPDATE tickets SET status='Assigned' WHERE ticket_id=?",[$id]);
automation_scan($p); automation_drain($p); check7(notice7($id,'SLA Breach',$expected)===2,'New reopen cycle');
record_history($p,$id,$requester,'Due Date Changed','2020-01-01','2020-01-02');
automation_scan($p); automation_drain($p); check7(notice7($id,'SLA Breach',$expected)===3,'Deadline revision gets its own cycle');
record_history($p,$id,$expected,'Internal Note Added',null,'private');
automation_drain($p); check7(notice7($id,'New Ticket Comment',$requester)===0,'Internal note private');
$p->exec("ALTER TABLE notifications ADD CONSTRAINT simulate_delivery CHECK(title<>'New Ticket Comment')");
record_history($p,$id,$expected,'Comment Added',null,'test');
automation_drain($p);
check7(notice7($id,'Automation Failure',(int)automation_admins($p)[0])===1,'Failure reported to administrator');
check7(scalar7("SELECT COUNT(*) FROM automation_jobs WHERE result='Failed' AND next_try IS NOT NULL")===1,'Failed delivery scheduled for retry');
$p->exec('ALTER TABLE notifications DROP CONSTRAINT simulate_delivery');
$p->exec("UPDATE automation_jobs SET next_try=NOW() WHERE result='Failed' AND next_try IS NOT NULL");
automation_drain($p); automation_drain($p);
check7(notice7($id,'New Ticket Comment',$requester)===1,'Successful retry delivered once');
check7(scalar7("SELECT COUNT(*) FROM automation_jobs WHERE result='Failed' AND next_try IS NULL")===1,'Failed attempt still visible after recovery');
$p->exec("UPDATE automation_rules SET enabled=0 WHERE rule_key='comment'");
record_history($p,$id,$expected,'Comment Added',null,'another comment');
automation_drain($p); check7(notice7($id,'New Ticket Comment',$requester)===1,'Disabled comment rule respected');
$next=$tech[0]['user_id']==$expected?$tech[1]:$tech[0];
auto_query($p,'UPDATE tickets SET assigned_to=? WHERE ticket_id=?',[$next['user_id'],$id]);
record_history($p,$id,$requester,'Ticket Assigned','Previous technician',$next['full_name']); automation_drain($p);
check7(notice7($id,'Ticket Reassigned',(int)$next['user_id'])===1,'Reassignment sent to real new owner');
check7(notice7($id,'Ticket Reassigned',$expected)===0,'No new-owner notice for former owner');
$p->exec("CREATE TEMPORARY TABLE user_copy AS SELECT * FROM users");
$p->exec("CREATE TEMPORARY TABLE users AS SELECT * FROM user_copy WHERE role_id NOT IN (SELECT role_id FROM roles WHERE role_name='Technician')");
$p->exec("UPDATE automation_rules SET enabled=1 WHERE rule_key='auto_assign'");
$empty=ticket7(); record_history($p,$empty,$requester,'Ticket Created',null,'Submitted'); automation_drain($p);
check7(!get_ticket($p,$empty)['assigned_to'] && notice7($empty,'Assignment review',(int)automation_admins($p)[0])===1,'No eligible technician: notify administrator, leave unassigned');
echo "PASS: $checks Phase 7 MariaDB assertions (connection-local fixtures).\n";
