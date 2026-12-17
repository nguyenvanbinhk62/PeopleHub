<?php
require_once __DIR__ . '/../includes/init.php';
require_permission('dashboard.student');
$uid = current_user_id();

// Bù chứng chỉ cho các khóa đã hoàn thành trước khi có tính năng này
foreach (q_all('SELECT course_id FROM enrollments WHERE user_id = ? AND progress >= 100', [$uid]) as $r) check_course_completion($uid, (int) $r['course_id']);

$certs = q_all('SELECT ce.*, c.title, t.full_name AS teacher_name FROM certificates ce JOIN courses c ON c.id = ce.course_id JOIN users t ON t.id = c.teacher_id
                WHERE ce.user_id = ? ORDER BY ce.issued_at DESC', [$uid]);
$pageTitle = 'Chứng chỉ của tôi';
require BASE_PATH . '/includes/header.php';
?>
<h3 class="mb-3"><i class="bi bi-patch-check-fill text-warning"></i> Chứng chỉ của tôi</h3>
<div class="row g-3">
    <?php foreach ($certs as $c): ?>
        <div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100 border-warning"><div class="card-body">
            <div class="d-flex align-items-start gap-3">
                <i class="bi bi-award-fill text-warning" style="font-size:2.6rem"></i>
                <div>
                    <h5 class="mb-1"><?= e($c['title']) ?></h5>
                    <div class="small text-muted">GV: <?= e($c['teacher_name']) ?> · cấp ngày <?= date('d/m/Y', strtotime($c['issued_at'])) ?></div>
                    <div class="mt-1">Mã xác thực: <code><?= e($c['code']) ?></code></div>
                </div>
            </div>
            <div class="mt-3 d-flex gap-2 flex-wrap">
                <a class="btn btn-primary btn-sm" href="<?= url('learn/certificate.php?id=' . $c['id'] . '&download=1') ?>"><i class="bi bi-download"></i> Tải PDF</a>
                <a class="btn btn-outline-secondary btn-sm" target="_blank" href="<?= url('learn/certificate.php?id=' . $c['id']) ?>"><i class="bi bi-eye"></i> Xem</a>
                <a class="btn btn-outline-success btn-sm" target="_blank" href="<?= url('learn/verify.php?code=' . $c['code']) ?>"><i class="bi bi-shield-check"></i> Xác thực</a>
            </div>
        </div></div></div>
    <?php endforeach; ?>
</div>
<?php if (!$certs): ?><div class="alert alert-info">Bạn chưa có chứng chỉ nào. Hoàn thành 100% bài học của một khóa học để nhận chứng chỉ (PDF kèm mã xác thực).</div><?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
