<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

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
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    if (!current_user()) {
        flash('error', 'Please log in to continue.');
        redirect('/auth/login.php');
    }
}

function require_role(string $role): void
{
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
    echo '<div class="flash flash-' . e($flash['type']) . '">' . e($flash['message']) . '</div>';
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
    if (!hash_equals(csrf_token(), $_POST['csrf_token'] ?? '')) {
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
    $due = new DateTimeImmutable($dueDate);
    if ($due < $today) {
        return 'Overdue';
    }
    if ($due <= $today->modify('+2 days')) {
        return 'Close to Due';
    }
    return 'On Time';
}

function technician_can_set_status(string $currentStatus, string $newStatus): bool
{
    return ($currentStatus === 'Assigned' && $newStatus === 'In Progress')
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

function record_history(PDO $pdo, int $ticketId, int $changedBy, string $action, ?string $oldValue = null, ?string $newValue = null): void
{
    $stmt = $pdo->prepare('INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$ticketId, $changedBy, $action, $oldValue, $newValue]);
}

function get_ticket(PDO $pdo, int $ticketId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT t.*, c.category_name, p.priority_name, r.full_name requester_name,
                tech.full_name technician_name
         FROM tickets t
         JOIN categories c ON c.category_id = t.category_id
         JOIN priorities p ON p.priority_id = t.priority_id
         JOIN users r ON r.user_id = t.requester_id
         LEFT JOIN users tech ON tech.user_id = t.assigned_to
         WHERE t.ticket_id = ?'
    );
    $stmt->execute([$ticketId]);
    return $stmt->fetch() ?: null;
}

function ensure_ticket_access(array $ticket, string $role, int $userId): void
{
    $allowed = $role === 'Administrator'
        || ($role === 'Requester' && (int) $ticket['requester_id'] === $userId)
        || ($role === 'Technician' && (int) $ticket['assigned_to'] === $userId);
    if (!$allowed) {
        http_response_code(403);
        exit('You do not have permission to view this ticket.');
    }
}

function ticket_comments(PDO $pdo, int $ticketId): array
{
    $stmt = $pdo->prepare('SELECT c.*, u.full_name, r.role_name FROM comments c JOIN users u ON u.user_id = c.user_id JOIN roles r ON r.role_id = u.role_id WHERE c.ticket_id = ? ORDER BY c.created_at');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

function ticket_history(PDO $pdo, int $ticketId): array
{
    $stmt = $pdo->prepare('SELECT h.*, u.full_name FROM ticket_history h JOIN users u ON u.user_id = h.changed_by WHERE h.ticket_id = ? ORDER BY h.created_at DESC, h.history_id DESC');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

function add_comment(PDO $pdo, int $ticketId, int $userId, string $comment): void
{
    $comment = trim($comment);
    if ($comment === '') {
        throw new InvalidArgumentException('Comment cannot be empty.');
    }
    $stmt = $pdo->prepare('INSERT INTO comments (ticket_id, user_id, comment_text) VALUES (?, ?, ?)');
    $stmt->execute([$ticketId, $userId, $comment]);
    record_history($pdo, $ticketId, $userId, 'Comment Added', null, 'New comment posted');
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
    return $pdo->query("SELECT u.user_id, u.full_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.role_name = 'Technician' ORDER BY u.full_name")->fetchAll();
}

function default_due_date(string $priority): string
{
    $days = match ($priority) {
        'Critical' => 1,
        'High' => 3,
        'Medium' => 5,
        default => 7,
    };
    return (new DateTimeImmutable('today'))->modify("+{$days} days")->format('Y-m-d');
}

function store_attachment(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Attachment upload failed or exceeded the 5 MB limit.');
    }
    $allowed = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'txt' => ['text/plain'],
        'doc' => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    ];
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true)) {
        throw new RuntimeException('Unsupported attachment type.');
    }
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
