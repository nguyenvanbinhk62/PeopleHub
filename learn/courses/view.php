<?php
require_once __DIR__ . '/../../includes/init.php';

$id = input_int('id');
$course = q_one('SELECT c.*, u.full_name AS teacher_name FROM courses c JOIN users u ON u.id = c.teacher_id WHERE c.id = ?', [$id]);
if (!$course || ($course['status'] !== 'published' && !can_manage_course($course))) {
    deny('Không tìm thấy khóa học.');
}

// Học viên chỉ xem được khóa đã được thêm vào, trừ khi quản trị viên bật "cho phép tự ghi danh" (admin/settings.php)
if (!can_access_course($course) && !setting_on('allow_self_enroll')) {
    deny('Bạn chưa được thêm vào khóa học này (không có trong danh sách học viên).');
}

// Tự ghi danh (chỉ khi được bật)
if (is_post() && input('action') === 'enroll') {
    require_permission('course.enroll');
    if (!setting_on('allow_self_enroll')) deny('Chức năng tự ghi danh đang tắt. Hãy liên hệ giảng viên / quản trị viên.');
    q('INSERT IGNORE INTO enrollments (user_id, course_id) VALUES (?, ?)', [current_user_id(), $id]);
    add_to_course_chat($id, current_user_id());
    notify((int) $course['teacher_id'], $_SESSION['name'] . ' đã ghi danh khóa "' . $course['title'] . '"', url('learn/teacher/students.php?course_id=' . $id), 'course');
    flash('success', 'Ghi danh thành công!');
    redirect('learn/courses/view.php?id=' . $id);
}

$lessons  = q_all('SELECT * FROM lessons WHERE course_id = ? ORDER BY order_num, id', [$id]);
// Bài thi: người quản lý thấy hết; người học chỉ thấy bài thi chưa giới hạn riêng hoặc mình có trong danh sách
if (can_manage_course($course)) {
    $quizzes = q_all('SELECT * FROM quizzes WHERE course_id = ? ORDER BY id', [$id]);
} else {
    [$audSql, $audP] = quiz_audience_sql('q', current_user_id());
    $quizzes = q_all("SELECT q.* FROM quizzes q WHERE q.course_id = ? AND $audSql ORDER BY q.id", array_merge([$id], $audP));
}
$canAccess = is_logged_in() && can_access_course($course);
$enrolled  = is_logged_in() && is_enrolled($id);
$completed = [];
if ($enrolled) {
    $completed = array_column(q_all(
        'SELECT lp.lesson_id FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id
         WHERE lp.user_id = ? AND l.course_id = ? AND lp.is_completed = 1', [current_user_id(), $id]
    ), 'lesson_id');
    $progress = (int) q_val('SELECT progress FROM enrollments WHERE user_id = ? AND course_id = ?', [current_user_id(), $id]);
}

