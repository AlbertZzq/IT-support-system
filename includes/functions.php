<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpdesk.php';
require_once __DIR__ . '/triage.php';
require_once __DIR__ . '/automation.php';
require_once __DIR__ . '/administration.php';
if (PHP_SAPI !== 'cli') { start_role_session(route_session_role()); }

// Queue visibility only: retain unknown completion times and all historical records.
const QUEUE_COMPLETED_EXPIRED_SQL = "(t.status IN ('Resolved','Closed') AND t.resolved_at IS NOT NULL AND t.resolved_at < NOW() - INTERVAL 7 DAY)";
const QUEUE_DUE_EXPIRED_SQL = "(t.due_date IS NOT NULL AND t.due_date < CURDATE() - INTERVAL 1 YEAR)";
const QUEUE_EXPIRED_SQL = '('.QUEUE_COMPLETED_EXPIRED_SQL.' OR '.QUEUE_DUE_EXPIRED_SQL.')';

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . BASE_URL . $path);
    exit;
}

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    if (!$user || (ROLE_SESSION_NAMES[$user['role_name']] ?? null) !== session_name()) {
        return null;
    }
    static $checked=[];
    $key=session_name().':'.$user['user_id'].':'.($user['session_version']??0);
    if (!isset($checked[$key])) {
        $live=auto_query(db(),'SELECT u.user_id,u.full_name,u.email,u.active,u.session_version,r.role_name FROM users u JOIN roles r USING(role_id) WHERE user_id=?',[$user['user_id']])->fetch();
        if (!$live || !$live['active'] || $live['role_name']!==$user['role_name'] || $live['session_version']!=($user['session_version']??0)) {
            $_SESSION=[]; return null;
        }
        $checked[$key]=$live;
    }
    return $checked[$key];
}

function require_login(): void
{
    if (!current_user()) {
        start_role_session();
        flash('error', 'Please log in to continue.');
        redirect('/auth/login.php');
    }
}

function require_role(string $role): void
{
    start_role_session($role);
    if ($role==='Administrator' && !current_user()) {
        access_failure('Administration',basename($_SERVER['SCRIPT_NAME']??''),'No valid administrator session.');
    }
    require_login();
    if (current_user()['role_name'] !== $role) {
        flash('error', 'You do not have permission to access that page.');
        redirect('/index.php');
    }
}

