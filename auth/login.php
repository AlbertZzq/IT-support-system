<?php

require_once __DIR__ . '/../includes/functions.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = is_string($_POST['email']??null)?strtolower(trim($_POST['email'])):'';
    $password = is_string($_POST['password']??null)?$_POST['password']:'';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        $stmt = db()->prepare('SELECT u.*, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && $user['active'] && verify_and_upgrade_password(db(), $user, $password)) {
            admin_transaction(db(),function() use ($user) {
                auto_query(db(),'UPDATE users SET last_login_at=NOW() WHERE user_id=?',[$user['user_id']]);
                audit_event(db(),$user,'Login','User',(string)$user['user_id'],'Credentials verified.');
            });
            login_user($user);
            redirect(role_dashboard($user['role_name']));
        }
        $error = 'Email or password is incorrect.';
    }
    audit_event(db(),null,'Login Failed','Authentication',null,'Credentials not accepted.','Failure');
}

$demoAccounts = ['Admin' => 'admin@example.com', 'Technician' => 'technician@example.com', 'Requester' => 'requester@example.com'];
$demoPasswords = [];
$demoFile = getenv('IT_DEMO_PASSWORD_FILE');
if ($demoFile && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/iD', $_SERVER['HTTP_HOST'] ?? '')
    && is_readable($demoFile)) {
    header('Cache-Control: no-store');
    $demoPasswords = json_decode(file_get_contents($demoFile), true) ?: [];
}
$pageTitle = 'Log in';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="login-wrap">
    <section class="login-card">
        <p class="eyebrow">INFO 4190 Project</p>
        <h1>IT Support Workflow</h1>
        <p class="muted">Sign in to manage requests, assignments, SLA deadlines, and support communication.</p>
        <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <label>Email<input type="email" name="email" required autocomplete="email"></label>
            <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
            <button type="submit">Log in</button>
        </form>
        <p class="muted">New requester? <a href="<?= BASE_URL ?>/auth/register.php">Create an account</a>.</p>
        <div class="demo-accounts">
            <?php foreach ($demoAccounts as $label => $demoEmail): ?>
                <span><?= e($label) ?>: <?= e($demoEmail) ?><?php if (isset($demoPasswords[$demoEmail])): ?> / Password: <code><?= e($demoPasswords[$demoEmail]) ?></code><?php endif; ?></span>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
