# Admin Dashboard Shell Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Restyle authenticated IT Support Workflow System pages as a cohesive, responsive helpdesk dashboard while preserving all existing functionality and routes.

**Architecture:** `includes/header.php` and `includes/footer.php` become the role-aware dashboard shell. `assets/style.css` supplies the shared layout and component styling; dashboard and reports pages only add semantic page sections around their existing live data.

**Tech Stack:** PHP 8, PDO/MySQL, HTML, CSS, JavaScript, XAMPP Apache, Playwright.

**Spec:** `docs/superpowers/specs/2026-09-16-admin-dashboard-shell-design.md`

## Global Constraints

- Preserve existing PHP URLs, role guards, form handlers, SQL queries, and database data.
- Do not copy code or visual assets from any third-party GitHub template.
- Apply the dashboard shell only to authenticated pages.
- Use existing live ticket data for displayed counts and queue entries.
- Target a 1440px desktop viewport without page-level horizontal overflow.

---

### Task 1: Add regression coverage for the dashboard shell

**Files:**
- Create: `tests/dashboard_layout_test.php`
- Test: `tests/dashboard_layout_test.php`

**Interfaces:**
- Consumes: `includes/header.php`, `admin/dashboard.php`, `admin/reports.php` as static source files.
- Produces: a zero-exit PHP check that protects required layout labels and table columns.

- [ ] **Step 1: Write the failing test**

```php
<?php
$header = file_get_contents(__DIR__ . '/../includes/header.php');
$dashboard = file_get_contents(__DIR__ . '/../admin/dashboard.php');
foreach (['sidebar', 'System Online', 'Ticket Queue', 'Create Ticket'] as $expected) {
    if (strpos($header . $dashboard, $expected) === false) {
        fwrite(STDERR, "Missing: {$expected}\n");
        exit(1);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `D:\php\php\php.exe D:\php\htdocs\it_support_system\tests\dashboard_layout_test.php`

Expected: FAIL because the current authenticated header has no sidebar or System Online content.

### Task 2: Implement the shared authenticated dashboard shell

**Files:**
- Modify: `includes/header.php`
- Modify: `includes/footer.php`
- Modify: `assets/script.js`
- Test: `tests/dashboard_layout_test.php`

**Interfaces:**
- Consumes: `current_user()` and `role_dashboard()` from `includes/functions.php`.
- Produces: `.app-shell`, `.dashboard-sidebar`, `.dashboard-topbar`, and `.dashboard-workspace` HTML hooks used by CSS.

- [ ] **Step 1: Add role-aware sidebar markup without changing route guards**

```php
<?php if ($user): ?>
<div class="app-shell"><aside class="dashboard-sidebar" id="dashboardSidebar">
<a class="sidebar-brand" href="<?= BASE_URL . role_dashboard($user['role_name']) ?>">IT Support Workflow</a>
</aside><section class="dashboard-workspace">
<?php endif; ?>
```

- [ ] **Step 2: Add top-bar actions and sidebar menu button**

```php
<header class="dashboard-topbar">
  <button type="button" data-sidebar-toggle>Menu</button>
  <span class="system-online">System Online</span>
  <button type="button" data-page-refresh>Refresh</button>
  <span><?= e($user['full_name']) ?> - <?= e($user['role_name']) ?></span>
  <a href="<?= BASE_URL ?>/auth/logout.php">Log out</a>
