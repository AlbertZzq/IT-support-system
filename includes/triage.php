<?php

function triage_is_active(array $ticket): bool
{
    return in_array($ticket['status'] ?? '', ['Submitted', 'Assigned', 'In Progress'], true);
}

function triage_clock(PDO $pdo): DateTimeImmutable
{
    // Match MySQL's session clock without changing PHP's global timezone.
    $clock = $pdo->query('SELECT UNIX_TIMESTAMP() epoch, TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) offset_minutes')->fetch(PDO::FETCH_ASSOC);
    $minutes = (int) $clock['offset_minutes'];
    $offset = sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);
    return (new DateTimeImmutable('@' . $clock['epoch']))->setTimezone(new DateTimeZone($offset));
}

function triage_timestamp(?string $value, DateTimeZone $zone): ?DateTimeImmutable
{
    if (!$value) { return null; }
    $format = strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $zone);
    $errors = DateTimeImmutable::getLastErrors();
    return $date && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) && $date->format($format) === $value ? $date : null;
}

function triage_deadline(array $ticket, DateTimeImmutable $now): ?DateTimeImmutable
{
    $due = triage_timestamp($ticket['due_date'] ?? null, $now->getTimezone());
    if (!$due) { return null; }
    // Database epoch values preserve MySQL's timezone/DST interpretation of stored dates.
    if (isset($ticket['deadline_epoch'])) {
        return (new DateTimeImmutable('@' . (int) $ticket['deadline_epoch']))->setTimezone($now->getTimezone());
    }
    // Existing DATE deadlines cover the whole due day, ending at next midnight.
    return strlen($ticket['due_date']) === 10 ? $due->modify('+1 day') : $due;
}

function triage_created_epoch(array $ticket, DateTimeImmutable $now): ?int
{
    if (isset($ticket['created_epoch'])) { return (int) $ticket['created_epoch']; }
    return triage_timestamp($ticket['created_at'] ?? null, $now->getTimezone())?->getTimestamp();
}

