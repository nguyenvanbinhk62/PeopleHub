<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');

$course = course_or_deny(input_int('course_id'), true);
$cid = (int) $course['id'];

if (is_post() && input('action') === 'remove') {
    q('DELETE FROM enrollments WHERE course_id = ? AND user_id = ?', [$cid, input_int('user_id')]);
    q('DELETE cm FROM chat_members cm JOIN chat_rooms r ON r.id = cm.room_id WHERE r.course_id = ? AND cm.user_id = ?', [$cid, input_int('user_id')]);
    flash('success', 'Đã xóa học viên khỏi khóa học.');
    redirect('learn/teacher/students.php?course_id=' . $cid);
}

$students = q_all(
    "SELECT u.id, u.employee_code, u.full_name, u.email, e.enrolled_at, e.progress,
            (SELECT ROUND(AVG(qa.score),2) FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id
             WHERE qa.user_id = u.id AND q.course_id = e.course_id AND qa.status = 'graded') AS avg_score
     FROM enrollments e JOIN users u ON u.id = e.user_id WHERE e.course_id = ? ORDER BY u.full_name", [$cid]
);

$pageTitle = 'Học viên: ' . $course['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/teacher/lessons.php?course_id=' . $cid) ?>">&larr; <?= e($course['title']) ?></a></nav>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <h3 class="mb-0">Học viên (<?= count($students) ?>)</h3>
    <div class="btn-group">
        <a class="btn btn-sm btn-warning" href="<?= url('learn/teacher/student_io.php?course_id=' . $cid) ?>"><i class="bi bi-arrow-left-right"></i> Import / Export danh sách</a>
        <a class="btn btn-sm btn-success" href="<?= url('learn/reports/export.php?format=xlsx&course_id=' . $cid) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
        <a class="btn btn-sm btn-danger" href="<?= url('learn/reports/export.php?format=pdf&course_id=' . $cid) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
        <a class="btn btn-sm btn-outline-primary" href="<?= url('learn/reports/index.php?course_id=' . $cid) ?>"><i class="bi bi-graph-up-arrow"></i> Dashboard</a>
    </div>
</div>
<table class="table bg-white align-middle">
    <thead><tr><th>Mã NV</th><th>Họ tên</th><th>Email</th><th>Ghi danh</th><th style="width:200px">Tiến độ</th><th>Điểm quiz TB</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($students as $s): ?>
        <tr>
            <td><?= e($s['employee_code']) ?></td>
            <td><?= e($s['full_name']) ?></td>
            <td><?= e($s['email']) ?></td>
            <td><?= e(date('d/m/Y', strtotime($s['enrolled_at']))) ?></td>
            <td><div class="progress"><div class="progress-bar" style="width:<?= (int) $s['progress'] ?>%"><?= (int) $s['progress'] ?>%</div></div></td>
            <td><?= $s['avg_score'] ?? '—' ?></td>
            <td>
                <form method="post" onsubmit="return confirm('Xóa học viên khỏi khóa học?')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="<?= $s['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger">Xóa</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php require BASE_PATH . '/includes/footer.php'; ?>
