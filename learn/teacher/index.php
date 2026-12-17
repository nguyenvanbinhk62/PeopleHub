<?php
require_once __DIR__ . '/../../includes/init.php';
require_role('teacher', 'admin');

// Admin thấy tất cả, giảng viên chỉ thấy khóa của mình
$where  = has_role('admin') ? '1=1' : 'c.teacher_id = ?';
$params = has_role('admin') ? [] : [current_user_id()];

$courses = q_all(
    "SELECT c.*, u.full_name AS teacher_name,
            (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
            (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS student_count,
            (SELECT ROUND(AVG(progress)) FROM enrollments e WHERE e.course_id = c.id) AS avg_progress
     FROM courses c JOIN users u ON u.id = c.teacher_id WHERE $where ORDER BY c.created_at DESC", $params
);

// Bài tự luận chờ chấm
$pending = q_all(
    "SELECT qa.id, qa.finished_at, q.title AS quiz_title, q.id AS quiz_id, u.full_name
     FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id JOIN courses c ON c.id = q.course_id JOIN users u ON u.id = qa.user_id
     WHERE qa.status = 'submitted' AND $where ORDER BY qa.finished_at LIMIT 10", $params
);

$pageTitle = 'Giảng viên';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="mb-0">Khóa học của tôi</h3>
    <div class="d-flex gap-2">
        <a href="<?= url('learn/teacher/student_io.php') ?>" class="btn btn-outline-warning"><i class="bi bi-arrow-left-right"></i> Import / Export học viên</a>
        <a href="<?= url('learn/reports/index.php') ?>" class="btn btn-outline-success"><i class="bi bi-graph-up-arrow"></i> Báo cáo &amp; xuất Excel/PDF</a>
        <a href="<?= url('learn/teacher/course_form.php') ?>" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Tạo khóa học</a>
    </div>
</div>

<?php if ($pending): ?>
    <div class="alert alert-warning">
        <strong><?= count($pending) ?> bài làm chờ chấm tự luận:</strong>
        <?php foreach ($pending as $p): ?>
            <a class="d-block" href="<?= url('learn/teacher/grade.php?attempt_id=' . $p['id']) ?>"><?= e($p['full_name']) ?> — <?= e($p['quiz_title']) ?> (<?= time_ago($p['finished_at']) ?>)</a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="table-responsive">
<table class="table table-hover align-middle bg-white">
    <thead><tr><th>Khóa học</th><?php if (has_role('admin')): ?><th>Giảng viên</th><?php endif; ?><th>Trạng thái</th><th>Bài học</th><th>Học viên</th><th>Tiến độ TB</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($courses as $c): ?>
        <tr>
            <td><a href="<?= url('learn/courses/view.php?id=' . $c['id']) ?>"><?= e($c['title']) ?></a></td>
            <?php if (has_role('admin')): ?><td><?= e($c['teacher_name']) ?></td><?php endif; ?>
            <td><span class="badge bg-<?= $c['status'] === 'published' ? 'success' : 'secondary' ?>"><?= $c['status'] === 'published' ? 'Đã xuất bản' : 'Nháp' ?></span></td>
            <td><?= (int) $c['lesson_count'] ?></td>
            <td><a href="<?= url('learn/teacher/students.php?course_id=' . $c['id']) ?>"><?= (int) $c['student_count'] ?></a></td>
            <td><?= (int) $c['avg_progress'] ?>%</td>
            <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-primary" href="<?= url('learn/teacher/lessons.php?course_id=' . $c['id']) ?>">Bài học & Quiz</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= url('learn/teacher/course_form.php?id=' . $c['id']) ?>">Sửa</a>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$courses): ?><tr><td colspan="7" class="text-muted text-center">Chưa có khóa học.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