function triage_tickets(PDO $pdo, ?int $assignedTo = null): array
{
    $stmt = $pdo->prepare('SELECT t.*, p.priority_name, tech.full_name technician_name,
        UNIX_TIMESTAMP(t.created_at) created_epoch,
        UNIX_TIMESTAMP(DATE_ADD(t.due_date, INTERVAL 1 DAY)) deadline_epoch
        FROM tickets t JOIN priorities p ON p.priority_id = t.priority_id
        LEFT JOIN users tech ON tech.user_id = t.assigned_to' . ($assignedTo === null ? '' : ' WHERE t.assigned_to = ?'));
    $stmt->execute($assignedTo === null ? [] : [$assignedTo]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function smart_priority(array $ticket, DateTimeImmutable $now): array
{
    $deadline = triage_deadline($ticket, $now);
    $seconds = $deadline ? $deadline->getTimestamp() - $now->getTimestamp() : null;
    $created = triage_created_epoch($ticket, $now);
    $result = ['score' => null, 'subtotal' => 0, 'reasons' => [], 'seconds_remaining' => $seconds,
        'deadline_epoch' => $deadline?->getTimestamp(), 'created_epoch' => $created];
    if (!triage_is_active($ticket)) { return $result; }

    $priority = $ticket['priority_name'] ?? '';
    $base = ['Critical' => 40, 'High' => 25, 'Medium' => 15, 'Low' => 5][$priority] ?? 0;
    $reasons = [['label' => ($priority ?: 'Unknown') . ' priority', 'points' => $base]];
    if ($seconds !== null) {
        if ($seconds <= 0) { $reasons[] = ['label' => 'Deadline reached or passed', 'points' => 35]; }
        elseif ($seconds <= 4 * 3600) { $reasons[] = ['label' => 'Due within 4 hours', 'points' => 30]; }
        elseif ($seconds <= 24 * 3600) { $reasons[] = ['label' => 'Due within 24 hours', 'points' => 20]; }
        elseif ($seconds <= 72 * 3600) { $reasons[] = ['label' => 'Due within 72 hours', 'points' => 10]; }
    }
    if ($created !== null && $now->getTimestamp() - $created > 72 * 3600) { $reasons[] = ['label' => 'Open for over 72 hours', 'points' => 10]; }
    if (empty($ticket['assigned_to'])) { $reasons[] = ['label' => 'No technician assigned', 'points' => 10]; }
    if ((int) ($ticket['reopened_count'] ?? 0) > 0) { $reasons[] = ['label' => 'Reopened ticket', 'points' => 10]; }
    if (!empty($ticket['escalated'])) { $reasons[] = ['label' => 'Escalated ticket', 'points' => 10]; }
    $result['subtotal'] = array_sum(array_column($reasons, 'points'));
    $result['score'] = min(100, $result['subtotal']);
    $result['reasons'] = $reasons;
    return $result;
}

function sort_smart_tickets(array $tickets, DateTimeImmutable $now, bool $activeOnly = true): array
{
    $ranked = [];
    foreach ($tickets as $ticket) {
        if ($activeOnly && !triage_is_active($ticket)) { continue; }
        $ticket['smart'] = smart_priority($ticket, $now);
        $ranked[] = $ticket;
    }
    usort($ranked, function ($a, $b) {
        return (($b['smart']['score'] ?? -1) <=> ($a['smart']['score'] ?? -1))
            ?: (($a['smart']['deadline_epoch'] ?? PHP_INT_MAX) <=> ($b['smart']['deadline_epoch'] ?? PHP_INT_MAX))
            ?: (($a['smart']['created_epoch'] ?? PHP_INT_MAX) <=> ($b['smart']['created_epoch'] ?? PHP_INT_MAX))
            ?: ((int) $a['ticket_id'] <=> (int) $b['ticket_id']);
    });
    return $ranked;
}

function technician_ticket_workload(array $ticket, DateTimeImmutable $now): int
{
    if (!triage_is_active($ticket)) { return 0; }
    // Assigned ownership counts once; work in progress replaces +1 with +2.
    $points = $ticket['status'] === 'In Progress' ? 2 : 1;
    $points += ['High' => 1, 'Critical' => 2][$ticket['priority_name'] ?? ''] ?? 0;
    $deadline = triage_deadline($ticket, $now);
    if ($deadline && $deadline->getTimestamp() <= $now->getTimestamp()) { $points++; }
    return $points;
}

function rank_technicians(array $eligibleTechnicians, array $tickets, DateTimeImmutable $now): array
{
    $ranked = [];
    foreach ($eligibleTechnicians as $technician) {
        $id = (int) $technician['user_id'];
        $ranked[$id] = ['user_id' => $id, 'full_name' => $technician['full_name'], 'active_tickets' => 0, 'workload_score' => 0];
    }
    foreach ($tickets as $ticket) {
        $id = (int) ($ticket['assigned_to'] ?? 0);
        if (!isset($ranked[$id]) || !triage_is_active($ticket)) { continue; }
        $ranked[$id]['active_tickets']++;
        $ranked[$id]['workload_score'] += technician_ticket_workload($ticket, $now);
    }
    usort($ranked, fn($a, $b) => ($a['workload_score'] <=> $b['workload_score'])
        ?: ($a['active_tickets'] <=> $b['active_tickets']) ?: ($a['user_id'] <=> $b['user_id']));
    return $ranked;
}

function sla_risk(array $ticket, DateTimeImmutable $now): string
{
    if (!triage_is_active($ticket)) { return 'Completed'; }
    $deadline = triage_deadline($ticket, $now);
    if (!$deadline) { return 'No Due Date'; }
    $seconds = $deadline->getTimestamp() - $now->getTimestamp();
    if ($seconds <= 0) { return 'Overdue'; }
    if ($seconds <= 4 * 3600) { return 'Urgent'; }
    if ($seconds <= 24 * 3600) { return 'At Risk'; }
    return 'On Track';
}

function triage_time_label(array $ticket, DateTimeImmutable $now): string
{
    if (!triage_is_active($ticket)) { return 'Completed'; }
    $deadline = triage_deadline($ticket, $now);
    if (!$deadline) { return 'No due date'; }
    $seconds = $deadline->getTimestamp() - $now->getTimestamp();
    if ($seconds === 0) { return 'Deadline reached'; }
    $minutes = (int) ceil(abs($seconds) / 60);
    $days = intdiv($minutes, 1440);
    $hours = intdiv($minutes % 1440, 60);
    $remainingMinutes = $minutes % 60;
    $parts = [];
    if ($days) { $parts[] = $days . 'd'; }
    if ($hours) { $parts[] = $hours . 'h'; }
    if ($remainingMinutes) { $parts[] = $remainingMinutes . 'm'; }
    return $seconds < 0 ? implode(' ', $parts) . ' overdue' : 'Due in ' . implode(' ', $parts);
}

function triage_recommended_action(array $ticket, DateTimeImmutable $now): string
{
    $risk = sla_risk($ticket, $now);
    if ($risk === 'Completed') { return 'No further action required.'; }
    $unassigned = empty($ticket['assigned_to']);
    if ($risk === 'Overdue') { return $unassigned ? 'Ticket overdue. Assign a technician immediately.' : 'Ticket overdue. Follow up with the technician.'; }
    if ($risk === 'Urgent') { return $unassigned ? 'Deadline approaching. Assign a technician now.' : 'Deadline approaching. Review progress.'; }
    if (($ticket['priority_name'] ?? '') === 'Critical') { return $unassigned ? 'Critical issue. Assign a technician immediately.' : 'High-priority issue. Review immediately.'; }
    if ($unassigned) { return 'Assign a technician.'; }
    if (!empty($ticket['escalated'])) { return 'Review escalation with the technician.'; }
    if ($risk === 'At Risk') { return 'Review progress before the deadline.'; }
    return 'Continue work and post a progress update.';
}

function sla_risk_counts(array $tickets, DateTimeImmutable $now): array
{
    $counts = array_fill_keys(['On Track', 'At Risk', 'Urgent', 'Overdue', 'No Due Date'], 0);
    foreach ($tickets as $ticket) {
        if (triage_is_active($ticket)) { $counts[sla_risk($ticket, $now)]++; }
    }
    return $counts;
}

function sla_risk_queue(array $tickets, DateTimeImmutable $now): array
{
    $severity = ['Overdue' => 0, 'Urgent' => 1, 'At Risk' => 2];
    $queue = [];
    foreach ($tickets as $ticket) {
        $risk = sla_risk($ticket, $now);
        if (!isset($severity[$risk])) { continue; }
        $ticket['sla_risk'] = $risk;
        $ticket['deadline_epoch'] = triage_deadline($ticket, $now)->getTimestamp();
        $queue[] = $ticket;
    }
    usort($queue, fn($a, $b) => ($severity[$a['sla_risk']] <=> $severity[$b['sla_risk']])
        ?: ($a['deadline_epoch'] <=> $b['deadline_epoch'])
        ?: ((triage_created_epoch($a, $now) ?? PHP_INT_MAX) <=> (triage_created_epoch($b, $now) ?? PHP_INT_MAX))
        ?: ((int) $a['ticket_id'] <=> (int) $b['ticket_id']));
    return $queue;
}
