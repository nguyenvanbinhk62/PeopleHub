<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');

$course = course_or_deny(input_int('course_id'), true);
$cid = (int) $course['id'];

if (is_post()) {
    $action = input('action');
    if ($action === 'delete_lesson') {
        q('DELETE FROM lessons WHERE id = ? AND course_id = ?', [input_int('lesson_id'), $cid]);
        // cập nhật lại tiến độ của mọi học viên
        foreach (q_all('SELECT user_id FROM enrollments WHERE course_id = ?', [$cid]) as $en) {
            update_course_progress((int) $en['user_id'], $cid);
        }
        flash('success', 'Đã xóa bài học.');
    } elseif ($action === 'delete_quiz') {
        q('DELETE FROM quizzes WHERE id = ? AND course_id = ?', [input_int('quiz_id'), $cid]);
        flash('success', 'Đã xóa bài kiểm tra.');
    } elseif ($action === 'add_quiz') {
        $title = input('title');
        if ($title !== '') {
            q('INSERT INTO quizzes (course_id, title, time_limit, max_attempts, due_at, created_by) VALUES (?,?,?,?,?,?)',
              [$cid, $title, max(0, input_int('time_limit')), max(1, input_int('max_attempts', 1)), input('due_at') ? date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', input('due_at')))) : null, current_user_id()]);
            redirect('learn/teacher/questions.php?quiz_id=' . db()->lastInsertId());
        }
    }
    redirect('learn/teacher/lessons.php?course_id=' . $cid);
}

$lessons = q_all('SELECT * FROM lessons WHERE course_id = ? ORDER BY order_num, id', [$cid]);
$quizzes = q_all(
    'SELECT q.*, (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS qcount,
            (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = q.id AND status <> \'in_progress\') AS attempts,
            (SELECT COUNT(*) FROM quiz_audience WHERE quiz_id = q.id) AS aud
     FROM quizzes q WHERE course_id = ? ORDER BY id', [$cid]
);

$pageTitle = 'Quản lý: ' . $course['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/teacher/index.php') ?>">&larr; Khóa học của tôi</a></nav>
<?php if (input('new')): ?>
    <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-check-circle"></i> Đã tạo khóa học. Bước tiếp theo: <strong>import danh sách học viên</strong> (theo mã nhân viên) — chỉ người trong danh sách mới nhìn thấy khóa học.</span>
        <a class="btn btn-warning btn-sm" href="<?= url('learn/teacher/student_io.php?course_id=' . $cid) ?>"><i class="bi bi-upload"></i> Import danh sách học viên</a>
    </div>
<?php endif; ?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h3 class="mb-0"><?= e($course['title']) ?></h3>
    <div>
        <a class="btn btn-warning" href="<?= url('learn/teacher/student_io.php?course_id=' . $cid) ?>"><i class="bi bi-upload"></i> Import danh sách học viên</a>
        <a class="btn btn-outline-secondary" href="<?= url('learn/teacher/students.php?course_id=' . $cid) ?>"><i class="bi bi-people"></i> Học viên</a>
        <a class="btn btn-outline-secondary" href="<?= url('learn/courses/view.php?id=' . $cid) ?>"><i class="bi bi-eye"></i> Xem như học viên</a>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Bài học</strong>
        <a class="btn btn-sm btn-primary" href="<?= url('learn/teacher/lesson_form.php?course_id=' . $cid) ?>"><i class="bi bi-plus-lg"></i> Thêm bài học</a>
    </div>
    <ul class="list-group list-group-flush">
        <?php foreach ($lessons as $l): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center">
                <span><span class="badge bg-light text-dark me-2">#<?= (int) $l['order_num'] ?></span><?= e($l['title']) ?>
                    <?php if ($l['video_url']): ?><i class="bi bi-camera-video text-muted ms-1"></i><?php endif; ?>
                    <?php if ($l['file_url']): ?><i class="bi bi-paperclip text-muted"></i><?php endif; ?>
                </span>
                <span class="text-nowrap">
                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('learn/teacher/lesson_form.php?course_id=' . $cid . '&id=' . $l['id']) ?>">Sửa</a>
                    <form method="post" class="d-inline" onsubmit="return confirm('Xóa bài học này?')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_lesson"><input type="hidden" name="lesson_id" value="<?= $l['id'] ?>">
                        <button class="btn btn-sm btn-outline-danger">Xóa</button>
                    </form>
                </span>
            </li>
        <?php endforeach; ?>
        <?php if (!$lessons): ?><li class="list-group-item text-muted">Chưa có bài học.</li><?php endif; ?>
    </ul>
</div>

<div class="card shadow-sm">
    <div class="card-header"><strong>Bài kiểm tra</strong></div>
    <ul class="list-group list-group-flush">
        <?php foreach ($quizzes as $qz): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center">
                <span><?= e($qz['title']) ?> <small class="text-muted">— <?= (int) $qz['qcount'] ?> câu · <?= (float) $qz['total_score'] ?> điểm · <?= (int) $qz['attempts'] ?> lượt làm</small>
                    <?php if ((int) $qz['aud']): ?><span class="badge bg-warning text-dark"><i class="bi bi-lock"></i> <?= (int) $qz['aud'] ?> người được giao</span><?php endif; ?></span>
                <span class="text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= url('learn/teacher/questions.php?quiz_id=' . $qz['id']) ?>">Câu hỏi</a>
                    <a class="btn btn-sm btn-outline-warning" href="<?= url('learn/teacher/student_io.php?course_id=' . $cid . '&quiz_id=' . $qz['id']) ?>"><i class="bi bi-upload"></i> Import học viên</a>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('learn/teacher/grade.php?quiz_id=' . $qz['id']) ?>">Kết quả</a>
                    <form method="post" class="d-inline" onsubmit="return confirm('Xóa bài kiểm tra và toàn bộ kết quả?')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_quiz"><input type="hidden" name="quiz_id" value="<?= $qz['id'] ?>">
                        <button class="btn btn-sm btn-outline-danger">Xóa</button>
                    </form>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
    <div class="card-body border-top">
        <form method="post" class="row g-2">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_quiz">
            <div class="col-md-4"><input name="title" class="form-control" placeholder="Tên bài kiểm tra mới" required></div>
            <div class="col-md-2"><input type="number" name="time_limit" class="form-control" placeholder="Phút (0=∞)" min="0"></div>
            <div class="col-md-2"><input type="number" name="max_attempts" class="form-control" placeholder="Số lần làm (mặc định 1)" min="1" value="1" title="1 = chỉ làm 1 lần; 3 = được thi lại 2 lần"></div>
            <div class="col-md-2"><input type="datetime-local" name="due_at" class="form-control" title="Hạn nộp bài (để trống = không có hạn)"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Tạo quiz</button></div>
        </form>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
