<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config/db.php';
$p = db();
$keys = $p->query("SELECT TABLE_NAME t,COLUMN_NAME c,REFERENCED_TABLE_NAME parent,REFERENCED_COLUMN_NAME pk
    FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll();
$issues = 0;
$check = function ($label, $sql) use ($p, &$issues) {
    $count = (int)$p->query($sql)->fetchColumn();
    echo "$label: $count\n"; $issues += $count;
};
foreach ($keys as $k) {
    foreach ($k as $identifier) if (!preg_match('/^\w+$/D', $identifier)) throw new RuntimeException('Unexpected schema identifier');
    $n = (int)$p->query("SELECT COUNT(*) FROM `{$k['t']}` x LEFT JOIN `{$k['parent']}` y ON x.`{$k['c']}`=y.`{$k['pk']}`
        WHERE x.`{$k['c']}` IS NOT NULL AND y.`{$k['pk']}` IS NULL")->fetchColumn();
    if ($n) echo "{$k['t']}.{$k['c']}: $n missing parents\n"; $issues += $n;
}
echo "Foreign keys checked: ".count($keys)."; missing parents: $issues\n";
$check('Unlinked asset references', 'SELECT COUNT(*) FROM tickets t LEFT JOIN assets a USING(asset_id) WHERE t.asset_id IS NOT NULL AND a.asset_id IS NULL');
$check('Non-requester submitters', "SELECT COUNT(*) FROM tickets t JOIN users u ON u.user_id=t.requester_id JOIN roles r USING(role_id) WHERE r.role_name<>'Requester'");
$check('Non-technician owners', "SELECT COUNT(*) FROM tickets t JOIN users u ON u.user_id=t.assigned_to JOIN roles r USING(role_id) WHERE r.role_name<>'Technician'");
$check('Active work missing ownership', "SELECT COUNT(*) FROM tickets WHERE status IN ('Assigned','In Progress') AND assigned_to IS NULL");
$check('Missing deadline or unknown status', "SELECT COUNT(*) FROM tickets WHERE due_date IS NULL OR status NOT IN ('Submitted','Assigned','In Progress','Resolved','Closed')");
$check('Invalid resolution chronology', 'SELECT COUNT(*) FROM tickets WHERE resolved_at<created_at OR resolved_at>NOW() OR updated_at<created_at');
$check('Completed ticket missing resolution time', "SELECT COUNT(*) FROM tickets WHERE status IN ('Resolved','Closed') AND resolved_at IS NULL");
$check('Duplicate delivery keys', 'SELECT COUNT(*) FROM (SELECT 1 FROM notifications GROUP BY user_id,event_key HAVING COUNT(*)>1) d');
$check('Duplicate automation keys', 'SELECT COUNT(*) FROM (SELECT 1 FROM automation_jobs GROUP BY rule_key,event_key HAVING COUNT(*)>1) d');
$check('Duplicate audited history', 'SELECT COUNT(*) FROM (SELECT 1 FROM audit_events WHERE history_id IS NOT NULL GROUP BY history_id HAVING COUNT(*)>1) d');
echo $issues ? "Review findings; no data was changed.\n" : "Integrity checks passed.\n"; exit($issues ? 1 : 0);
