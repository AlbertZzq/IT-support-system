<?php
require_once __DIR__ . '/functions.php';
$pageTitle = $pageTitle ?? APP_NAME;
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= BASE_URL ?>/index.php">IT Support Workflow</a>
        <?php if ($user): ?>
            <nav>
                <a href="<?= BASE_URL . role_dashboard($user['role_name']) ?>">Dashboard</a>
                <?php if ($user['role_name'] === 'Administrator'): ?>
                    <a href="<?= BASE_URL ?>/admin/reports.php">Reports</a>
                <?php endif; ?>
                <span class="user-label"><?= e($user['full_name']) ?> · <?= e($user['role_name']) ?></span>
                <a href="<?= BASE_URL ?>/auth/logout.php">Log out</a>
            </nav>
        <?php endif; ?>
    </div>
</header>
<main class="container main-content">
    <?php display_flash(); ?>
