<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ui.php';
$displayName=site_settings(db())['display_name'];
$pageTitle = $pageTitle ?? $displayName;
$user = current_user();
$role = $user['role_name'] ?? '';
$dashboardPath = $user ? BASE_URL . role_dashboard($role) : '';
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
$navigation = [];
if ($user) {
    $navigation['Workspace'] = [[$dashboardPath, 'Dashboard', 'dashboard'], [$dashboardPath . ($role === 'Requester' ? '#ticket-list' : '#ticket-queue'), $role === 'Requester' ? 'My Tickets' : ($role === 'Technician' ? 'Assigned Tickets' : 'Ticket Queue'), 'tickets']];
    $navigation['Workspace'][] = [portal_url('ticket_library.php'), 'Ticket Library', 'book'];
    if ($role === 'Requester') { $navigation['Workspace'][] = [BASE_URL . '/requester/submit_ticket.php', 'Create Ticket', 'plus']; }
    if ($role === 'Administrator') { $navigation['Management'] = [[BASE_URL . '/admin/assets.php', 'Assets', 'assets'], [BASE_URL . '/admin/reports.php', 'Reports', 'reports']]; }
    $navigation['Support'] = [[portal_url('knowledge_base.php'), 'Knowledge Base', 'book'], [portal_url('notifications.php'), 'Notifications', 'bell']];
    if ($role==='Administrator') { $navigation['Management'][]=[BASE_URL.'/admin/automation.php','Automation','clock']; }
    if ($role==='Administrator') {
        foreach (['users'=>['User Management','users'],'permissions'=>['Permissions','book'],'audit'=>['Audit Logs','tickets'],'security'=>['Security Overview','dashboard'],'settings'=>['System Settings','settings']] as $route=>[$name,$icon]) {
            $navigation['Administration'][]=[BASE_URL.'/admin/'.$route.'.php',$name,$icon];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e($displayName) ?></title>
    <?php if ($user): ?><link rel="stylesheet" href="<?= BASE_URL ?>/assets/inbox.css"><script defer src="<?= BASE_URL ?>/assets/inbox.js"></script><?php endif; ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css?v=phase9">
    <?php if ($user): ?><link rel="stylesheet" href="<?= BASE_URL ?>/assets/workspace.css?v=english-picker"><?php endif; ?>
</head>
<body class="<?= e($bodyClass ?? '') ?> <?= $user ? 'dashboard-app' : 'public-app' ?>">
<a class="skip-content" href="#main-content">Skip to main content</a>
<?php if ($user): ?>
    <div class="app-shell">
        <aside class="dashboard-sidebar" id="dashboardSidebar">
            <a class="sidebar-brand" href="<?= e($dashboardPath) ?>"><span class="brand-mark">IT</span><span><?= e($displayName) ?></span></a>
            <nav class="sidebar-nav" aria-label="Primary navigation">
                <?php foreach ($navigation as $group => $links): ?>
                    <p class="sidebar-section-label"><?= e($group) ?></p>
                    <?php foreach ($links as [$href, $label, $icon]): $active = parse_url($href, PHP_URL_PATH) === $currentPath && !str_contains($href, '#'); ?>
                    <a href="<?= e($href) ?>" title="<?= e($label) ?>" <?= $active ? 'aria-current="page"' : '' ?>><?= ui_icon($icon) ?><span><?= e($label) ?></span></a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </nav>
            <div class="sidebar-profile"><?= ui_avatar($user['full_name']) ?><div><strong><?= e($user['full_name']) ?></strong><small><?= e($role) ?></small></div></div>
        </aside>
        <section class="dashboard-workspace">
            <header class="dashboard-topbar">
                <div class="topbar-left"><button class="menu-toggle icon-button" type="button" data-sidebar-toggle aria-controls="dashboardSidebar" aria-expanded="true" aria-label="Toggle navigation"><?= ui_icon('menu') ?></button><span class="topbar-page"><?= e($pageTitle) ?></span></div>
                <form class="topbar-search" method="get" action="<?= $role === 'Administrator' ? e($dashboardPath).'#ticket-queue' : BASE_URL . '/knowledge_base.php' ?>">
                    <?php if ($role !== 'Administrator'): ?><input type="hidden" name="role" value="<?= e($role) ?>"><?php endif; ?>
                    <?= ui_icon('search') ?><input aria-label="<?= $role === 'Administrator' ? 'Search tickets' : 'Search help articles' ?>" name="<?= $role === 'Administrator' ? 'keyword' : 'q' ?>" placeholder="<?= $role === 'Administrator' ? 'Search tickets...' : 'Search help articles...' ?>">
                </form>
                <div class="topbar-actions">
                    <button class="refresh-page icon-button" type="button" data-page-refresh title="Refresh page" aria-label="Refresh page"><?= ui_icon('refresh') ?></button>
                    <div class="inbox-tools" data-preview="<?= e(portal_url('notifications.php',['preview'=>1])) ?>">
                        <a class="icon-button" href="<?= e(portal_url('notifications.php')) ?>" aria-label="Notifications" aria-describedby="inbox-count" title="Notifications"><?= ui_icon('bell') ?><small id="inbox-count" data-unread hidden></small></a>
                        <details><summary aria-label="Recent notifications" title="Recent notifications">▾</summary><div class="inbox-preview"><strong>Recent notifications</strong><div data-recent>Loading updates...</div><a href="<?= e(portal_url('notifications.php')) ?>">View notification center</a></div></details>
                    </div>
                    <details class="profile-menu"><summary aria-label="Account menu for <?= e($user['full_name']) ?>"><?= ui_avatar($user['full_name']) ?><span class="topbar-user"><?= e($user['full_name']) ?> - <?= e($role) ?></span></summary>
                        <div class="inbox-preview"><strong><?= e($user['full_name']) ?></strong><small><?= e($role) ?> &middot; <?= e($user['email']) ?></small><a href="<?= e($dashboardPath) ?>">My dashboard</a></div>
                    </details>
                    <form class="logout-form" method="post" action="<?= BASE_URL ?>/auth/logout.php">
                        <?= csrf_field() ?><input type="hidden" name="role" value="<?= e($role) ?>">
                        <button class="topbar-logout"><?= ui_icon('logout') ?><span>Log out</span></button>
                    </form>
                </div>
            </header>
            <main id="main-content" tabindex="-1" class="dashboard-main main-content <?= e($pageClass ?? '') ?>">
                <?php display_flash(); ?>
<?php else: ?>
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="<?= BASE_URL ?>/index.php"><?= e($displayName) ?></a>
            <nav><a href="<?= BASE_URL ?>/index.php">Home</a><a href="<?= BASE_URL ?>/auth/register.php">Sign up</a><a href="<?= BASE_URL ?>/auth/login.php">Sign in</a></nav>
        </div>
    </header>
    <main id="main-content" tabindex="-1" class="container main-content <?= e($pageClass ?? '') ?>">
        <?php display_flash(); ?>
<?php endif; ?>
