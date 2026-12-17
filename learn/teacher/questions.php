<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('quiz.manage');

$quiz = q_one('SELECT * FROM quizzes WHERE id = ?', [input_int('quiz_id')]);
if (!$quiz) deny('Không tìm thấy bài kiểm tra.');
$course = course_or_deny((int) $quiz['course_id'], true);
$qid = (int) $quiz['id'];
$errors = [];

if (is_post()) {
    $action = input('action');

    if ($action === 'update_quiz') {
        q('UPDATE quizzes SET title=?, description=?, time_limit=?, max_attempts=?, due_at=? WHERE id=?',
          [input('title'), input('description'), max(0, input_int('time_limit')), max(1, input_int('max_attempts', 1)), input('due_at') ? date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', input('due_at')))) : null, $qid]);
        flash('success', 'Đã cập nhật thông tin bài kiểm tra.');
    }

    if ($action === 'add_question') {
        $type  = input('type') === 'essay' ? 'essay' : 'multiple_choice';
        $text  = input('question_text');
        $score = max(0, (float) input('score', '1'));
        $opts  = array_values(array_filter(array_map('trim', $_POST['options'] ?? []), 'strlen'));
        $correct = input_int('correct', -1);

        if ($text === '') $errors[] = 'Nhập nội dung câu hỏi.';
        if ($type === 'multiple_choice' && count($opts) < 2) $errors[] = 'Câu trắc nghiệm cần ít nhất 2 đáp án.';
        if ($type === 'multiple_choice' && !isset($opts[$correct])) $errors[] = 'Chọn đáp án đúng.';

        if (!$errors) {
            db()->beginTransaction();
            $order = (int) q_val('SELECT COALESCE(MAX(order_num),0)+1 FROM questions WHERE quiz_id = ?', [$qid]);
            q('INSERT INTO questions (quiz_id, question_text, type, score, order_num) VALUES (?,?,?,?,?)', [$qid, $text, $type, $score, $order]);
            $questionId = db()->lastInsertId();
            if ($type === 'multiple_choice') {
                foreach ($opts as $i => $opt) {
                    q('INSERT INTO options (question_id, option_text, is_correct) VALUES (?,?,?)', [$questionId, $opt, (int) ($i === $correct)]);
                }
            }
            update_quiz_total($qid);
            db()->commit();
            flash('success', 'Đã thêm câu hỏi.');
        }
    }

    if ($action === 'update_question') {
        $questionId = input_int('question_id');
        $qs = q_one('SELECT * FROM questions WHERE id = ? AND quiz_id = ?', [$questionId, $qid]);
        if (!$qs) { $errors[] = 'Không tìm thấy câu hỏi.'; }
        else {
            $text  = input('question_text');
            $score = max(0, (float) input('score', '1'));
            $regrade = input('regrade') === '1';
            if ($text === '') $errors[] = 'Nhập nội dung câu hỏi.';

            $keep = []; $newOpts = []; $delIds = []; $correct = (string) input('correct');
            if ($qs['type'] === 'multiple_choice') {
                $old = q_all('SELECT * FROM options WHERE question_id = ? ORDER BY id', [$questionId]);
                foreach ($old as $o) {
                    $oid = (int) $o['id'];
                    $t = trim((string) ($_POST['opt'][$oid] ?? ''));
                    if (!empty($_POST['del'][$oid])) {
                        if ($correct === (string) $oid) $errors[] = 'Không thể xóa đáp án đang được chọn là đáp án đúng.';
                        elseif (q_val('SELECT 1 FROM answers WHERE selected_option_id = ? LIMIT 1', [$oid])) $errors[] = 'Đáp án "' . $o['option_text'] . '" đã có học viên chọn nên không xóa được (chỉ sửa nội dung).';
                        else $delIds[] = $oid;
                    } elseif ($t === '') {
                        $errors[] = 'Đáp án không được để trống (hoặc tích "Xóa" nếu muốn bỏ).';
                    } else $keep[$oid] = $t;
                }
                foreach (($_POST['new'] ?? []) as $i => $t) {
                    $t = trim((string) $t);
                    if ($t !== '') $newOpts['n' . $i] = $t;
                }
                if (count($keep) + count($newOpts) < 2) $errors[] = 'Câu trắc nghiệm cần ít nhất 2 đáp án.';
                if (!isset($keep[(int) $correct]) && !isset($newOpts[$correct])) $errors[] = 'Chọn đáp án đúng.';
            }

            if (!$errors) {
                db()->beginTransaction();
                q('UPDATE questions SET question_text = ?, score = ? WHERE id = ?', [$text, $score, $questionId]);
                if ($qs['type'] === 'multiple_choice') {
                    foreach ($keep as $oid => $t) {
                        q('UPDATE options SET option_text = ?, is_correct = ? WHERE id = ? AND question_id = ?', [$t, (int) ((string) $oid === $correct), $oid, $questionId]);
                    }
                    foreach ($newOpts as $key => $t) {
                        q('INSERT INTO options (question_id, option_text, is_correct) VALUES (?,?,?)', [$questionId, $t, (int) ($key === $correct)]);
                    }
                    foreach ($delIds as $oid) q('DELETE FROM options WHERE id = ? AND question_id = ?', [$oid, $questionId]);

                    // Chấm lại các bài đã nộp theo đáp án / điểm mới (không đụng tới bài đang làm dở)
                    if ($regrade) {
                        $rows = q_all("SELECT a.id, a.attempt_id, o.is_correct FROM answers a
                                       JOIN quiz_attempts qa ON qa.id = a.attempt_id AND qa.status <> 'in_progress'
                                       LEFT JOIN options o ON o.id = a.selected_option_id
                                       WHERE a.question_id = ?", [$questionId]);
                        foreach ($rows as $r) {
                            q('UPDATE answers SET score = ? WHERE id = ?', [$r['is_correct'] ? $score : 0, $r['id']]);
                            q('UPDATE quiz_attempts SET score = (SELECT COALESCE(SUM(score), 0) FROM answers WHERE attempt_id = ?) WHERE id = ?', [$r['attempt_id'], $r['attempt_id']]);
                        }
                    }
                }
                update_quiz_total($qid);
                db()->commit();
                flash('success', 'Đã lưu câu hỏi' . (($qs['type'] === 'multiple_choice' && $regrade) ? ' và chấm lại các bài đã nộp.' : '.'));
            }
        }
    }

    if ($action === 'delete_question') {
        q('DELETE FROM questions WHERE id = ? AND quiz_id = ?', [input_int('question_id'), $qid]);
        update_quiz_total($qid);
        flash('success', 'Đã xóa câu hỏi.');
    }

    if (!$errors) redirect('learn/teacher/questions.php?quiz_id=' . $qid);
    $quiz = q_one('SELECT * FROM quizzes WHERE id = ?', [$qid]);
}

$questions = q_all('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_num, id', [$qid]);
$optionsBy = [];
if ($questions) {
    $in = implode(',', array_fill(0, count($questions), '?'));
    foreach (q_all("SELECT * FROM options WHERE question_id IN ($in) ORDER BY id", array_column($questions, 'id')) as $o) {
        $optionsBy[$o['question_id']][] = $o;
    }
}

$pageTitle = 'Câu hỏi: ' . $quiz['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/teacher/lessons.php?course_id=' . $course['id']) ?>">&larr; <?= e($course['title']) ?></a></nav>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <h3 class="mb-0"><?= e($quiz['title']) ?> <small class="text-muted fs-6">Tổng điểm: <?= (float) $quiz['total_score'] ?></small></h3>
    <a class="btn btn-warning" href="<?= url('learn/teacher/student_io.php?course_id=' . (int) $course['id'] . '&quiz_id=' . $qid) ?>"><i class="bi bi-upload"></i> Import danh sách học viên<?php $audN = (int) q_val('SELECT COUNT(*) FROM quiz_audience WHERE quiz_id = ?', [$qid]); echo $audN ? ' (' . $audN . ' người)' : ''; ?></a>
</div>
<?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>

<details class="card card-body mb-4 shadow-sm">
    <summary class="fw-semibold">Thông tin bài kiểm tra</summary>
    <form method="post" class="row g-2 mt-2">
        <?= csrf_field() ?><input type="hidden" name="action" value="update_quiz">
        <div class="col-md-6"><label class="form-label">Tên</label><input name="title" class="form-control" value="<?= e($quiz['title']) ?>"></div>
        <div class="col-md-6"><label class="form-label">Hạn nộp bài <small class="text-muted">(để trống = không có hạn; hệ thống tự nhắc học viên)</small></label><input type="datetime-local" name="due_at" class="form-control" value="<?= $quiz['due_at'] ? e(date('Y-m-d\TH:i', strtotime($quiz['due_at']))) : '' ?>"></div>
        <div class="col-md-3"><label class="form-label">Thời gian (phút, 0=∞)</label><input type="number" min="0" name="time_limit" class="form-control" value="<?= (int) $quiz['time_limit'] ?>"></div>
        <div class="col-md-3"><label class="form-label">Số lần được làm</label><input type="number" min="1" name="max_attempts" class="form-control" value="<?= quiz_max_attempts($quiz) ?>"><div class="form-text">Mặc định 1 = chỉ làm 1 lần. Đặt 3 = được thi lại 2 lần.</div></div>
        <div class="col-12"><label class="form-label">Hướng dẫn</label><textarea name="description" class="form-control"><?= e($quiz['description']) ?></textarea></div>
        <div class="col-12"><button class="btn btn-primary btn-sm">Lưu</button></div>
    </form>
</details>

<?php foreach ($questions as $i => $qs): ?>
    <div class="card mb-2 shadow-sm"><div class="card-body">
        <div class="d-flex justify-content-between">
            <div><strong>Câu <?= $i + 1 ?></strong> <span class="badge bg-<?= $qs['type'] === 'essay' ? 'info' : 'primary' ?>"><?= $qs['type'] === 'essay' ? 'Tự luận' : 'Trắc nghiệm' ?></span>
                <small class="text-muted"><?= (float) $qs['score'] ?> điểm</small></div>
            <form method="post" onsubmit="return confirm('Xóa câu hỏi?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_question"><input type="hidden" name="question_id" value="<?= $qs['id'] ?>">
                <button class="btn btn-sm btn-link text-danger p-0">Xóa</button>
            </form>
        </div>
        <p class="mb-1 mt-2"><?= nl2br(e($qs['question_text'])) ?></p>
        <?php foreach ($optionsBy[$qs['id']] ?? [] as $o): ?>
            <div class="<?= $o['is_correct'] ? 'text-success fw-semibold' : '' ?>"><i class="bi <?= $o['is_correct'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i> <?= e($o['option_text']) ?></div>
        <?php endforeach; ?>
        <details class="mt-2" <?= (int) input_int('edit') === (int) $qs['id'] ? 'open' : '' ?>>
            <summary class="text-primary small" style="cursor:pointer"><i class="bi bi-pencil-square"></i> Sửa câu hỏi / đáp án đúng</summary>
            <form method="post" class="border rounded p-3 mt-2 bg-light">
                <?= csrf_field() ?><input type="hidden" name="action" value="update_question"><input type="hidden" name="question_id" value="<?= $qs['id'] ?>">
                <div class="row g-2 mb-2">
                    <div class="col-md-10"><textarea name="question_text" class="form-control" rows="2" required><?= e($qs['question_text']) ?></textarea></div>
                    <div class="col-md-2"><input type="number" step="0.25" min="0" name="score" value="<?= (float) $qs['score'] ?>" class="form-control" title="Điểm"></div>
                </div>
                <?php if ($qs['type'] === 'multiple_choice'): ?>
                    <p class="small text-muted mb-1">Chọn nút tròn ở đáp án đúng; tích "Xóa" để bỏ đáp án (không xóa được đáp án đã có học viên chọn).</p>
                    <?php foreach ($optionsBy[$qs['id']] ?? [] as $o): ?>
                        <div class="input-group mb-1">
                            <div class="input-group-text"><input type="radio" name="correct" value="<?= $o['id'] ?>" <?= $o['is_correct'] ? 'checked' : '' ?>></div>
                            <input name="opt[<?= $o['id'] ?>]" class="form-control" value="<?= e($o['option_text']) ?>">
                            <div class="input-group-text"><label class="mb-0 small"><input type="checkbox" name="del[<?= $o['id'] ?>]" value="1"> Xóa</label></div>
                        </div>
                    <?php endforeach; ?>
                    <?php for ($n = 0; $n < 2; $n++): ?>
                        <div class="input-group mb-1">
                            <div class="input-group-text"><input type="radio" name="correct" value="n<?= $n ?>"></div>
                            <input name="new[<?= $n ?>]" class="form-control" placeholder="Thêm đáp án mới (tùy chọn)">
                        </div>
                    <?php endfor; ?>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="regrade" value="1" id="rg<?= $qs['id'] ?>" checked>
                        <label class="form-check-label small" for="rg<?= $qs['id'] ?>">Chấm lại các bài đã nộp theo đáp án đúng / điểm mới (tự cập nhật tổng điểm của học viên)</label>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-1">Câu tự luận: chỉ sửa nội dung và điểm tối đa (điểm đã chấm của học viên giữ nguyên).</p>
                <?php endif; ?>
                <button class="btn btn-primary btn-sm mt-2">Lưu câu hỏi</button>
            </form>
        </details>
    </div></div>
<?php endforeach; ?>

<div class="card shadow-sm mt-4">
    <div class="card-header"><strong>Thêm câu hỏi</strong></div>
    <form method="post" class="card-body" id="questionForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_question">
        <div class="row g-2 mb-2">
            <div class="col-md-4"><select name="type" class="form-select" id="qType">
                <option value="multiple_choice">Trắc nghiệm</option><option value="essay">Tự luận</option></select></div>
            <div class="col-md-2"><input type="number" step="0.25" min="0" name="score" value="1" class="form-control" title="Điểm"></div>
        </div>
        <textarea name="question_text" class="form-control mb-2" rows="2" placeholder="Nội dung câu hỏi" required></textarea>
        <div id="optionBox">
            <p class="small text-muted mb-1">Đáp án (chọn nút tròn ở đáp án đúng):</p>
            <?php for ($i = 0; $i < 4; $i++): ?>
                <div class="input-group mb-1">
                    <div class="input-group-text"><input type="radio" name="correct" value="<?= $i ?>" <?= $i === 0 ? 'checked' : '' ?>></div>
                    <input name="options[]" class="form-control" placeholder="Đáp án <?= chr(65 + $i) ?>">
                </div>
            <?php endfor; ?>
        </div>
        <button class="btn btn-primary mt-2">Thêm câu hỏi</button>
    </form>
</div>
<script>
const qType = document.getElementById('qType');
qType.addEventListener('change', () => document.getElementById('optionBox').style.display = qType.value === 'essay' ? 'none' : '');
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