$pageTitle = $course['title'];
require BASE_PATH . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-8">
        <h2><?= e($course['title']) ?></h2>
        <p class="text-muted"><i class="bi bi-person"></i> Giảng viên: <?= e($course['teacher_name']) ?></p>
        <p><?= nl2br(e($course['description'])) ?></p>

        <h5 class="mt-4">Nội dung khóa học (<?= count($lessons) ?> bài)</h5>
        <div class="list-group mb-4">
            <?php foreach ($lessons as $i => $l): ?>
                <?php $done = in_array($l['id'], $completed); ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between <?= $canAccess ? '' : 'disabled' ?>"
                   href="<?= $canAccess ? url('learn/courses/lesson.php?id=' . $l['id']) : '#' ?>">
                    <span>
                        <i class="bi <?= $done ? 'bi-check-circle-fill text-success' : 'bi-play-circle' ?>"></i>
                        <?= $i + 1 ?>. <?= e($l['title']) ?>
                    </span>
                    <small class="text-muted"><?= (int) $l['duration'] ?> phút</small>
                </a>
            <?php endforeach; ?>
        </div>

        <?php $lives = $canAccess ? q_all('SELECT * FROM live_sessions WHERE course_id = ? AND end_at >= ? ORDER BY start_at LIMIT 3', [$id, date('Y-m-d H:i:s')]) : []; ?>
        <?php if ($lives): ?>
            <h5><i class="bi bi-camera-video"></i> Lớp trực tuyến sắp tới</h5>
            <div class="list-group mb-4">
                <?php foreach ($lives as $l) echo event_html(['kind' => 'live', 'id' => (int) $l['id'], 'title' => $l['title'], 'course' => '', 'course_id' => $id,
                    'start' => strtotime($l['start_at']), 'end' => strtotime($l['end_at']), 'platform' => $l['platform'], 'join' => live_join_url($l), 'desc' => (string) $l['description'], 'done' => false]); ?>
            </div>
        <?php endif; ?>

        <?php if ($quizzes): ?>
            <h5>Bài kiểm tra</h5>
            <div class="list-group mb-4">
                <?php foreach ($quizzes as $qz):
                    $qzUsed = ($enrolled && !can_manage_course($course)) ? quiz_attempts_done((int) $qz['id']) : 0;
                    $qzLocked = $qzUsed >= quiz_max_attempts($qz);     // đã hết lượt -> chỉ xem lịch sử
                    $qzHref = !$enrolled ? '#' : ($qzLocked ? url('learn/quiz/history.php?quiz_id=' . $qz['id']) : url('learn/quiz/take.php?id=' . $qz['id'])); ?>
                    <a class="list-group-item list-group-item-action d-flex justify-content-between <?= $enrolled ? '' : 'disabled' ?>"
                       href="<?= $qzHref ?>">
                        <span><i class="bi bi-patch-question"></i> <?= e($qz['title']) ?>
                            <?php if ($qzLocked): ?><span class="badge bg-success ms-1">Đã làm</span><?php elseif ($qzUsed > 0): ?><span class="badge bg-info ms-1">Còn <?= quiz_max_attempts($qz) - $qzUsed ?> lần thi lại</span><?php endif; ?></span>
                        <small class="text-muted"><?= $qz['time_limit'] ? (int) $qz['time_limit'] . ' phút' : 'Không giới hạn' ?> · <?= (float) $qz['total_score'] ?> điểm<?php if ($qz['due_at']): $ov = strtotime($qz['due_at']) < time(); ?> · <span class="<?= $ov ? 'text-danger fw-semibold' : 'text-warning' ?>"><i class="bi bi-alarm"></i> Hạn <?= date('H:i d/m', strtotime($qz['due_at'])) ?><?= $ov ? ' (quá hạn)' : '' ?></span><?php endif; ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm sticky-top" style="top:1rem">
            <div class="card-body">
                <?php if (!is_logged_in()): ?>
                    <a href="<?= url('auth/login.php') ?>" class="btn btn-primary w-100"><?= setting_on('allow_self_enroll') ? 'Đăng nhập để ghi danh' : 'Đăng nhập' ?></a>
                <?php elseif ($enrolled): ?>
                    <p class="mb-1">Tiến độ của bạn</p>
                    <div class="progress mb-3" style="height:20px">
                        <div class="progress-bar" style="width: <?= $progress ?>%"><?= $progress ?>%</div>
                    </div>
                    <?php if ($lessons): ?>
                        <a href="<?= url('learn/courses/lesson.php?id=' . $lessons[0]['id']) ?>" class="btn btn-success w-100 mb-2">Vào học</a>
                    <?php endif; ?>
                    <?php if ($progress >= 100 && $lessons): ?>
                        <a href="<?= url('learn/certificate.php?course_id=' . $id) ?>" class="btn btn-warning w-100 mb-2"><i class="bi bi-patch-check-fill"></i> Tải chứng chỉ (PDF)</a>
                    <?php endif; ?>
                <?php elseif (can('course.enroll') && setting_on('allow_self_enroll')): ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="enroll">
                        <button class="btn btn-primary w-100 mb-2">Ghi danh miễn phí</button>
                    </form>
                <?php endif; ?>

                <?php if ($canAccess): ?>
                    <a href="<?= url('learn/forum/index.php?course_id=' . $id) ?>" class="btn btn-outline-secondary w-100 mb-2"><i class="bi bi-chat-square-text"></i> Diễn đàn</a>
                    <a href="<?= url('learn/chat/index.php?course_id=' . $id) ?>" class="btn btn-outline-secondary w-100 mb-2"><i class="bi bi-chat-dots"></i> Chat lớp</a>
                <?php endif; ?>
                <?php if (can_manage_course($course)): ?>
                    <a href="<?= url('learn/teacher/lessons.php?course_id=' . $id) ?>" class="btn btn-warning w-100 mb-2"><i class="bi bi-gear"></i> Quản lý khóa học</a>
                    <a href="<?= url('learn/teacher/live.php?course_id=' . $id) ?>" class="btn btn-outline-success w-100"><i class="bi bi-camera-video"></i> Lớp trực tuyến</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
