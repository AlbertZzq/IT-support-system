<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/functions.php';
// Both clocks are in the same SQL statement so the exact boundary is deterministic.
$stmt = db()->prepare('SELECT '.QUEUE_EXPIRED_SQL.' FROM (SELECT ? AS status, DATE_SUB(NOW(),INTERVAL ? SECOND) AS resolved_at,
    DATE_ADD(CURDATE()-INTERVAL 1 YEAR,INTERVAL ? DAY) AS due_date) t');
foreach (['Resolved','Closed','In Progress','Submitted','Assigned'] as $status) {
    foreach ([null,604799,604800,604801] as $age) {
        foreach ([null,-1,0,1,730] as $daysFromCutoff) {
            $stmt->execute([$status,$age,$daysFromCutoff]);
            $expected = $daysFromCutoff < 0 || (in_array($status,['Resolved','Closed'],true) && $age > 604800);
            if ((bool)$stmt->fetchColumn() !== $expected) throw new RuntimeException("Wrong retention for $status / $age / $daysFromCutoff");
        }
    }
}
echo "PASS: 100 retention checks across statuses, seven-day and one-year cutoffs, and missing dates.\n";
