<?php
/**
 * TÀI KHOẢN: Hồ sơ & ảnh đại diện · Đổi mật khẩu · Nhật ký hoạt động của chính mình
 */
require_once __DIR__ . '/includes/init.php';
require_login();
$user = q_one('SELECT * FROM users WHERE id = ?', [current_user_id()]);
$tab = in_array(input('tab'), ['profile', 'password', 'log'], true) ? input('tab') : 'profile';

if (is_post()) {
    $action = input('action');

    if ($action === 'password') {
        $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $conf = $_POST['confirm'] ?? '';
        if (!password_verify($cur, $user['password'])) {
            flash('danger', 'Mật khẩu hiện tại không đúng.');
        } elseif ($pwErr = password_policy_error($new, $user['username'])) {
            flash('danger', $pwErr);
        } elseif ($new !== $conf) {
            flash('danger', 'Mật khẩu nhập lại không khớp.');
        } elseif ($new === $cur) {
            flash('danger', 'Mật khẩu mới phải khác mật khẩu hiện tại.');
        } else {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            q('UPDATE users SET password = ?, must_change_pw = 0 WHERE id = ?', [$newHash, $user['id']]);
            $_SESSION['pw_sig'] = password_sig($newHash);        // phiên hiện tại giữ lại; MỌI phiên khác của tài khoản này bị đăng xuất
            session_regenerate_id(true);
            log_activity('password_change', 'Tự đổi mật khẩu');
            flash('success', 'Đã đổi mật khẩu.');
        }
        redirect('profile.php?tab=password');
    }

    // ----- Hồ sơ + ảnh đại diện -----
    try {
        $name = input('full_name');
        if ($name === '') $name = $user['full_name'];
        $avatar = $user['avatar'];
        $changes = [];
        if (input('remove_avatar') === '1' && $avatar) {
            delete_avatar_file($avatar);
            $avatar = null;
            $changes[] = 'avatar_remove';
        }
        $new = save_avatar('avatar');
        if ($new) {
            delete_avatar_file($user['avatar']);
            $avatar = $new;
            $changes[] = 'avatar';
        }
        q('UPDATE users SET full_name = ?, avatar = ? WHERE id = ?', [mb_substr($name, 0, 120), $avatar, $user['id']]);
        $_SESSION['name'] = mb_substr($name, 0, 120);
        if (in_array('avatar', $changes, true))        log_activity('avatar_update', 'Đổi ảnh đại diện');
        elseif (in_array('avatar_remove', $changes, true)) log_activity('avatar_update', 'Xóa ảnh đại diện (dùng ảnh mặc định)');
        if ($name !== $user['full_name'])              log_activity('profile_update', 'Đổi họ tên: ' . $user['full_name'] . ' → ' . $name);
        flash('success', 'Đã cập nhật hồ sơ.');
    } catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());
    }
    redirect('profile.php');
}