function role_dashboard(string $role): string
{
    return match ($role) {
        'Administrator' => '/admin/dashboard.php',
        'Technician' => '/technician/dashboard.php',
        default => '/requester/dashboard.php',
    };
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function display_flash(): void
{
    if (!isset($_SESSION['flash'])) {
        return;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    echo '<div role="' . ($flash['type']==='error'?'alert':'status') . '" class="flash flash-' . e($flash['type']) . '">' . e($flash['message']) . '</div>';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token=$_POST['csrf_token']??'';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        access_failure('Request',basename($_SERVER['SCRIPT_NAME']??''),'Form verification failed.');
        http_response_code(419);
        exit('Invalid form token. Please go back and try again.');
    }
}

function calculate_sla_status(string $status, ?string $dueDate, ?DateTimeImmutable $today = null): string
{
    if (in_array($status, ['Resolved', 'Closed'], true)) {
        return 'Completed';
    }
    if (!$dueDate) {
        return 'On Time';
    }
    $today = $today ?: new DateTimeImmutable('today');
    $due = new DateTimeImmutable($dueDate, $today->getTimezone());
    if ($due < $today) {
        return 'Overdue';
    }
    if ($due <= $today->modify('+2 days')) {
        return 'Close to Due';
    }
    return 'On Time';
}

function suggest_priority_from_impact_urgency(string $impact, string $urgency): string
{
    $scores = ['Low' => 1, 'Medium' => 2, 'High' => 3];
    $impactScore = $scores[$impact] ?? 1;
    $urgencyScore = $scores[$urgency] ?? 1;
    $total = $impactScore + $urgencyScore;

    if ($total >= 6) {
        return 'Critical';
    }
    if ($total >= 5) {
        return 'High';
    }
    if ($total >= 3) {
        return 'Medium';
    }
    return 'Low';
}

function ticket_should_escalate(string $priority, string $sla): bool
{
    return $priority === 'Critical' || $sla === 'Overdue';
}

function reopen_target_status(?int $assignedTo): string
{
    return $assignedTo ? 'In Progress' : 'Submitted';
}

function asset_status_after_ticket_resolution(string $ticketStatus, string $currentAssetStatus): string
{
    if ($currentAssetStatus === 'Retired') {
        return 'Retired';
    }
    if ($ticketStatus === 'In Progress') {
        return 'Under Repair';
    }
    if (in_array($ticketStatus, ['Resolved', 'Closed'], true) && $currentAssetStatus === 'Under Repair') {
        return 'Active';
    }
    return $currentAssetStatus;
}

function workflow_steps(): array
{
    return ['Submitted', 'Assigned', 'In Progress', 'Resolved', 'Closed'];
}

function workflow_step_class(string $currentStatus, string $step): string
{
    $steps = workflow_steps();
    $currentIndex = array_search($currentStatus, $steps, true);
    $stepIndex = array_search($step, $steps, true);

    if ($currentIndex === false || $stepIndex === false) {
        return 'pending';
    }
    if ($stepIndex < $currentIndex) {
        return 'complete';
    }
    if ($stepIndex === $currentIndex) {
        return 'active';
    }
    return 'pending';
}

function progress_width(int $value, int $max): string
{
    if ($value <= 0 || $max <= 0) {
        return '0%';
    }
    return min(100, (int) round(($value / $max) * 100)) . '%';
}

function ticket_age_label(?string $createdAt, ?DateTimeImmutable $today = null): string
{
    if (!$createdAt) {
        return 'New';
    }
    $today = $today ?: new DateTimeImmutable('today');
    $created = new DateTimeImmutable(substr($createdAt, 0, 10), $today->getTimezone());
    $days = (int) $created->diff($today)->format('%r%a');
    if ($days <= 0) {
        return 'Created today';
    }
    return $days . ' day(s) old';
}

function due_date_label(?string $dueDate, ?DateTimeImmutable $today = null): string
{
    if (!$dueDate) {
        return 'No due date';
    }
    $today = $today ?: new DateTimeImmutable('today');
    $due = new DateTimeImmutable($dueDate, $today->getTimezone());
    $days = (int) $today->diff($due)->format('%r%a');
    if ($days < 0) {
        return abs($days) . ' day(s) late';
    }
    if ($days === 0) {
        return 'Due today';
    }
    return 'Due in ' . $days . ' day(s)';
}

function ticket_next_action(string $status, string $sla, ?int $assignedTo): string
{
    if ($sla === 'Overdue' && !in_array($status, ['Resolved', 'Closed'], true)) {
        return 'Update immediately';
    }
    if ($status === 'Submitted' && !$assignedTo) {
        return 'Assign technician';
    }
    return match ($status) {
        'Submitted' => 'Review request',
        'Assigned' => 'Start investigation',
        'In Progress' => 'Post update or resolve',
        'Resolved' => 'Ready to close',
        'Closed' => 'No action needed',
        default => 'Review ticket',
    };
}

function technician_can_set_status(string $currentStatus, string $newStatus): bool
{
    return ($currentStatus === 'Assigned' && in_array($newStatus, ['In Progress', 'Resolved'], true))
        || ($currentStatus === 'In Progress' && $newStatus === 'Resolved')
        || $currentStatus === $newStatus;
}

function sla_badge_class(string $sla): string
{
    return match ($sla) {
        'Overdue' => 'danger',
        'Close to Due' => 'warning',
        'Completed' => 'success',
        default => 'info',
    };
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Resolved', 'Closed' => 'success',
        'In Progress' => 'warning',
        'Escalated' => 'danger',
        'Assigned' => 'info',
        default => 'neutral',
    };
}

function priority_badge_class(string $priority): string
{
    return match ($priority) {
        'Critical', 'High' => 'danger',
        'Medium' => 'warning',
        default => 'info',
    };
}

