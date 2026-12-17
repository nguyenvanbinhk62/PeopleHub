<?php
require_once __DIR__ . '/includes/init.php';
require_login();
$uid = current_user_id();

// Bấm vào 1 thông báo: đánh dấu đã đọc rồi chuyển hướng
if ($id = input_int('open')) {
    $n = q_one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, $uid]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$id]);
        $link = (string) $n['link'];
        if ($link !== '' && !preg_match('~^(/|[a-z][a-z0-9+.-]*:)~i', $link)) $link = url($link);   // link tương đối -> thêm BASE_URL
        if ($safe = safe_internal_path($link)) { header('Location: ' . $safe); exit; }                // chặn Open Redirect
    }
    redirect('notifications.php');
}
if (is_post()) {
    $a = input('action');
    if ($a === 'read_all') q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
    if ($a === 'delete')   q('DELETE FROM notifications WHERE id = ? AND user_id = ?', [input_int('id'), $uid]);
    if ($a === 'clear')    q('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$uid]);
    redirect('notifications.php' . (input('filter') === 'unread' ? '?filter=unread' : ''));
}

$filter = input('filter') === 'unread' ? 'unread' : 'all';
$items = q_all('SELECT * FROM notifications WHERE user_id = ? ' . ($filter === 'unread' ? 'AND is_read = 0 ' : '') . 'ORDER BY id DESC LIMIT 100', [$uid]);
$unread = (int) q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);

$pageTitle = 'Thông báo';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h3 class="mb-0"><i class="bi bi-bell-fill"></i> Thông báo <?php if ($unread): ?><span class="badge bg-danger"><?= $unread ?></span><?php endif; ?></h3>
    <div class="d-flex gap-2">
        <ul class="nav nav-pills">
            <li class="nav-item"><a class="nav-link py-1 <?= $filter === 'all' ? 'active' : '' ?>" href="<?= url('notifications.php') ?>">Tất cả</a></li>
            <li class="nav-item"><a class="nav-link py-1 <?= $filter === 'unread' ? 'active' : '' ?>" href="<?= url('notifications.php?filter=unread') ?>">Chưa đọc</a></li>
        </ul>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-sm btn-outline-secondary">Đánh dấu tất cả đã đọc</button></form>
        <form method="post" onsubmit="return confirm('Xóa tất cả thông báo đã đọc?')"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn btn-sm btn-outline-danger">Xóa đã đọc</button></form>
    </div>
</div>
<div class="list-group shadow-sm">
    <?php foreach ($items as $n): [$icon, $color] = notif_meta($n['type'] ?? 'info'); ?>
        <div class="list-group-item d-flex align-items-center gap-3 <?= $n['is_read'] ? '' : 'list-group-item-primary' ?>">
            <i class="bi <?= $icon ?> <?= $color ?> fs-4"></i>
            <a href="<?= url('notifications.php?open=' . $n['id']) ?>" class="flex-grow-1 text-decoration-none text-body <?= $n['is_read'] ? '' : 'fw-semibold' ?>">
                <?= e($n['title']) ?><div class="small text-muted fw-normal"><?= time_ago($n['created_at']) ?></div>
            </a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $n['id'] ?>"><input type="hidden" name="filter" value="<?= $filter ?>">
                <button class="btn btn-sm btn-link text-secondary" title="Xóa"><i class="bi bi-x-lg"></i></button></form>
        </div>
    <?php endforeach; ?>
    <?php if (!$items): ?><div class="list-group-item text-center text-muted py-5"><i class="bi bi-bell-slash fs-1 d-block mb-2"></i>Không có thông báo.</div><?php endif; ?>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