/* ----- Nhật ký của chính mình (có phân trang + lọc loại hành động) ----- */
$logs = []; $logTotal = 0; $page = max(1, input_int('page', 1)); $per = 15;
$act = input('act');
if ($tab === 'log') {
    $where = 'user_id = ?'; $params = [$user['id']];
    if ($act !== '' && isset(LOG_ACTIONS[$act])) { $where .= ' AND action = ?'; $params[] = $act; }
    $logTotal = (int) q_val("SELECT COUNT(*) FROM activity_logs WHERE $where", $params);
    $page = min($page, max(1, (int) ceil($logTotal / $per)));
    $logs = q_all("SELECT * FROM activity_logs WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
}
$pages = max(1, (int) ceil($logTotal / $per));
$lastLogin = q_one("SELECT created_at, ip FROM activity_logs WHERE user_id = ? AND action = 'login' ORDER BY id DESC LIMIT 1 OFFSET 1", [$user['id']]);

$pageTitle = 'Tài khoản';
require BASE_PATH . '/includes/header.php';
$tabUrl = fn($t) => url('profile.php?tab=' . $t);
?>
<h3>Tài khoản của tôi</h3>
<ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab === 'profile' ? 'active' : '' ?>" href="<?= $tabUrl('profile') ?>"><i class="bi bi-person-circle"></i> Hồ sơ &amp; ảnh đại diện</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'password' ? 'active' : '' ?>" id="pw" href="<?= $tabUrl('password') ?>"><i class="bi bi-key"></i> Đổi mật khẩu</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'log' ? 'active' : '' ?>" href="<?= $tabUrl('log') ?>"><i class="bi bi-clock-history"></i> Nhật ký hoạt động</a></li>
</ul>

<?php if ($tab === 'profile'): ?>
<div class="row g-4">
    <div class="col-lg-7"><form method="post" enctype="multipart/form-data" class="card card-body shadow-sm">
        <?= csrf_field() ?>
        <div class="d-flex align-items-center gap-3 mb-3">
            <img id="avatarPreview" src="<?= avatar_url($user) ?>" class="rounded-circle border" width="96" height="96" style="object-fit:cover" alt="Ảnh đại diện">
            <div class="flex-grow-1">
                <label class="form-label mb-1">Ảnh đại diện</label>
                <input type="file" name="avatar" id="avatarInput" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control">
                <div class="form-text">JPG / PNG / GIF / WEBP, tối đa 2MB. Ảnh được tự cắt vuông.</div>
                <?php if (!empty($user['avatar'])): ?>
                    <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_avatar" value="1" id="rmAvatar"><label class="form-check-label small" for="rmAvatar">Xóa ảnh, dùng ảnh mặc định</label></div>
                <?php endif; ?>
            </div>
        </div>
        <label class="form-label">Họ tên</label><input name="full_name" class="form-control mb-2" value="<?= e($user['full_name']) ?>" maxlength="120" required>
        <div class="row g-2 mb-3">
            <div class="col-md-6"><label class="form-label">Tên đăng nhập</label><input class="form-control" value="<?= e($user['username']) ?>" disabled></div>
            <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" value="<?= e($user['email']) ?>" disabled></div>
        </div>
        <div><button class="btn btn-primary"><i class="bi bi-check-lg"></i> Lưu thay đổi</button></div>
    </form></div>
    <div class="col-lg-5"><div class="card card-body shadow-sm">
        <h6>Thông tin tài khoản</h6>
        <dl class="row mb-0 small">
            <dt class="col-5">Mã nhân viên</dt><dd class="col-7"><?= e($user['employee_code']) ?></dd>
            <dt class="col-5">Chức vụ</dt><dd class="col-7"><?= e(current_user()['position_name'] ?? '—') ?></dd>
            <dt class="col-5">Phòng ban</dt><dd class="col-7"><?= e(current_user()['department_name'] ?? '—') ?></dd>
            <dt class="col-5">Quyền hệ thống</dt><dd class="col-7"><?= role_label($user['role']) ?></dd>
            <dt class="col-5">Ngày tạo</dt><dd class="col-7"><?= date('d/m/Y', strtotime($user['created_at'])) ?></dd>
            <dt class="col-5">Đăng nhập trước đó</dt><dd class="col-7"><?= $lastLogin ? date('d/m/Y H:i', strtotime($lastLogin['created_at'])) . '<br><span class="text-muted">IP ' . e($lastLogin['ip']) . '</span>' : '—' ?></dd>
        </dl>
    </div></div>
</div>
<script>
document.getElementById('avatarInput').addEventListener('change', function () {
    const f = this.files[0];
    if (!f) return;
    if (f.size > 2 * 1024 * 1024) { alert('Ảnh tối đa 2MB.'); this.value = ''; return; }
    document.getElementById('avatarPreview').src = URL.createObjectURL(f);
});
</script>

<?php elseif ($tab === 'password'): ?>
<div class="row"><div class="col-lg-6">
    <?php if (!empty($user['must_change_pw'])): ?><div class="alert alert-warning">Mật khẩu của bạn vừa được đặt lại về mặc định. Hãy đổi sang mật khẩu riêng ngay.</div><?php endif; ?>
    <form method="post" class="card card-body shadow-sm">
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <h5>Đổi mật khẩu</h5>
        <label class="form-label">Mật khẩu hiện tại</label><input type="password" name="current" class="form-control mb-2" required autocomplete="current-password">
        <label class="form-label">Mật khẩu mới</label><input type="password" name="new" class="form-control mb-2" required minlength="8" autocomplete="new-password">
        <label class="form-label">Nhập lại mật khẩu mới</label><input type="password" name="confirm" class="form-control mb-3" required minlength="8" autocomplete="new-password">
        <div class="form-text mb-3">Tối thiểu 6 ký tự, khác mật khẩu hiện tại và khác mật khẩu mặc định.</div>
        <div><button class="btn btn-primary">Đổi mật khẩu</button></div>
    </form>
    <p class="small text-muted mt-3">Quên mật khẩu? Nhờ bộ phận Nhân sự / quản trị viên đặt lại — mật khẩu sẽ về mặc định <code><?= e(DEFAULT_PASSWORD) ?></code>.</p>
</div></div>

<?php else: ?>
<form method="get" class="d-flex gap-2 mb-3 flex-wrap"><input type="hidden" name="tab" value="log">
    <select name="act" class="form-select w-auto" onchange="this.form.submit()">
        <option value="">Tất cả hoạt động</option>
        <?php foreach (LOG_ACTIONS as $k => [$lb]): ?><option value="<?= $k ?>" <?= $act === $k ? 'selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?>
    </select>
    <span class="align-self-center text-muted small"><?= $logTotal ?> bản ghi</span>
</form>
<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Thời gian</th><th>Hoạt động</th><th>Chi tiết</th><th>IP</th><th>Thiết bị</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): [$lb, $col] = log_action_label($l['action']); ?>
        <tr><td class="text-nowrap"><?= date('d/m/Y H:i:s', strtotime($l['created_at'])) ?></td>
            <td><span class="badge bg-<?= $col ?>"><?= e($lb) ?></span></td>
            <td><?= e($l['description']) ?></td><td class="text-nowrap"><?= e($l['ip']) ?></td><td class="text-nowrap small"><?= e(ua_short($l['user_agent'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="5" class="text-center text-muted py-4">Chưa có hoạt động nào được ghi lại.</td></tr><?php endif; ?>
    </tbody></table></div></div>
<?php if ($pages > 1): ?>
    <nav class="mt-3"><ul class="pagination pagination-sm">
        <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('profile.php?' . http_build_query(['tab' => 'log', 'act' => $act, 'page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?>
    </ul></nav>
<?php endif; ?>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
