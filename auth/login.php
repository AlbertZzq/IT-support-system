<?php

require_once __DIR__ . '/../includes/functions.php';

if (current_user()) {
    redirect(role_dashboard(current_user()['role_name']));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        $stmt = db()->prepare('SELECT u.*, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && verify_and_upgrade_password(db(), $user, $password)) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'user_id' => (int) $user['user_id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role_name' => $user['role_name'],
            ];
            redirect(role_dashboard($user['role_name']));
        }
        $error = 'Email or password is incorrect.';
    }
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
        <div class="demo-accounts">
            <strong>Demo accounts</strong>
            <span>Admin: admin@example.com / admin123</span>
            <span>Technician: technician@example.com / tech123</span>
            <span>Requester: requester@example.com / user123</span>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
