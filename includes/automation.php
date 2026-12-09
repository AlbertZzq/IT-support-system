<?php
const AUTOMATION_RULES = [
    'auto_assign' => ['Auto Assign New Tickets', 'Ticket created', 'Assign the lowest-workload eligible technician.'],
    'assignment' => ['Notify on Ticket Assignment', 'Owner changed', 'Notify the new owner and requester.'],
    'status' => ['Notify on Ticket Status Change', 'Status changed or reopened', 'Notify the requester and relevant technician.'],
    'comment' => ['Notify on New Comments', 'Public comment posted', 'Notify the other side of the conversation.'],
    'sla_warning' => ['SLA Warning Notifications', 'Active ticket due within 24 hours', 'Alert the owner and administrators once per deadline cycle.'],
    'sla_breach' => ['SLA Breach Notifications', 'Active ticket deadline reached', 'Alert the owner and administrators; leave ticket unchanged.'],
];

function auto_query(PDO $p, string $sql, array $params = []): PDOStatement
{
    $s = $p->prepare($sql); $s->execute($params); return $s;
}

// The audit event and its delivery intent commit together. Capture ownership here, not at retry time.
function automation_capture(PDO $p, int $ticket, int $history, string $action): void
{
    $rules = match($action) {
        'Ticket Created' => ['created','auto_assign'], 'Ticket Assigned' => ['assignment'],
        'Status Changed','Ticket Reopened' => ['status'], 'Comment Added' => ['comment'],
        'Ticket Escalated' => ['escalated'], default => [],
    };
    foreach ($rules as $rule) {
        auto_query($p, "INSERT INTO automation_jobs(rule_key,ticket_id,event_key,history_id,owner_id)
            SELECT ?,ticket_id,?,?,assigned_to FROM tickets WHERE ticket_id=?
            AND NOT EXISTS(SELECT 1 FROM automation_rules WHERE rule_key=? AND enabled=0)",
            [$rule,"history:$history",$history,$ticket,$rule]);
    }
}

function automation_notice(PDO $p, array $job, array $users, string $title, string $message, string $suffix=''): int
{
    $n=0;
    foreach (array_unique(array_filter($users)) as $uid) {
        $n += auto_query($p, 'INSERT INTO notifications(user_id,ticket_id,event_key,title,message)
            VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE notification_id=notification_id',
            [$uid,$job['ticket_id'],$job['event_key'].$suffix,$title,$message])->rowCount();
    }
    return $n;
}

function automation_admins(PDO $p): array
{
    return $p->query("SELECT user_id FROM users JOIN roles USING(role_id) WHERE role_name='Administrator' AND active=1")->fetchAll(PDO::FETCH_COLUMN);
}

function automation_cycle(PDO $p, array $t): string
{
    $change=auto_query($p,"SELECT MAX(history_id) FROM ticket_history WHERE ticket_id=? AND action_type='Due Date Changed'",[$t['ticket_id']])->fetchColumn();
    return implode(':',[$t['ticket_id'],$t['due_date'],$t['reopened_count'],(int)$change]);
}

function automation_execute(PDO $p, array $job): array
{
    $rule=$job['rule_key']; $id=(int)$job['ticket_id'];
    auto_query($p,'SELECT ticket_id FROM tickets WHERE ticket_id=? FOR UPDATE',[$id]);
    if (isset(AUTOMATION_RULES[$rule]) && !(int)auto_query($p,'SELECT enabled FROM automation_rules WHERE rule_key=? FOR UPDATE',[$rule])->fetchColumn()) {
        return ['Skipped','Rule disabled'];
    }
    $t=get_ticket($p,$id);
    $owner=$job['owner_id']; $requester=$t['requester_id'];
    $h=$job['history_id'] ? auto_query($p,'SELECT * FROM ticket_history WHERE history_id=?',[$job['history_id']])->fetch() : [];
    if ($rule==='auto_assign') {
        if ($t['status']!=='Submitted' || $t['assigned_to'] || auto_query($p,"SELECT 1 FROM ticket_history WHERE ticket_id=? AND action_type='Ticket Assigned' LIMIT 1",[$id])->fetchColumn()) {
            return ['Skipped','Ticket already handled manually'];
        }
        $ranked=rank_technicians(technicians($p),triage_tickets($p),triage_clock($p));
        $tech=null;
        foreach ($ranked as $candidate) {
            $name=assignment_name($p,$candidate['user_id']);
            if ($name!==null) { $tech=$candidate; $tech['full_name']=$name; break; }
        }
        if (!$tech) {
            automation_notice($p,$job,automation_admins($p),'Assignment review','No eligible technician. Manual review needed.',':review');
            return ['Skipped','No eligible technician; flagged for review'];
        }
        auto_query($p,"UPDATE tickets SET assigned_to=?,status='Assigned' WHERE ticket_id=? AND assigned_to IS NULL AND status='Submitted'",[$tech['user_id'],$id]);
        record_history($p,$id,$requester,'Ticket Assigned','Unassigned',$tech['full_name'],true);
        record_history($p,$id,$requester,'Status Changed','Submitted','Assigned',true);
        return ['Success','Assigned to '.$tech['full_name'].' (workload '.$tech['workload_score'].')'];
    }
    if (str_starts_with($rule,'sla_')) {
        $risk=sla_risk($t,triage_clock($p));
        $valid=$rule==='sla_breach' ? $risk==='Overdue' : in_array($risk,['Urgent','At Risk'],true);
        if (!$valid || $job['event_key']!==$rule.':'.automation_cycle($p,$t)) { return ['Skipped','Ticket or deadline cycle changed']; }
        $n=automation_notice($p,$job,array_merge(automation_admins($p),[$t['assigned_to']]),$rule==='sla_breach'?'SLA Breach':'SLA Warning',($rule==='sla_breach'?'Ticket overdue. ':'Ticket due soon. ').'Deadline: '.$t['due_date'].'. Current SLA risk: '.$risk.'.');
    } elseif ($rule==='created' || $rule==='escalated') {
        $n=automation_notice($p,$job,automation_admins($p),$rule==='created'?'Ticket Created':'Ticket Escalated',
            $rule==='escalated'?'Ticket escalated. Administrator review needed.':($t['priority_name']==='Critical'?'Critical ticket created':'New support request submitted.'));
    } elseif ($rule==='assignment') {
        $title=$h['old_value']==='Unassigned'?'Ticket Assigned':'Ticket Reassigned';
        $n=automation_notice($p,$job,[$requester],$title,'Ticket assigned to '.$h['new_value']);
        $n+=automation_notice($p,$job,[$owner],$title,'A ticket was assigned to you');
    } elseif ($rule==='status') {
        $users=[$requester];
        if ($owner!=$h['changed_by'] && !($h['new_value']==='Assigned' && $h['old_value']==='Submitted')) { $users[]=$owner; }
        $prefix=$h['action_type']==='Ticket Reopened'?'Ticket reopened: ':($h['new_value']==='Resolved'?'Ticket resolved. ':'Status: ');
        $n=automation_notice($p,$job,$users,'Ticket Status Changed',$prefix.$h['old_value'].' to '.$h['new_value']);
    } else {
        $fromRequester=$requester==$h['changed_by'];
        $n=automation_notice($p,$job,[$fromRequester?$owner:$requester],'New Ticket Comment',$fromRequester?'Requester added a public comment':'Support staff added a public comment');
    }
    return $n ? ['Success',"$n notification(s) delivered"] : ['Skipped','No new recipient'];
}

