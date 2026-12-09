<?php
// Included by the library rows and the existing ticket detail workspace.
if ($ticket['queue_expired']) {
    echo '<small>Kept in Ticket Library under the queue retention rules.</small>';
    return;
}
?>
<form method="post" action="<?= e(portal_url('ticket_library.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="ticket_id" value="<?= (int)$ticket['ticket_id'] ?>">
    <button class="small secondary" name="action" value="<?= $archived ? 'restore' : 'archive' ?>"><?= $archived ? 'Restore to my queue' : 'Delete from my queue' ?></button>
</form>
