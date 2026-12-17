<?php
/**
 * - ?quiz_id=X   : danh sách lượt làm bài của quiz
 * - ?attempt_id=Y: chấm câu tự luận của 1 lượt làm
 */
require_once __DIR__ . '/../../includes/init.php';
require_permission('quiz.grade');

$attemptId = input_int('attempt_id');

if ($attemptId) {
    $attempt = q_one('SELECT qa.*, u.full_name, q.title AS quiz_title, q.course_id, q.total_score FROM quiz_attempts qa
                      JOIN users u ON u.id = qa.user_id JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.id = ?', [$attemptId]);
    if (!$attempt) deny('Không tìm thấy bài làm.');
    course_or_deny((int) $attempt['course_id'], true);
    if ((int) $attempt['user_id'] === current_user_id() && !is_admin()) deny('Bạn không thể tự chấm bài làm của chính mình.');

    if (is_post()) {
        foreach ($_POST['score'] ?? [] as $answerId => $score) {
            $max = (float) q_val('SELECT qs.score FROM answers a JOIN questions qs ON qs.id = a.question_id WHERE a.id = ? AND a.attempt_id = ?', [(int) $answerId, $attemptId]);
            q('UPDATE answers SET score = ?, feedback = ? WHERE id = ? AND attempt_id = ?',
              [min($max, max(0, (float) $score)), trim($_POST['feedback'][$answerId] ?? ''), (int) $answerId, $attemptId]);
        }
        $ungraded = (int) q_val('SELECT COUNT(*) FROM answers WHERE attempt_id = ? AND score IS NULL', [$attemptId]);
        $total    = (float) q_val('SELECT COALESCE(SUM(score),0) FROM answers WHERE attempt_id = ?', [$attemptId]);
        q('UPDATE quiz_attempts SET score = ?, status = ? WHERE id = ?', [$total, $ungraded ? 'submitted' : 'graded', $attemptId]);
        if (!$ungraded) notify((int) $attempt['user_id'], 'Bài "' . $attempt['quiz_title'] . '" đã được chấm: ' . $total . ' điểm', url('learn/quiz/result.php?attempt_id=' . $attemptId), 'quiz');
        if (!$ungraded) on_quiz_done((int) $attempt['user_id'], $attemptId);
        flash('success', 'Đã lưu điểm.');
        redirect('learn/teacher/grade.php?quiz_id=' . $attempt['quiz_id']);
    }

    $answers = q_all('SELECT a.*, qs.question_text, qs.type, qs.score AS max_score, o.option_text
                      FROM questions qs LEFT JOIN answers a ON a.question_id = qs.id AND a.attempt_id = ?
                      LEFT JOIN options o ON o.id = a.selected_option_id
                      WHERE qs.quiz_id = ? ORDER BY qs.order_num, qs.id', [$attemptId, $attempt['quiz_id']]);

    $pageTitle = 'Chấm bài';
    require BASE_PATH . '/includes/header.php';
    ?>
    <nav class="mb-2"><a href="<?= url('learn/teacher/grade.php?quiz_id=' . $attempt['quiz_id']) ?>">&larr; Danh sách bài làm</a></nav>
    <h3>Chấm bài: <?= e($attempt['full_name']) ?> — <?= e($attempt['quiz_title']) ?></h3>
    <form method="post">
        <?= csrf_field() ?>
        <?php foreach ($answers as $i => $a): ?>
            <div class="card mb-2"><div class="card-body">
                <strong>Câu <?= $i + 1 ?></strong> <small class="text-muted">(tối đa <?= (float) $a['max_score'] ?>)</small>
                <p class="mb-1"><?= nl2br(e($a['question_text'])) ?></p>
                <?php if ($a['type'] === 'essay'): ?>
                    <div class="bg-light p-2 rounded mb-2"><?= $a['answer_text'] !== null && $a['answer_text'] !== '' ? nl2br(e($a['answer_text'])) : '<em class="text-muted">(bỏ trống)</em>' ?></div>
                    <?php if ($a['id']): ?>
                        <div class="row g-2">
                            <div class="col-md-2"><input type="number" step="0.25" min="0" max="<?= (float) $a['max_score'] ?>" name="score[<?= $a['id'] ?>]" value="<?= e($a['score']) ?>" class="form-control" placeholder="Điểm" required></div>
                            <div class="col-md-10"><input name="feedback[<?= $a['id'] ?>]" value="<?= e($a['feedback']) ?>" class="form-control" placeholder="Nhận xét"></div>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div>Đã chọn: <?= e($a['option_text'] ?? '(bỏ trống)') ?> — <strong><?= (float) $a['score'] ?></strong> điểm (tự động)</div>
                <?php endif; ?>
            </div></div>
        <?php endforeach; ?>
        <button class="btn btn-primary">Lưu điểm</button>
    </form>
    <?php
    require BASE_PATH . '/includes/footer.php';
    exit;
}

$quiz = q_one('SELECT * FROM quizzes WHERE id = ?', [input_int('quiz_id')]);
if (!$quiz) deny('Không tìm thấy bài kiểm tra.');
$course = course_or_deny((int) $quiz['course_id'], true);
$attempts = q_all("SELECT qa.*, u.full_name FROM quiz_attempts qa JOIN users u ON u.id = qa.user_id
                   WHERE qa.quiz_id = ? AND qa.status <> 'in_progress' ORDER BY qa.finished_at DESC", [$quiz['id']]);
$stats = q_one("SELECT COUNT(*) n, AVG(score) avg_score, MAX(score) max_score, MIN(score) min_score FROM quiz_attempts WHERE quiz_id = ? AND status = 'graded'", [$quiz['id']]);

$pageTitle = 'Kết quả: ' . $quiz['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/teacher/lessons.php?course_id=' . $course['id']) ?>">&larr; <?= e($course['title']) ?></a></nav>
<h3>Kết quả: <?= e($quiz['title']) ?></h3>
<div class="row g-3 mb-3">
    <?php foreach (['Lượt đã chấm' => $stats['n'], 'Điểm TB' => round((float) $stats['avg_score'], 2), 'Cao nhất' => (float) $stats['max_score'], 'Thấp nhất' => (float) $stats['min_score']] as $label => $val): ?>
        <div class="col-6 col-md-3"><div class="card card-body text-center"><div class="fs-4 fw-bold"><?= $val ?></div><small class="text-muted"><?= $label ?></small></div></div>
    <?php endforeach; ?>
</div>
<table class="table bg-white">
    <thead><tr><th>Học viên</th><th>Nộp lúc</th><th>Điểm</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($attempts as $a): ?>
        <tr>
            <td><?= e($a['full_name']) ?></td>
            <td><?= e(date('d/m/Y H:i', strtotime($a['finished_at']))) ?></td>
            <td><?= (float) $a['score'] ?> / <?= (float) $quiz['total_score'] ?></td>
            <td><?= $a['status'] === 'graded' ? '<span class="badge bg-success">Đã chấm</span>' : '<span class="badge bg-warning text-dark">Chờ chấm tự luận</span>' ?></td>
            <td><a class="btn btn-sm btn-outline-primary" href="<?= url('learn/teacher/grade.php?attempt_id=' . $a['id']) ?>"><?= $a['status'] === 'graded' ? 'Xem / sửa' : 'Chấm' ?></a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php require BASE_PATH . '/includes/footer.php'; ?>
