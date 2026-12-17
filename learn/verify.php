<?php
/** Trang công khai: kiểm tra mã xác thực chứng chỉ (không cần đăng nhập) */
require_once __DIR__ . '/../includes/init.php';

$code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', input('code')));
$cert = null;
if ($code !== '') {
    $cert = q_one('SELECT ce.*, u.full_name, c.title AS course_title, t.full_name AS teacher_name
                   FROM certificates ce JOIN users u ON u.id = ce.user_id JOIN courses c ON c.id = ce.course_id JOIN users t ON t.id = c.teacher_id
                   WHERE ce.code = ?', [$code]);
}
$pageTitle = 'Xác thực chứng chỉ';
require BASE_PATH . '/includes/header.php';
?>
<div class="mx-auto" style="max-width:640px">
    <h3 class="mb-3"><i class="bi bi-patch-check"></i> Xác thực chứng chỉ</h3>
    <form method="get" class="input-group mb-4">
        <input name="code" class="form-control form-control-lg" placeholder="Nhập mã, ví dụ EL-A1B2C3-D4E5F6" value="<?= e($code) ?>" required>
        <button class="btn btn-primary">Kiểm tra</button>
    </form>
    <?php if ($code !== '' && $cert): ?>
        <div class="card border-success shadow-sm"><div class="card-body">
            <div class="text-success fs-5 mb-3"><i class="bi bi-check-circle-fill"></i> Chứng chỉ hợp lệ</div>
            <dl class="row mb-0">
                <dt class="col-sm-4">Mã xác thực</dt><dd class="col-sm-8"><code><?= e($cert['code']) ?></code></dd>
                <dt class="col-sm-4">Người nhận</dt><dd class="col-sm-8"><?= e($cert['full_name']) ?></dd>
                <dt class="col-sm-4">Khóa học</dt><dd class="col-sm-8"><?= e($cert['course_title']) ?></dd>
                <dt class="col-sm-4">Giảng viên</dt><dd class="col-sm-8"><?= e($cert['teacher_name']) ?></dd>
                <dt class="col-sm-4">Ngày cấp</dt><dd class="col-sm-8"><?= date('d/m/Y', strtotime($cert['issued_at'])) ?></dd>
            </dl>
        </div></div>
    <?php elseif ($code !== ''): ?>
        <div class="alert alert-danger"><i class="bi bi-x-circle-fill"></i> Không tìm thấy chứng chỉ nào với mã <code><?= e($code) ?></code>. Hãy kiểm tra lại mã.</div>
    <?php endif; ?>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
