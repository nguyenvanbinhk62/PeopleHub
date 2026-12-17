<?php
/**
 * Làm bài kiểm tra
 *  GET  : mở (hoặc tiếp tục) lượt làm bài, hiển thị đồng hồ đếm ngược
 *  POST : nộp bài -> chấm trắc nghiệm tự động, tự luận chờ giảng viên
 * Thời gian được kiểm soát ở SERVER (started_at), JS chỉ để hiển thị & tự nộp.
 */
require_once __DIR__ . '/../../includes/init.php';
require_permission('quiz.take');

$quiz = q_one('SELECT * FROM quizzes WHERE id = ?', [input_int('id')]);
if (!$quiz) deny('Không tìm thấy bài kiểm tra.');
if (!is_enrolled((int) $quiz['course_id'])) deny('Bạn chưa được thêm vào khóa học này nên không làm được bài.');
if (!quiz_visible_to($quiz)) deny('Bạn không có trong danh sách được làm bài kiểm tra này.');
$uid = current_user_id();

// Lượt đang làm dở (nếu có)
$attempt = q_one("SELECT * FROM quiz_attempts WHERE user_id = ? AND quiz_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1", [$uid, $quiz['id']]);

if (!$attempt) {
    $done = quiz_attempts_done((int) $quiz['id'], $uid);
    if ($done >= quiz_max_attempts($quiz)) {     // mặc định chỉ được làm 1 lần
        flash('warning', 'Bạn đã làm bài kiểm tra này' . (quiz_max_attempts($quiz) > 1 ? ' đủ ' . quiz_max_attempts($quiz) . ' lần cho phép' : ' (chỉ được làm 1 lần)') . '. Không thể làm lại.');
        redirect('learn/quiz/history.php?quiz_id=' . $quiz['id']);
    }
    if ($quiz['due_at'] && time() > strtotime($quiz['due_at'])) {
        flash('danger', 'Bài kiểm tra đã quá hạn nộp (' . date('H:i d/m/Y', strtotime($quiz['due_at'])) . ').');
        redirect('learn/courses/view.php?id=' . $quiz['course_id']);
    }
    if (is_post()) redirect('learn/quiz/take.php?id=' . $quiz['id']);   // không có lượt nào để nộp
    q('INSERT INTO quiz_attempts (user_id, quiz_id) VALUES (?, ?)', [$uid, $quiz['id']]);
    $attempt = q_one('SELECT * FROM quiz_attempts WHERE id = ?', [db()->lastInsertId()]);
}

$deadline = $quiz['time_limit'] > 0 ? strtotime($attempt['started_at']) + $quiz['time_limit'] * 60 : null;
$questions = q_all('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_num, id', [$quiz['id']]);

/* ---------------- NỘP BÀI & CHẤM ĐIỂM ---------------- */
if (is_post()) {
    $late = ($deadline && time() > $deadline + 30) || ($quiz['due_at'] && time() > strtotime($quiz['due_at']) + 60);   // trễ 30s do mạng; quá hạn nộp -> không tính
    $submitted = $late ? [] : ($_POST['answer'] ?? []);     // nộp quá hạn -> coi như bỏ trống
    $total = 0;
    $hasEssay = false;

    db()->beginTransaction();
    foreach ($questions as $qs) {
        $qId = (int) $qs['id'];
        $value = $submitted[$qId] ?? null;

        if ($qs['type'] === 'multiple_choice') {
            $optionId = $value !== null ? (int) $value : null;
            // Chỉ chấp nhận option thuộc đúng câu hỏi này
            $isCorrect = $optionId ? q_val('SELECT is_correct FROM options WHERE id = ? AND question_id = ?', [$optionId, $qId]) : false;
            if ($isCorrect === false) $optionId = null;
            $score = $isCorrect ? (float) $qs['score'] : 0;
            $total += $score;
            q('INSERT INTO answers (attempt_id, question_id, selected_option_id, score) VALUES (?,?,?,?)', [$attempt['id'], $qId, $optionId, $score]);
        } else {
            $text = trim((string) $value);
            $hasEssay = $hasEssay || $text !== '';
            // Bỏ trống câu tự luận -> 0 điểm luôn, khỏi chờ chấm
            q('INSERT INTO answers (attempt_id, question_id, answer_text, score) VALUES (?,?,?,?)', [$attempt['id'], $qId, $text, $text === '' ? 0 : null]);
        }
    }
    q('UPDATE quiz_attempts SET score = ?, status = ?, finished_at = NOW() WHERE id = ?',
      [$total, $hasEssay ? 'submitted' : 'graded', $attempt['id']]);
    db()->commit();

    if ($hasEssay) {
        $teacherId = (int) q_val('SELECT teacher_id FROM courses WHERE id = ?', [$quiz['course_id']]);
        notify($teacherId, $_SESSION['name'] . ' đã nộp bài "' . $quiz['title'] . '" (cần chấm tự luận)', url('learn/teacher/grade.php?attempt_id=' . $attempt['id']), 'quiz');
    }
    if (!$late) { if ($hasEssay) record_study($uid); else on_quiz_done($uid, (int) $attempt['id']); }
    if ($late) flash('warning', 'Bạn nộp bài quá thời gian cho phép nên bài làm không được tính.');
    redirect('learn/quiz/result.php?attempt_id=' . $attempt['id']);
}

