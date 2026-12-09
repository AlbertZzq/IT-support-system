<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/functions.php';
$p=db();
foreach (explode(';',file_get_contents(__DIR__.'/../database/upgrade_automation.sql')) as $sql) {
    if (trim($sql)!=='') { $p->exec($sql); }
}
// Import the previous inbox once. Re-running this installer must never revive disabled events.
$p->beginTransaction();
try {
    if ($p->exec("INSERT IGNORE INTO automation_rules VALUES ('legacy_import',1)")) {
        foreach ($p->query('SELECT u.*,r.role_name FROM users u JOIN roles r USING(role_id)')->fetchAll() as $user) {
            foreach (user_notifications($p,$user) as $old) {
                $key=$old['event_key'];
                $title='Ticket Update';
                if (str_starts_with($key,'overdue:')) {
                    $key='sla_breach:'.automation_cycle($p,get_ticket($p,$old['ticket_id']));
                    $title='SLA Breach';
                }
                auto_query($p,'INSERT IGNORE INTO notifications(user_id,ticket_id,event_key,title,message,created_at,is_read) VALUES(?,?,?,?,?,?,?)',
                    [$user['user_id'],$old['ticket_id'],$key,$title,$old['message'],$old['created_at'],(int)$old['is_read']]);
            }
        }
    }
    $p->commit();
} catch (Throwable $e) { $p->rollBack(); throw $e; }
echo "Phase 7 schema and legacy inbox ready.\n";
