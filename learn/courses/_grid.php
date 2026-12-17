<?php /* Partial: hiển thị lưới khóa học. Cần biến $courses */ ?>
<div class="row g-3">
    <?php foreach ($courses as $c): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm course-card">
                <?php if ($c['thumbnail']): ?>
                    <img src="<?= e($c['thumbnail']) ?>" class="card-img-top" alt="">
                <?php else: ?>
                    <div class="card-img-top thumb-placeholder"><i class="bi bi-journal-code"></i></div>
                <?php endif; ?>
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title"><?= e($c['title']) ?></h5>
                    <p class="card-text text-muted small flex-grow-1"><?= e(mb_strimwidth((string) $c['description'], 0, 120, '…')) ?></p>
                    <div class="small text-muted mb-2">
                        <i class="bi bi-person"></i> <?= e($c['teacher_name']) ?> ·
                        <i class="bi bi-play-circle"></i> <?= (int) $c['lesson_count'] ?> bài ·
                        <i class="bi bi-people"></i> <?= (int) $c['student_count'] ?>
                    </div>
                    <a href="<?= url('learn/courses/view.php?id=' . $c['id']) ?>" class="btn btn-outline-primary btn-sm">Xem khóa học</a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$courses): ?><p class="text-muted"><?= !(has_role('admin', 'hr') || setting_on('allow_self_enroll')) ? 'Bạn chưa được thêm vào khóa học nào. Khi giảng viên/quản trị thêm bạn vào khóa học, khóa học sẽ hiển thị tại đây.' : 'Chưa có khóa học nào.' ?></p><?php endif; ?>
</div>
