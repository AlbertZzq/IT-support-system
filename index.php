<?php

require_once __DIR__ . '/includes/functions.php';

$user = current_user();
$pageTitle = 'Home';
$bodyClass = 'home-page';
require_once __DIR__ . '/includes/header.php';
?>
<section class="simple-home">
    <div class="simple-home-overlay">
        <p class="eyebrow">INFO 4190 IT Support System</p>
        <h1>Role-Based IT Support Workflow and Analytics</h1>
        <p>Manage support tickets, assignments, SLA deadlines, asset issues, comments, and reports in one local XAMPP system.</p>
        <div class="hero-actions">
            <?php if ($user): ?>
                <a class="button hero-primary" href="<?= BASE_URL . role_dashboard($user['role_name']) ?>">Open dashboard</a>
            <?php else: ?>
                <a class="button hero-primary" href="<?= BASE_URL ?>/auth/register.php">Sign up</a>
            <?php endif; ?>
            <a class="button hero-secondary" href="<?= BASE_URL ?>/auth/login.php">View demo accounts</a>
        </div>
    </div>
    <div class="home-feature-row">
        <article>
            <strong>Role-Based Workflow</strong>
            <span>Requester, Technician, and Administrator dashboards.</span>
        </article>
        <article>
            <strong>SLA Tracking</strong>
            <span>Due dates, overdue labels, escalation, and history.</span>
        </article>
        <article>
            <strong>Asset Analytics</strong>
            <span>Track laptops, printers, routers, and recurring issues.</span>
        </article>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
