<?php

require_once __DIR__ . '/../includes/functions.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = is_string($_POST['full_name']??null)?trim($_POST['full_name']):'';
    $email = is_string($_POST['email']??null)?strtolower(trim($_POST['email'])):'';
    $password = is_string($_POST['password']??null)?$_POST['password']:'';
    $confirmPassword = is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter your full name and a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $pdo = db();
        $exists = $pdo->prepare('SELECT user_id FROM users WHERE email = ?');
        $exists->execute([$email]);

        if ($exists->fetch()) {
            $error = 'An account with this email already exists.';
        } else {
            try {
                $userId=admin_transaction($pdo,function() use($pdo,$fullName) {
                    $id=create_account($pdo,$_POST,'Requester',null);
                    auto_query($pdo,'UPDATE users SET last_login_at=NOW() WHERE user_id=?',[$id]);
                    audit_event($pdo,['user_id'=>$id,'full_name'=>$fullName],'Login','User',(string)$id,'Signed in after registration.');
                    return $id;
                });
            } catch (InvalidArgumentException|PDOException $ex) {
                flash('error','Could not create account. Check name, email and password length.');
                redirect('/auth/register.php');
            }

            login_user([
                'user_id' => $userId,
                'full_name' => $fullName,
                'email' => $email,
                'role_name' => 'Requester',
            ]);

            flash('success', 'Account created. Welcome to the requester portal.');
            redirect('/requester/dashboard.php');
        }
    }
}

$pageTitle = 'Sign up';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="login-wrap">
    <section class="login-card">
        <p class="eyebrow">Requester registration</p>
        <h1>Create an account</h1>
        <p class="muted">Register as a requester to submit and track IT support tickets.</p>
        <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <label>Full name<input name="full_name" required maxlength="100" autocomplete="name" value="<?= e($fullName ?? '') ?>"></label>
            <label>Email<input type="email" name="email" required maxlength="150" autocomplete="email" value="<?= e($email ?? '') ?>"></label>
            <label>Password<input type="password" name="password" required autocomplete="new-password" minlength="6"></label>
            <label>Confirm password<input type="password" name="confirm_password" required autocomplete="new-password" minlength="6"></label>
            <button type="submit">Create requester account</button>
        </form>
        <p class="muted">Already have an account? <a href="<?= BASE_URL ?>/auth/login.php">Sign in</a>.</p>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