function record_history(PDO $pdo, int $ticketId, int $changedBy, string $action, ?string $oldValue = null, ?string $newValue = null, bool $automated = false): void
{
    $stmt = $pdo->prepare('INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value, automated) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$ticketId, $changedBy, $action, $oldValue, $newValue, (int)$automated]);
    automation_capture($pdo, $ticketId, (int)$pdo->lastInsertId(), $action);
}

function get_ticket(PDO $pdo, int $ticketId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT t.*, '.QUEUE_EXPIRED_SQL.' AS queue_expired, c.category_name, p.priority_name, r.full_name requester_name,
                UNIX_TIMESTAMP(t.created_at) created_epoch,
                UNIX_TIMESTAMP(DATE_ADD(t.due_date, INTERVAL 1 DAY)) deadline_epoch,
                tech.full_name technician_name,
                a.asset_tag, a.asset_name, a.asset_type, a.asset_status, a.location asset_location
         FROM tickets t
         JOIN categories c ON c.category_id = t.category_id
         JOIN priorities p ON p.priority_id = t.priority_id
         JOIN users r ON r.user_id = t.requester_id
         LEFT JOIN users tech ON tech.user_id = t.assigned_to
         LEFT JOIN assets a ON a.asset_id = t.asset_id
         WHERE t.ticket_id = ?'
    );
    $stmt->execute([$ticketId]);
    return $stmt->fetch() ?: null;
}

function asset_options(PDO $pdo): array
{
    return $pdo->query("SELECT asset_id, asset_tag, asset_name, asset_type, asset_status FROM assets ORDER BY asset_type, asset_name")->fetchAll();
}

function get_asset(PDO $pdo, int $assetId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM assets WHERE asset_id = ?');
    $stmt->execute([$assetId]);
    return $stmt->fetch() ?: null;
}

function asset_tickets(PDO $pdo, int $assetId): array
{
    $stmt = $pdo->prepare(
        'SELECT t.*, c.category_name, p.priority_name, r.full_name requester_name, tech.full_name technician_name
         FROM tickets t
         JOIN categories c ON c.category_id = t.category_id
         JOIN priorities p ON p.priority_id = t.priority_id
         JOIN users r ON r.user_id = t.requester_id
         LEFT JOIN users tech ON tech.user_id = t.assigned_to
         WHERE t.asset_id = ?
         ORDER BY t.created_at DESC'
    );
    $stmt->execute([$assetId]);
    return $stmt->fetchAll();
}

function asset_badge_class(string $status): string
{
    return match ($status) {
        'Under Repair' => 'warning',
        'Retired' => 'neutral',
        default => 'success',
    };
}

