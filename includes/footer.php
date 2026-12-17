</main>
<footer class="border-top py-3 mt-5 text-center text-muted small">
    <?= e(APP_FOOTER) ?>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= url('assets/js/app.js') ?>"></script>
<?php if (is_logged_in() && can('chat.use') && strpos($_SERVER['SCRIPT_NAME'], '/chat/') === false && strpos($_SERVER['SCRIPT_NAME'], '/learn/chat/') === false): ?>
    <a href="<?= url('learn/chat/index.php') ?>" id="chatFab" class="chat-fab" title="Tin nhắn"><i class="bi bi-chat-dots-fill"></i><span id="chatFabBadge" class="badge bg-danger rounded-pill d-none"></span></a>
    <script src="<?= url('assets/js/chat-fab.js') ?>"></script>
<?php endif; ?>
<?php if (is_logged_in()): ?><script src="<?= url('assets/js/notify.js') ?>"></script><?php endif; ?>
<?php if (!empty($extraScripts)) foreach ($extraScripts as $src): ?>
    <script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