// One transaction per job. Ticket changes and notification delivery are never partially applied.
function automation_drain(PDO $p, ?int $ticket=null, int $limit=250): int
{
    $processed=0;
    while ($processed<$limit) {
        $job=null;
        try {
            $p->beginTransaction();
            $job=auto_query($p,'SELECT * FROM automation_jobs WHERE next_try<=NOW()'.($ticket===null?'':' AND ticket_id=?').' ORDER BY job_id LIMIT 1 FOR UPDATE',$ticket===null?[]:[$ticket])->fetch();
            if (!$job) { $p->commit(); break; }
            [$result,$detail]=automation_execute($p,$job);
            auto_query($p,'UPDATE automation_jobs SET result=?,detail=?,attempts=attempts+1,executed_at=NOW(),next_try=NULL WHERE job_id=?',[$result,$detail,$job['job_id']]);
            $p->commit();
        } catch (Throwable $e) {
            if ($p->inTransaction()) { $p->rollBack(); }
            if (!$job) { throw $e; }
            error_log('Automation job '.$job['job_id'].' failed: '.$e->getMessage());
            $p->beginTransaction();
            try {
                $record=auto_query($p,"UPDATE automation_jobs SET result='Failed',detail='Delivery failed; see server log.',executed_at=NOW(),
                    next_try=IF(attempts<4,NOW()+INTERVAL 1 MINUTE,NULL),attempts=attempts+1 WHERE job_id=? AND next_try<=NOW()",[$job['job_id']]);
                if ($record->rowCount()) {
                    // Keep failed attempts visible after a later retry changes the job to Success.
                    auto_query($p,"INSERT INTO automation_jobs(rule_key,ticket_id,event_key,history_id,owner_id,result,detail,attempts,next_try,executed_at)
                        SELECT rule_key,ticket_id,CONCAT(event_key,':attempt:',attempts),history_id,owner_id,'Failed',detail,attempts,NULL,executed_at
                        FROM automation_jobs WHERE job_id=? AND next_try IS NOT NULL",[$job['job_id']]);
                    automation_notice($p,$job,automation_admins($p),'Automation Failure','A workflow rule failed. Review Automation history.',':fail:'.$job['rule_key']);
                }
                $p->commit();
            } catch (Throwable $inner) { if ($p->inTransaction()) { $p->rollBack(); } throw $inner; }
        }
        $processed++;
    }
    return $processed;
}

function automation_after_commit(PDO $p, int $ticket): void
{
    try { automation_scan($p,$ticket); automation_drain($p,$ticket,12); }
    catch (Throwable $e) { error_log('Automation deferred: '.$e->getMessage()); }
}

function automation_scan(PDO $p, ?int $ticket=null): void
{
    $now=triage_clock($p);
    foreach (auto_query($p,"SELECT ticket_id,due_date,reopened_count,status,UNIX_TIMESTAMP(due_date+INTERVAL 1 DAY) deadline_epoch
        FROM tickets WHERE status IN ('Submitted','Assigned','In Progress') AND due_date<=CURDATE()".($ticket===null?'':' AND ticket_id=?'),$ticket===null?[]:[$ticket])->fetchAll() as $t) {
        $rule=match(sla_risk($t,$now)) { 'Overdue'=>'sla_breach','At Risk','Urgent'=>'sla_warning',default=>null };
        if (!$rule) { continue; }
        auto_query($p,"INSERT INTO automation_jobs(rule_key,ticket_id,event_key)
            SELECT rule_key,?,? FROM automation_rules WHERE enabled=1 AND rule_key=?
            ON DUPLICATE KEY UPDATE job_id=job_id",[$t['ticket_id'],$rule.':'.automation_cycle($p,$t),$rule]);
    }
}