function internal_notes(PDO $pdo, int $ticketId): array
{
    require_staff_ticket($pdo, $ticketId);
    $stmt = $pdo->prepare('SELECT n.*, u.full_name, r.role_name FROM internal_notes n JOIN users u ON u.user_id = n.user_id JOIN roles r ON r.role_id = u.role_id WHERE n.ticket_id = ? ORDER BY n.created_at DESC');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

function add_internal_note(PDO $pdo, int $ticketId, int $userId, string $note): void
{
    require_staff_ticket($pdo, $ticketId);
    $note = trim($note);
    if ($note === '') {
        throw new InvalidArgumentException('Internal note cannot be empty.');
    }
    $stmt = $pdo->prepare('INSERT INTO internal_notes (ticket_id, user_id, note_text) VALUES (?, ?, ?)');
    $stmt->execute([$ticketId, $userId, $note]);
    record_history($pdo, $ticketId, $userId, 'Internal Note Added', null, 'Staff-only note recorded');
}

function ensure_ticket_access(array $ticket, string $role, int $userId): void
{
    $allowed = $role === 'Administrator'
        || ($role === 'Requester' && (int) $ticket['requester_id'] === $userId)
        || ($role === 'Technician' && (int) $ticket['assigned_to'] === $userId);
    if (!$allowed) {
        access_failure('Ticket',(string)$ticket['ticket_id'],'Ticket is outside the authenticated user scope.');
        http_response_code(403);
        exit('You do not have permission to view this ticket.');
    }
}

function ticket_comments(PDO $pdo, int $ticketId): array
{
    $stmt = $pdo->prepare('SELECT c.*, u.full_name, r.role_name FROM comments c JOIN users u ON u.user_id = c.user_id JOIN roles r ON r.role_id = u.role_id WHERE c.ticket_id = ? ORDER BY c.created_at, c.comment_id');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

function ticket_history(PDO $pdo, int $ticketId): array
{
    $publicOnly = (current_user()['role_name'] ?? '') === 'Requester' ? " AND h.action_type <> 'Internal Note Added'" : '';
    $stmt = $pdo->prepare("SELECT h.*, IF(h.automated, 'Workflow automation', u.full_name) full_name FROM ticket_history h JOIN users u ON u.user_id = h.changed_by WHERE h.ticket_id = ?" . $publicOnly . ' ORDER BY h.created_at, h.history_id');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

function add_comment(PDO $pdo, int $ticketId, int $userId, string $comment, ?string $attachment = null): void
{
    $comment = trim($comment);
    if ($comment === '') {
        throw new InvalidArgumentException('Comment cannot be empty.');
    }
    $stmt = $pdo->prepare('INSERT INTO comments (ticket_id, user_id, comment_text, attachment_path) VALUES (?, ?, ?, ?)');
    $stmt->execute([$ticketId, $userId, $comment, $attachment]);
    record_history($pdo, $ticketId, $userId, 'Comment Added', null, mb_substr($comment, 0, 255));
    if ($attachment) { record_history($pdo, $ticketId, $userId, 'Attachment Added', null, 'Evidence attached to public comment'); }
}

function select_options(PDO $pdo, string $table, string $idColumn, string $nameColumn): array
{
    $allowed = [
        'categories' => ['category_id', 'category_name'],
        'priorities' => ['priority_id', 'priority_name'],
    ];
    if (!isset($allowed[$table]) || $allowed[$table] !== [$idColumn, $nameColumn]) {
        throw new InvalidArgumentException('Invalid option source.');
    }
    return $pdo->query("SELECT {$idColumn}, {$nameColumn} FROM {$table} ORDER BY {$idColumn}")->fetchAll();
}

function technicians(PDO $pdo): array
{
    return $pdo->query("SELECT u.user_id, u.full_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.role_name = 'Technician' AND u.active=1 ORDER BY u.full_name")->fetchAll();
}

// Called only inside a ticket write transaction. Keep the selected account eligible until commit.
function assignment_name(PDO $pdo, int $id, ?int $existing = null): ?string
{
    $name=auto_query($pdo,"SELECT u.full_name FROM users u JOIN roles r USING(role_id)
        WHERE u.user_id=? AND ((u.active=1 AND r.role_name='Technician') OR u.user_id=?) FOR UPDATE",[$id,$existing])->fetchColumn();
    return $name===false?null:$name;
}

function default_due_date(string $priority, DateTimeImmutable $today): string
{
    $days = match ($priority) {
        'Critical' => 1,
        'High' => 3,
        'Medium' => 5,
        default => 7,
    };
    return $today->modify("+{$days} days")->format('Y-m-d');
}

function store_attachment(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Attachment upload failed or exceeded the 5 MB limit.');
    }
    if (!is_uploaded_file($file['tmp_name'])) { throw new RuntimeException('Invalid attachment upload.'); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extension = validate_attachment($file['name'], (int) filesize($file['tmp_name']), (string) $mime);
    $name = bin2hex(random_bytes(16)) . '.' . $extension;
    $directory = __DIR__ . '/../uploads';
    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) {
        throw new RuntimeException('Could not save attachment.');
    }
    return $name;
}

function verify_and_upgrade_password(PDO $pdo, array $user, string $password): bool
{
    $stored = $user['password'];
    if (password_verify($password, $stored)) {
        return true;
    }
    if (hash_equals($stored, hash('sha256', $password))) {
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE user_id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
        return true;
    }
    return false;
}
// Uses ticket alias t; bind the dashboard viewer's user ID to the placeholder.
const QUEUE_VISIBLE_SQL = 'NOT '.QUEUE_EXPIRED_SQL.' AND NOT EXISTS (SELECT 1 FROM ticket_archives ar WHERE ar.ticket_id=t.ticket_id AND ar.user_id=?)';

