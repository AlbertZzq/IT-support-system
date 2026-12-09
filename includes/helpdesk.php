<?php

// Shared pages select a cookie namespace; require_role still verifies the real identity.
function require_portal_role(): string
{
    $role = $_GET['role'] ?? '';
    if (!is_string($role) || !isset(ROLE_SESSION_NAMES[$role])) {
        http_response_code(400);
        exit('Open this page from your role dashboard.');
    }
    require_role($role);
    return $role;
}

function portal_url(string $page, array $parameters = []): string
{
    return BASE_URL . '/' . $page . '?' . http_build_query(['role' => current_user()['role_name']] + $parameters);
}

function require_staff_ticket(PDO $pdo, int $ticketId): void
{
    $user = current_user();
    if (!$user || !in_array($user['role_name'], ['Administrator', 'Technician'], true)) {
        access_failure('Ticket',(string)$ticketId,'Staff-only operation denied.');
        http_response_code(403);
        exit('Internal notes are staff-only.');
    }
    $ticket = get_ticket($pdo, $ticketId);
    if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
    ensure_ticket_access($ticket, $user['role_name'], (int) $user['user_id']);
}

function workflow_reason(string $value, string $label): string
{
    $value = trim($value);
    if ($value === '' || mb_strlen($value) > 255) {
        throw new InvalidArgumentException($label . ' is required (maximum 255 characters).');
    }
    return $value;
}

function activity_label(array $entry): string
{
    if ($entry['action_type'] === 'Status Changed') {
        return match ($entry['new_value']) {
            'Resolved' => 'Ticket resolved', 'Closed' => 'Ticket closed', default => 'Status changed',
        };
    }
    if ($entry['action_type'] === 'Ticket Assigned' && !in_array($entry['old_value'], [null, '', 'Unassigned'], true)) {
        return 'Technician changed';
    }
    return ucfirst(strtolower($entry['action_type']));
}

function latest_history_value(array $history, string $action): ?string
{
    foreach (array_reverse($history) as $entry) {
        if ($entry['action_type'] === $action) { return $entry['new_value']; }
    }
    return null;
}

// Audit entries are ordered by time and ID. A reopen starts a new resolution cycle.
function resolution_events(array $history): array
{
    $events = [];
    foreach ($history as $entry) {
        $type = $entry['action_type'];
        if ($type === 'Ticket Reopened' || ($type === 'Status Changed' && !in_array($entry['new_value'], ['Resolved', 'Closed'], true))) {
            $events = [];
        } elseif ($type === 'Status Changed' && $entry['new_value'] === 'Resolved') {
            $events = ['resolved' => $entry];
        } elseif ($type === 'Resolution Note') {
            $events['note'] = $entry;
        } elseif ($type === 'Status Changed' && $entry['new_value'] === 'Closed') {
            $events['closed'] = $entry;
        }
    }
    return $events;
}

function attachment_file_path(?string $name): ?string
{
    if (!$name || !preg_match('/\A[a-f0-9]{32}\.[a-z]+\z/', $name)) { return null; }
    $directory = realpath(__DIR__ . '/../uploads');
    $path = realpath(__DIR__ . '/../uploads/' . $name);
    return $path && dirname($path) === $directory && is_file($path) && is_readable($path) ? $path : null;
}

function validate_attachment(string $filename, int $size, string $mime): string
{
    $allowed = [
        'pdf' => ['application/pdf'], 'png' => ['image/png'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'txt' => ['text/plain'], 'log' => ['text/plain'],
    ];
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if ($filename === '' || strlen($filename) > 255 || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $filename)) {
        throw new RuntimeException('Invalid attachment filename.');
    }
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new RuntimeException('Attachments must be nonempty and no larger than 5 MB.');
    }
    if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true)) {
        throw new RuntimeException('Unsupported attachment type. Use PNG, JPG, PDF, TXT or LOG.');
    }
    return $extension;
}

function discard_attachment(?string $name): void
{
    if ($name && preg_match('/\A[a-f0-9]{32}\.[a-z]+\z/', $name)) {
        $path = __DIR__ . '/../uploads/' . $name;
        if (is_file($path)) { unlink($path); }
    }
}