$optionsBy = [];
if ($questions) {
    $in = implode(',', array_fill(0, count($questions), '?'));
    foreach (q_all("SELECT id, question_id, option_text FROM options WHERE question_id IN ($in) ORDER BY id", array_column($questions, 'id')) as $o) {
        $optionsBy[$o['question_id']][] = $o;   // KHÔNG gửi is_correct xuống trình duyệt
    }
}

$pageTitle = $quiz['title'];
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 sticky-top bg-body py-2 border-bottom">
    <h3 class="mb-0"><?= e($quiz['title']) ?></h3>
    <?php if ($deadline): ?>
        <div class="fs-4 fw-bold text-danger" id="timer" data-remaining="<?= max(0, $deadline - time()) ?>">--:--</div>
    <?php endif; ?>
</div>
<?php if ($quiz['due_at']): ?><div class="alert alert-warning py-2"><i class="bi bi-alarm"></i> Hạn nộp bài: <strong><?= date('H:i d/m/Y', strtotime($quiz['due_at'])) ?></strong></div><?php endif; ?>
<?php if ($quiz['description']): ?><p class="text-muted"><?= nl2br(e($quiz['description'])) ?></p><?php endif; ?>

<form method="post" id="quizForm">
    <?= csrf_field() ?>
    <?php foreach ($questions as $i => $qs): ?>
        <div class="card mb-3 shadow-sm"><div class="card-body">
            <p class="fw-semibold mb-2">Câu <?= $i + 1 ?> <small class="text-muted fw-normal">(<?= (float) $qs['score'] ?> điểm)</small></p>
            <p><?= nl2br(e($qs['question_text'])) ?></p>
            <?php if ($qs['type'] === 'multiple_choice'): ?>
                <?php foreach ($optionsBy[$qs['id']] ?? [] as $o): ?>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="answer[<?= $qs['id'] ?>]" value="<?= $o['id'] ?>" id="o<?= $o['id'] ?>">
                        <label class="form-check-label" for="o<?= $o['id'] ?>"><?= e($o['option_text']) ?></label>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <textarea class="form-control" rows="5" name="answer[<?= $qs['id'] ?>]" placeholder="Nhập câu trả lời..."></textarea>
            <?php endif; ?>
        </div></div>
    <?php endforeach; ?>
    <button class="btn btn-primary btn-lg" onclick="return confirm('Nộp bài?')">Nộp bài</button>
</form>

<script>
(function () {
    const el = document.getElementById('timer');
    if (!el) return;
    let remaining = parseInt(el.dataset.remaining, 10);
    const form = document.getElementById('quizForm');
    const tick = () => {
        const m = Math.floor(remaining / 60), s = remaining % 60;
        el.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        if (remaining <= 0) { clearInterval(timer); alert('Hết giờ! Bài sẽ được nộp tự động.'); form.submit(); }
        remaining--;
    };
    const timer = setInterval(tick, 1000); tick();
    // Cảnh báo khi rời trang giữa chừng
    let submitting = false;
    form.addEventListener('submit', () => submitting = true);
    window.addEventListener('beforeunload', e => { if (!submitting) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
