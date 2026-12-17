<?php
require_once __DIR__ . '/../../includes/init.php';
require_login();
$uid = current_user_id();

$courses = q_all(
    'SELECT c.id, c.title, c.thumbnail, e.progress, e.enrolled_at, u.full_name AS teacher_name,
            (SELECT l.id FROM lessons l WHERE l.course_id = c.id
               AND l.id NOT IN (SELECT lesson_id FROM lesson_progress WHERE user_id = ? AND is_completed = 1)
             ORDER BY l.order_num, l.id LIMIT 1) AS next_lesson
     FROM enrollments e JOIN courses c ON c.id = e.course_id JOIN users u ON u.id = c.teacher_id
     WHERE e.user_id = ? ORDER BY e.enrolled_at DESC', [$uid, $uid]
);
$attempts = q_all(
    "SELECT qa.id, qa.score, qa.status, qa.finished_at, q.title, q.total_score, c.title AS course_title
     FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id JOIN courses c ON c.id = q.course_id
     WHERE qa.user_id = ? AND qa.status <> 'in_progress' ORDER BY qa.finished_at DESC LIMIT 10", [$uid]
);
$stats = [
    'Khóa đang học'  => count($courses),
    'Đã hoàn thành'  => count(array_filter($courses, fn($c) => $c['progress'] >= 100)),
    'Bài đã học'     => (int) q_val('SELECT COUNT(*) FROM lesson_progress WHERE user_id = ? AND is_completed = 1', [$uid]),
    'Bài kiểm tra'   => (int) q_val("SELECT COUNT(*) FROM quiz_attempts WHERE user_id = ? AND status <> 'in_progress'", [$uid]),
];

$st = streak_info($uid); $pts = total_points($uid); $rank = my_rank($uid, 'all'); $badgeN = count(user_badge_codes($uid));
$soon = array_values(array_filter(upcoming_events(time() - 3600, time() + 14 * 86400), fn($e) => !($e['kind'] !== 'live' && $e['done'])));
$pageTitle = 'Học viên';
require BASE_PATH . '/includes/header.php';
?>
<h3 class="mb-3">Xin chào, <?= e($_SESSION['name']) ?> 👋</h3>
<div class="row g-3 mb-4">
    <?php foreach ($stats as $label => $val): ?>
        <div class="col-6 col-md-3"><div class="card card-body text-center shadow-sm"><div class="fs-3 fw-bold text-primary"><?= $val ?></div><small class="text-muted"><?= $label ?></small></div></div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><a class="text-decoration-none text-body" href="<?= url('learn/achievements.php') ?>"><div class="card card-body shadow-sm flex-row align-items-center gap-3">
        <span class="fs-1"><?= $st['today'] ? '🔥' : '💤' ?></span><div><div class="fs-4 fw-bold"><?= $st['current'] ?> ngày liên tiếp</div>
        <small class="text-muted"><?= $st['today'] ? 'Hôm nay bạn đã học — giữ vững nhé!' : ($st['current'] ? 'Học hôm nay để giữ chuỗi!' : 'Bắt đầu chuỗi học của bạn!') ?></small></div></div></a></div>
    <div class="col-md-4"><a class="text-decoration-none text-body" href="<?= url('learn/leaderboard.php') ?>"><div class="card card-body shadow-sm flex-row align-items-center gap-3">
        <span class="fs-1">⭐</span><div><div class="fs-4 fw-bold"><?= $pts ?> điểm</div><small class="text-muted"><?= $rank ? 'Hạng #' . $rank['rank'] . ' — xem bảng xếp hạng' : 'Hoàn thành bài học để có điểm' ?></small></div></div></a></div>
    <div class="col-md-4"><a class="text-decoration-none text-body" href="<?= url('learn/achievements.php') ?>"><div class="card card-body shadow-sm flex-row align-items-center gap-3">
        <span class="fs-1">🏅</span><div><div class="fs-4 fw-bold"><?= $badgeN ?>/<?= count(BADGES) ?> huy hiệu</div><small class="text-muted">Xem huy hiệu &amp; chứng chỉ của bạn</small></div></div></a></div>
</div>

<?php if ($soon): ?>
    <h5><i class="bi bi-calendar-event"></i> Sắp tới <a class="small ms-2" href="<?= url('learn/schedule.php') ?>">Xem lịch</a></h5>
    <div class="list-group mb-4 shadow-sm"><?php foreach (array_slice($soon, 0, 4) as $e) echo event_html($e); ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <h5>Khóa học của tôi</h5>
        <?php foreach ($courses as $c): ?>
            <div class="card mb-2 shadow-sm"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div><a class="fw-semibold" href="<?= url('learn/courses/view.php?id=' . $c['id']) ?>"><?= e($c['title']) ?></a>
                        <div class="small text-muted"><?= e($c['teacher_name']) ?></div></div>
                    <?php if ($c['next_lesson']): ?>
                        <a class="btn btn-sm btn-primary" href="<?= url('learn/courses/lesson.php?id=' . $c['next_lesson']) ?>">Học tiếp</a>
                    <?php else: ?><span class="badge bg-success">Hoàn thành</span><?php endif; ?>
                </div>
                <div class="progress mt-2" style="height:8px"><div class="progress-bar" style="width:<?= (int) $c['progress'] ?>%"></div></div>
                <small class="text-muted"><?= (int) $c['progress'] ?>%</small>
            </div></div>
        <?php endforeach; ?>
        <?php if (!$courses): ?><p class="text-muted"><?php if (setting_on('allow_self_enroll')): ?>Bạn chưa ghi danh khóa nào. <a href="<?= url('learn/courses/index.php') ?>">Khám phá khóa học</a><?php else: ?>Bạn chưa được thêm vào khóa học nào. Khi giảng viên/quản trị thêm bạn vào khóa học, khóa học sẽ hiển thị tại đây.<?php endif; ?></p><?php endif; ?>
    </div>
    <div class="col-lg-5">
        <h5>Lịch sử kiểm tra</h5>
        <ul class="list-group">
            <?php foreach ($attempts as $a): ?>
                <a class="list-group-item list-group-item-action" href="<?= url('learn/quiz/result.php?attempt_id=' . $a['id']) ?>">
                    <div class="d-flex justify-content-between"><span><?= e($a['title']) ?></span>
                        <strong><?= (float) $a['score'] ?>/<?= (float) $a['total_score'] ?></strong></div>
                    <small class="text-muted"><?= e($a['course_title']) ?> · <?= time_ago($a['finished_at']) ?>
                        <?= $a['status'] === 'submitted' ? '· <span class="text-warning">chờ chấm</span>' : '' ?></small>
                </a>
            <?php endforeach; ?>
            <?php if (!$attempts): ?><li class="list-group-item text-muted">Chưa làm bài kiểm tra nào.</li><?php endif; ?>
        </ul>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
