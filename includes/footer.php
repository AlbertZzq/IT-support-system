<?php if (current_user()): ?>
                <?php if ($currentPath === $dashboardPath): ?>
                    <p class="muted">Kept in Ticket Library: <a href="<?= e(portal_url('ticket_library.php',['view'=>'completed'])) ?>">tickets completed over 7 days ago</a> and <a href="<?= e(portal_url('ticket_library.php',['view'=>'old_due'])) ?>">tickets due over a year ago</a>.</p>
                    <form hidden id="ticket-row-menu" method="post" action="<?= e(portal_url('ticket_library.php')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="source" value="queue">
                        <input type="hidden" name="ticket_id">
                        <button type="submit"></button>
                    </form>
                    <script defer src="<?= BASE_URL ?>/assets/ticket-row-menu.js"></script>
                <?php endif; ?>
            </main>
        </section>
    </div>
<?php else: ?>
    </main>
    <footer class="site-footer"></footer>
<?php endif; ?>
<script src="<?= BASE_URL ?>/assets/script.js?v=english-picker"></script>
</body>
</html>
