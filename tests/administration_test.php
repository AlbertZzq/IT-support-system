<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/functions.php';
$p=db();
function must8(bool $v,string $msg): void { if (!$v) throw new RuntimeException($msg); }
$t=$p->query('SELECT ticket_id,requester_id FROM tickets ORDER BY ticket_id LIMIT 1')->fetch();
$p->beginTransaction();
try {
    foreach ([
        ['Ticket Created',null,'Submitted','Ticket Created'],['Ticket Assigned','Unassigned','Demo Technician','Ticket Assigned'],
        ['Ticket Assigned','Demo Technician','Second Technician','Ticket Reassigned'],['Status Changed','Assigned','In Progress','Status Changed'],
        ['Priority Changed','Low','Medium','Priority Changed'],['Status Changed','In Progress','Resolved','Ticket Resolved'],
        ['Status Changed','Resolved','Closed','Ticket Closed'],['Ticket Reopened','Closed','Assigned','Ticket Reopened'],
        ['Comment Added',null,'private test marker','Comment Added']
    ] as [$act,$old,$new,$label]) {
        record_history($p,$t['ticket_id'],$t['requester_id'],$act,$old,$new);
        $h=auto_query($p,'SELECT MAX(history_id) FROM ticket_history WHERE ticket_id=?',[$t['ticket_id']])->fetchColumn();
        $logs=auto_query($p,'SELECT * FROM audit_events WHERE history_id=?',[$h])->fetchAll();
        must8(count($logs)===1 && $logs[0]['action']===$label && $logs[0]['actor_id']==$t['requester_id'],'Ticket audit mapping: '.$label);
        must8(!str_contains($logs[0]['summary'],'private test marker'),'Note content copied');
    }
} finally { $p->rollBack(); }
must8(!auto_query($p,'SELECT 1 FROM audit_events WHERE history_id=?',[$h])->fetchColumn(),'Audit survived rolled back history');
$p->exec('CREATE TEMPORARY TABLE fixture_users LIKE users');
$p->exec("INSERT INTO fixture_users SELECT u.* FROM users u JOIN roles USING(role_id) WHERE active=1 AND role_name='Administrator' LIMIT 1");
$p->exec('CREATE TEMPORARY TABLE users LIKE fixture_users');
$p->exec('INSERT INTO users SELECT * FROM fixture_users');
$p->exec('CREATE TEMPORARY TABLE fixture_audit LIKE audit_events');
$p->exec('CREATE TEMPORARY TABLE audit_events LIKE fixture_audit');
$a=$p->query('SELECT u.*,role_name FROM users u JOIN roles USING(role_id)')->fetch();
$form=['action'=>'edit','id'=>$a['user_id'],'email'=>$a['email'],'full_name'=>$a['full_name'],'role'=>'Administrator','active'=>'1'];
foreach ([['role'=>'Requester'],['active'=>'0']] as $delta) {
    try { admin_transaction($p,fn()=>save_account($p,$a,$delta+$form)); throw new RuntimeException('Final admin safeguard failed'); }
    catch (DomainException $e) { must8(str_contains($e->getMessage(),'last active administrator'),'Wrong guard'); }
}
must8(!(int)$p->query('SELECT COUNT(*) FROM audit_events')->fetchColumn(),'Rejected change logged as success');
echo "PASS: nine ticket event mappings, unique and redacted transactional history, rollback, final-admin demotion and deactivation guards.\n";
