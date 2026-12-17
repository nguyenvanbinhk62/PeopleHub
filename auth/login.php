<?php
require_once __DIR__ . '/../includes/init.php';

if (is_logged_in()) redirect('dashboard.php');

$error = null;
if (is_post()) {
    // Chống dò mật khẩu: đếm lần sai theo tài khoản + IP trong CSDL (xem login_is_throttled() trong includes/auth.php),
    // nên xóa cookie / mở phiên mới cũng không né được.
    $error = attempt_login(input('login'), $_POST['password'] ?? '');
    if ($error === null) {
        $to = safe_internal_path($_SESSION['redirect_after_login'] ?? null);     // chỉ chuyển hướng nội bộ (chống Open Redirect)
        unset($_SESSION['redirect_after_login']);
        if ($to) {
            header('Location: ' . $to);
            exit;
        }
        redirect('dashboard.php');
    }
}

$pageTitle = 'Đăng nhập';
require BASE_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="text-center mb-3"><i class="bi bi-people-fill text-primary" style="font-size:3rem"></i><h4 class="mt-1">Hệ thống quản lý nhân sự</h4></div>
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h3 class="mb-3">Đăng nhập</h3>
                <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
                <form method="post" autocomplete="on">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Tên đăng nhập hoặc email</label>
                        <input name="login" class="form-control" value="<?= e(input('login')) ?>" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mật khẩu</label>
                        <input type="password" name="password" class="form-control" required maxlength="1024" autocomplete="current-password">
                    </div>
                    <button class="btn btn-primary w-100">Đăng nhập</button>
                </form>
                <p class="small text-muted mt-3 mb-0">Quên mật khẩu? Liên hệ bộ phận Nhân sự / quản trị viên để được đặt lại.</p>
            </div>
        </div>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
