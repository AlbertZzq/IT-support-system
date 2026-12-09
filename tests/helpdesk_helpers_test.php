<?php
require_once __DIR__ . '/../includes/functions.php';

function check($expected, $actual): void {
    if ($expected !== $actual) { throw new RuntimeException('Unexpected result: ' . var_export($actual, true)); }
}
function rejects(callable $action): void {
    try { $action(); } catch (InvalidArgumentException | RuntimeException $error) { return; }
    throw new LogicException('Invalid input was accepted.');
}

check('Ticket resolved', activity_label(['action_type' => 'Status Changed', 'new_value' => 'Resolved', 'old_value' => 'In Progress']));
check('Technician changed', activity_label(['action_type' => 'Ticket Assigned', 'old_value' => 'Taylor', 'new_value' => 'Sam']));
check('Fixed printer', workflow_reason(' Fixed printer ', 'Resolution note'));
rejects(fn() => workflow_reason(' ', 'Resolution note'));
rejects(fn() => workflow_reason(str_repeat('a', 256), 'Reopen reason'));
check('log', validate_attachment('error.log', 100, 'text/plain'));
check('png', validate_attachment('screen.png', 100, 'image/png'));
rejects(fn() => validate_attachment('shell.php', 100, 'text/plain'));
rejects(fn() => validate_attachment('screen.jpg', 100, 'text/plain'));
rejects(fn() => validate_attachment('../screen.png', 100, 'image/png'));
rejects(fn() => validate_attachment('huge.pdf', 5242881, 'application/pdf'));
echo "PASS: activity labels, required reasons and attachment validation\n";
check([], resolution_events([]));
$resolved = ['action_type' => 'Status Changed', 'new_value' => 'Resolved', 'full_name' => 'Technician'];
$note = ['action_type' => 'Resolution Note', 'new_value' => 'First fix'];
$closed = ['action_type' => 'Status Changed', 'new_value' => 'Closed', 'full_name' => 'Requester'];
check(['resolved' => $resolved, 'note' => $note, 'closed' => $closed], resolution_events([$resolved, $note, $closed]));
check(['resolved' => $resolved], resolution_events([$resolved, $note, $closed, ['action_type' => 'Ticket Reopened'], $resolved]));
check(['closed' => $closed], resolution_events([$closed]));
check(null, attachment_file_path(null));
check(null, attachment_file_path('../config/db.php'));
echo "PASS: incomplete legacy history, current resolution cycle and safe missing attachment metadata\n";
