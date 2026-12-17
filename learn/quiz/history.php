<?php
require_once __DIR__ . '/../../includes/init.php';
require_login();

$quiz = q_one('SELECT * FROM quizzes WHERE id = ?', [input_int('quiz_id')]);
if (!$quiz) deny('Không tìm thấy bài kiểm tra.');
$attempts = q_all("SELECT * FROM quiz_attempts WHERE user_id = ? AND quiz_id = ? AND status <> 'in_progress' ORDER BY id DESC", [current_user_id(), $quiz['id']]);
$left = max(0, quiz_max_attempts($quiz) - count($attempts));

$pageTitle = 'Lịch sử: ' . $quiz['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/courses/view.php?id=' . $quiz['course_id']) ?>">&larr; Về khóa học</a></nav>
<h3>Lịch sử làm bài: <?= e($quiz['title']) ?></h3>
<p><?= $left > 0 ? 'Còn ' . $left . ' lần thi lại.' : 'Bạn đã dùng hết số lần làm bài — không thể làm lại.' ?>
    <?php if ($left > 0 && is_learner() || is_enrolled((int) $quiz['course_id'])): ?><a class="btn btn-sm btn-primary ms-2" href="<?= url('learn/quiz/take.php?id=' . $quiz['id']) ?>">Làm bài</a><?php endif; ?></p>
<table class="table bg-white">
    <thead><tr><th>#</th><th>Nộp lúc</th><th>Điểm</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($attempts as $i => $a): ?>
        <tr><td><?= count($attempts) - $i ?></td><td><?= e(date('d/m/Y H:i', strtotime($a['finished_at']))) ?></td>
            <td><?= (float) $a['score'] ?> / <?= (float) $quiz['total_score'] ?></td>
            <td><?= $a['status'] === 'graded' ? 'Đã chấm' : 'Chờ chấm tự luận' ?></td>
            <td><a href="<?= url('learn/quiz/result.php?attempt_id=' . $a['id']) ?>">Xem</a></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php require BASE_PATH . '/includes/footer.php'; ?>