function user_notifications(PDO $pdo, array $user): array
{
    // Derive messages from the existing audit trail. Only read/unread state needs storage.
    $role = $user['role_name'];
    $userId = (int) $user['user_id'];
    $scope = match ($role) {
        'Requester' => 't.requester_id = ?', 'Technician' => 't.assigned_to = ?', default => '1 = 1',
    };
    $stmt = $pdo->prepare("SELECT h.*, t.priority_id, t.title, actor.full_name, actor_role.role_name actor_role,
        p.priority_name FROM ticket_history h JOIN tickets t ON t.ticket_id = h.ticket_id
        JOIN priorities p ON p.priority_id = t.priority_id
        JOIN users actor ON actor.user_id = h.changed_by JOIN roles actor_role ON actor_role.role_id = actor.role_id
        WHERE $scope AND h.action_type IN ('Ticket Created','Ticket Assigned','Status Changed','Comment Added','Ticket Reopened','Ticket Escalated')
        ORDER BY h.created_at DESC, h.history_id DESC");
    $stmt->execute($role === 'Administrator' ? [] : [$userId]);
    $events = [];
    foreach ($stmt->fetchAll() as $event) {
        if ((int) $event['changed_by'] === $userId && $role !== 'Administrator') { continue; }
        $action = $event['action_type'];
        $message = null;
        if ($role === 'Requester') {
            if ($action === 'Ticket Assigned') { $message = 'Ticket assigned to ' . $event['new_value']; }
            if ($action === 'Comment Added' && $event['actor_role'] !== 'Requester') { $message = $event['full_name'] . ' added a public comment'; }
            if ($action === 'Status Changed' && $event['new_value'] === 'Resolved') { $message = 'Ticket resolved. Please review the result.'; }
        } elseif ($role === 'Technician') {
            if ($action === 'Ticket Assigned' && $event['new_value'] === $user['full_name']) { $message = 'A ticket was assigned to you'; }
            if ($action === 'Comment Added' && $event['actor_role'] === 'Requester') { $message = 'Requester added a public comment'; }
            if ($action === 'Ticket Reopened') { $message = 'Ticket reopened. Review the requester reason.'; }
        } else {
            if ($action === 'Ticket Created') {
                // The earliest priority-change old value preserves the priority at creation.
                $initial = $pdo->prepare("SELECT old_value FROM ticket_history WHERE ticket_id = ? AND action_type = 'Priority Changed' ORDER BY history_id LIMIT 1");
                $initial->execute([$event['ticket_id']]);
                if (($initial->fetchColumn() ?: $event['priority_name']) === 'Critical') { $message = 'Critical ticket created'; }
            }
            if ($action === 'Ticket Escalated') { $message = 'Ticket escalated: ' . $event['new_value']; }
        }
        if ($message) {
            $events[] = ['event_key' => 'history:' . $event['history_id'], 'ticket_id' => (int) $event['ticket_id'],
                'message' => $message, 'created_at' => $event['created_at']];
        }
    }
    if ($role === 'Administrator') {
        $overdue = $pdo->query("SELECT ticket_id, due_date FROM tickets WHERE status NOT IN ('Resolved','Closed') AND due_date < CURDATE()")->fetchAll();
        foreach ($overdue as $ticket) {
            $events[] = ['event_key' => 'overdue:' . $ticket['ticket_id'] . ':' . $ticket['due_date'],
                'ticket_id' => (int) $ticket['ticket_id'], 'message' => 'Ticket overdue. Please review priority and assignment.',
                'created_at' => (new DateTimeImmutable($ticket['due_date']))->modify('+1 day')->format('Y-m-d H:i:s')];
        }
    }
    $read = $pdo->prepare('SELECT event_key FROM notification_reads WHERE user_id = ?');
    $read->execute([$userId]);
    $readKeys = array_flip($read->fetchAll(PDO::FETCH_COLUMN));
    foreach ($events as &$event) { $event['is_read'] = isset($readKeys[$event['event_key']]); }
    unset($event);
    usort($events, fn($a, $b) => strcmp($b['created_at'], $a['created_at']) ?: strnatcmp($b['event_key'], $a['event_key']));
    return $events;
}
