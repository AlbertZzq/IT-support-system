<?php
// Create a new, isolated classroom database. Never open an existing schema for writing.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$name = getenv('IT_DB_NAME') ?: '';
if (!preg_match('/^it_support_demo_[a-z0-9_]{1,40}$/D', $name)) {
    fwrite(STDERR, "Set IT_DB_NAME to a new it_support_demo_<label> database.\n"); exit(1);
}
$server = new PDO('mysql:host='.(getenv('IT_DB_HOST') ?: 'localhost').';port='.(int)(getenv('IT_DB_PORT') ?: 3306).';charset=utf8mb4',
    getenv('IT_DB_USER') ?: 'root', getenv('IT_DB_PASSWORD') !== false ? getenv('IT_DB_PASSWORD') : '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
try {
    $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) != 1007) { throw $e; }
    echo "Database already exists. Nothing was changed or reset.\n"; exit;
}
$server->exec("USE `$name`");
foreach (['database', 'upgrade_knowledge_base', 'upgrade_automation', 'upgrade_administration', 'upgrade_ticket_library'] as $step) {
    $sql = file_get_contents(__DIR__.'/../database/'.$step.'.sql');
    $sql = preg_replace('/^(?:CREATE DATABASE [^;]+|USE it_support_system);\s*$/mi', '', $sql);
    if ($step === 'database') {
        // Starting ticket snapshots are examples, not evidence of real staff actions.
        $sql = preg_replace('/^INSERT INTO (?:comments|internal_notes|ticket_history)\b.*?;\s*$/ms', '', $sql);
    }
    $result = $server->query($sql);
    while ($result->nextRowset()) { /* Surface errors in subsequent statements. */ }
}
$server->exec("UPDATE tickets SET created_at=DATE_SUB(COALESCE(resolved_at,NOW()),INTERVAL (1+MOD(ticket_id,5)) DAY),
    updated_at=COALESCE(resolved_at,NOW())");
$users = $server->query("SELECT user_id,email FROM users WHERE password='!unprovisioned' ORDER BY user_id")->fetchAll(PDO::FETCH_ASSOC);
$update = $server->prepare("UPDATE users SET password=? WHERE user_id=? AND password='!unprovisioned'");
$secrets = [];
$server->beginTransaction();
foreach ($users as $user) {
    $password = bin2hex(random_bytes(16));
    $update->execute([password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
    $secrets[] = $user['email']."\t".$password;
}
$server->commit();
echo "Created $name. Store these one-time demo credentials privately; do not submit or project them.\n",
    implode("\n", $secrets), "\n";
