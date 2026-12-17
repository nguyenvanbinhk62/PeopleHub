<?php
require_once __DIR__ . '/../../includes/init.php';
require_login();

$attempt = q_one('SELECT qa.*, q.title, q.total_score, q.course_id, c.teacher_id FROM quiz_attempts qa
                  JOIN quizzes q ON q.id = qa.quiz_id JOIN courses c ON c.id = q.course_id WHERE qa.id = ?', [input_int('attempt_id')]);
// Chỉ chủ bài làm hoặc người quản lý khóa học được xem
if (!$attempt || ((int) $attempt['user_id'] !== current_user_id() && !can_manage_course($attempt))) deny();
if ($attempt['status'] === 'in_progress') redirect('learn/quiz/take.php?id=' . $attempt['quiz_id']);

$answers = q_all('SELECT a.*, qs.question_text, qs.type, qs.score AS max_score, o.option_text AS chosen,
                         (SELECT option_text FROM options WHERE question_id = qs.id AND is_correct = 1 LIMIT 1) AS correct_text
                  FROM answers a JOIN questions qs ON qs.id = a.question_id
                  LEFT JOIN options o ON o.id = a.selected_option_id
                  WHERE a.attempt_id = ? ORDER BY qs.order_num, qs.id', [$attempt['id']]);

$percent = $attempt['total_score'] > 0 ? round($attempt['score'] * 100 / $attempt['total_score']) : 0;
$pageTitle = 'Kết quả';
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/courses/view.php?id=' . $attempt['course_id']) ?>">&larr; Về khóa học</a></nav>
<div class="card card-body text-center shadow-sm mb-4">
    <h4><?= e($attempt['title']) ?></h4>
    <div class="display-5 fw-bold <?= $percent >= 50 ? 'text-success' : 'text-danger' ?>"><?= (float) $attempt['score'] ?> / <?= (float) $attempt['total_score'] ?></div>
    <?php if ($attempt['status'] === 'submitted'): ?>
        <div class="alert alert-warning mt-3 mb-0">Điểm tạm tính — câu tự luận đang chờ giảng viên chấm.</div>
    <?php endif; ?>
    <a class="mt-3" href="<?= url('learn/quiz/history.php?quiz_id=' . $attempt['quiz_id']) ?>">Lịch sử làm bài</a>
</div>

<?php foreach ($answers as $i => $a): ?>
    <?php $ok = $a['type'] === 'multiple_choice' && (float) $a['score'] > 0; ?>
    <div class="card mb-2 border-<?= $a['type'] === 'essay' ? 'info' : ($ok ? 'success' : 'danger') ?>"><div class="card-body">
        <strong>Câu <?= $i + 1 ?></strong> — <?= $a['score'] === null ? 'chờ chấm' : (float) $a['score'] . '/' . (float) $a['max_score'] . ' điểm' ?>
        <p class="mb-1"><?= nl2br(e($a['question_text'])) ?></p>
        <?php if ($a['type'] === 'multiple_choice'): ?>
            <div>Bạn chọn: <span class="<?= $ok ? 'text-success' : 'text-danger' ?>"><?= e($a['chosen'] ?? '(bỏ trống)') ?></span></div>
            <?php if (!$ok): ?><div class="text-success">Đáp án đúng: <?= e($a['correct_text']) ?></div><?php endif; ?>
        <?php else: ?>
            <div class="bg-light p-2 rounded"><?= nl2br(e($a['answer_text'])) ?></div>
            <?php if ($a['feedback']): ?><div class="mt-1"><em>Nhận xét: <?= e($a['feedback']) ?></em></div><?php endif; ?>
        <?php endif; ?>
    </div></div>
<?php endforeach; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
