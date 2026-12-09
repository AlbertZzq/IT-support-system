<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
if (isset($argv[1])) {
    if (!preg_match('/^--database=([A-Za-z0-9_]+)$/D',$argv[1],$match)) { fwrite(STDERR,"Expected --database=NAME\n"); exit(2); }
    putenv('IT_DB_NAME='.$match[1]);
}
require_once __DIR__.'/../includes/functions.php';
$p=db();
if (!(int)$p->query("SELECT GET_LOCK(CONCAT('helpdesk:', SHA1(DATABASE())),0)")->fetchColumn()) { exit; }
try {
    automation_scan($p);
    $jobs=automation_drain($p);
    $p->exec("DELETE FROM audit_events WHERE occurred_at<NOW()-INTERVAL 180 DAY ORDER BY occurred_at LIMIT 500");
    echo triage_clock($p)->format('c')." Processed $jobs job(s).\n";
} finally { $p->query("SELECT RELEASE_LOCK(CONCAT('helpdesk:', SHA1(DATABASE())))"); }