</header>
```

- [ ] **Step 3: Close shell wrappers only for authenticated pages and add refresh/sidebar behavior**

```javascript
document.querySelector('[data-sidebar-toggle]')?.addEventListener('click', () => document.body.classList.toggle('sidebar-open'));
document.querySelector('[data-page-refresh]')?.addEventListener('click', () => location.reload());
```

- [ ] **Step 4: Run regression test to verify it passes**

Run: `D:\php\php\php.exe D:\php\htdocs\it_support_system\tests\dashboard_layout_test.php`

Expected: PASS with no missing required shell labels.

### Task 3: Style the dashboard shell and shared helpdesk components

**Files:**
- Modify: `assets/style.css`
- Test: `tests/dashboard_layout_test.php`

**Interfaces:**
- Consumes: shell class names from Task 2 and existing `.panel`, `.card`, `.badge`, and table markup.
- Produces: 1440px desktop layout, responsive collapsed sidebar behavior, quick-action colors, and local table overflow.

- [ ] **Step 1: Add desktop shell layout rules**

```css
.app-shell { display:grid; grid-template-columns:252px minmax(0,1fr); min-height:100vh; }
.dashboard-sidebar { background:#102f4d; color:#fff; padding:24px 16px; }
.dashboard-workspace { background:#eef5fb; min-width:0; }
.dashboard-topbar { align-items:center; background:#fff; display:flex; justify-content:space-between; min-height:68px; padding:0 30px; }
```

- [ ] **Step 2: Style navigation, quick actions, cards, and tables**

```css
.quick-action.blue { background:#e6f3ff; } .quick-action.green { background:#e8f7ee; }
.quick-action.purple { background:#f0eaff; } .quick-action.orange { background:#fff1df; }
.ticket-table-panel { overflow-x:auto; }
```

- [ ] **Step 3: Add responsive sidebar behavior and rerun the regression test**

Run: `D:\php\php\php.exe D:\php\htdocs\it_support_system\tests\dashboard_layout_test.php`

Expected: PASS.

### Task 4: Reframe administrator dashboard and reports around live data

**Files:**
- Modify: `admin/dashboard.php`
- Modify: `admin/reports.php`
- Test: `tests/dashboard_layout_test.php`

**Interfaces:**
- Consumes: existing `$allTickets`, `$tickets`, `$technicianWorkload`, `$slaReviewQueue`, `$unassignedTickets`, `$escalatedTickets`, and report SQL results.
- Produces: `.dashboard-page-header`, `.quick-action-grid`, clearly labelled Pending Center and Ticket Queue sections.

- [ ] **Step 1: Add title, requested subtitle, and route-backed quick actions**

```php
<div class="dashboard-page-header"><p class="eyebrow">Administrator workspace</p>
<h1>IT Support Workflow Dashboard</h1>
<p class="muted">Daily support overview: ticket progress, overdue work, workload, and report status.</p></div>
```

- [ ] **Step 2: Label current dynamic operational sections as Pending Center and Ticket Queue**

```php
<article class="panel dashboard-widget pending-center"><h2>Pending Center</h2></article>
<section class="panel table-wrap ticket-table-panel" id="ticket-queue"><h2>Ticket Queue</h2>
```

- [ ] **Step 3: Apply shared report header and retain existing executive summary plus KPIs**

- [ ] **Step 4: Run regression test to verify it passes**

Run: `D:\php\php\php.exe D:\php\htdocs\it_support_system\tests\dashboard_layout_test.php`

Expected: PASS.

### Task 5: Validate syntax, responsive rendering, and routes

**Files:**
- Modify: `tools/capture_admin_shell.js` only if the existing screenshot script needs updated selectors.
- Test: `tests/dashboard_layout_test.php`

**Interfaces:**
- Consumes: Apache at `http://localhost/it_support_system`, sample administrator credentials, and Playwright.
- Produces: visual evidence of dashboard, reports, and ticket queue at 1440px wide.

- [ ] **Step 1: Check PHP syntax for every project PHP file**

- [ ] **Step 2: Run both `tests/functions_test.php` and `tests/dashboard_layout_test.php`**

- [ ] **Step 3: Log in as `admin@example.com` and capture dashboard, reports, and ticket queue screenshots at 1440px**

- [ ] **Step 4: Confirm no page-level horizontal overflow and that Reports plus Ticket Queue links still navigate successfully**
