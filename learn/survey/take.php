<?php
require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/_common.php';
require_permission('survey.answer');

$s = survey_or_deny(input_int('id'));
$uid = current_user_id();
if (!survey_can_answer($s, $uid)) deny($s['is_published'] ? 'Khảo sát này không dành cho bạn (khác bộ phận / khóa học).' : 'Khảo sát chưa được phát hành.');
if (($s['start_date'] && strtotime($s['start_date']) > time()) || ($s['end_date'] && strtotime($s['end_date']) < time())) deny('Khảo sát chưa mở hoặc đã đóng.');
if (q_val('SELECT 1 FROM survey_responses WHERE survey_id = ? AND user_id = ?', [$s['id'], $uid])) {
    flash('info', 'Bạn đã trả lời khảo sát này.');
    redirect('learn/survey/index.php');
}
$questions = survey_questions((int) $s['id']);
$error = null;

if (is_post()) {
    $rows = []; $missing = []; $num = 0;
    foreach ($questions as $qs) {
        if ($qs['type'] === 'section') continue;
        $num++;
        $qid = (int) $qs['id']; $t = $qs['type']; $st = $qs['settings'];
        $val = $_POST['q'][$qid] ?? null;
        $optIds = array_map('intval', array_column($qs['options'], 'id'));
        $mine = [];
        if (in_array($t, SURVEY_CHOICE, true)) {
            foreach ((array) $val as $v) {
                if ($v === 'other' && !empty($st['other'])) {
                    $o = trim((string) ($_POST['other'][$qid] ?? ''));
                    if ($o !== '') $mine[] = [$qid, null, 'Khác: ' . mb_substr($o, 0, 500)];
                } elseif (in_array((int) $v, $optIds, true)) {
                    $mine[] = [$qid, (int) $v, null];
                }
            }
        } elseif ($t === 'ranking') {                       // mỗi lựa chọn 1 dòng, answer_text = thứ hạng
            $order = array_map('intval', (array) $val);
            if (count($order) === count($optIds) && !array_diff($order, $optIds) && count(array_unique($order)) === count($order)) {
                foreach ($order as $i => $oid) $mine[] = [$qid, $oid, (string) ($i + 1)];
            }
        } elseif ($t === 'likert') {                        // mỗi phát biểu 1 dòng, answer_text = mức đã chọn (1..n)
            $n = count($st['scale'] ?? []);
            foreach ((array) $val as $sid => $idx) {
                if (in_array((int) $sid, $optIds, true) && (int) $idx >= 1 && (int) $idx <= $n) $mine[] = [$qid, (int) $sid, (string) (int) $idx];
            }
        } else {
            $clean = is_array($val) ? null : survey_clean($qs, (string) $val);
            if ($clean !== null) $mine[] = [$qid, null, $clean];
        }
        if (!empty($st['required']) && (!$mine || ($t === 'likert' && count($mine) < count($optIds)))) $missing[] = $num;
        $rows = array_merge($rows, $mine);
    }
    if ($missing) {
        $error = 'Vui lòng trả lời các câu bắt buộc: ' . implode(', ', $missing) . '.';
    } else {
        db()->beginTransaction();
        q('INSERT INTO survey_responses (survey_id, user_id) VALUES (?, ?)', [$s['id'], $uid]);
        $rid = db()->lastInsertId();
        foreach ($rows as [$qid, $oid, $text]) q('INSERT INTO survey_answers (response_id, question_id, option_id, answer_text) VALUES (?,?,?,?)', [$rid, $qid, $oid, $text]);
        db()->commit();
        flash('success', 'Cảm ơn bạn đã tham gia khảo sát!');
        redirect('learn/survey/index.php');
    }
}

$pageTitle = $s['title'];
require BASE_PATH . '/includes/header.php';
?>
<div class="mx-auto" style="max-width:960px">
<h3><?= e($s['title']) ?></h3>
<p class="text-muted"><?= nl2br(e($s['description'])) ?></p>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post">
    <?= csrf_field() ?>
    <?php $num = 0; foreach ($questions as $qs):
        $t = $qs['type']; $st = $qs['settings']; $qid = (int) $qs['id']; $qn = 'q[' . $qid . ']'; $req = !empty($st['required']);
        if ($t === 'section'): ?>
            <div class="mt-4 mb-2 border-bottom pb-1"><h4 class="mb-0"><?= e($qs['question_text']) ?></h4>
                <?php if (!empty($st['desc'])): ?><div class="text-muted"><?= nl2br(e($st['desc'])) ?></div><?php endif; ?></div>
        <?php continue; endif; $num++; ?>
        <div class="card mb-3 shadow-sm"><div class="card-body">
            <p class="fw-semibold"><?= $num ?>. <?= e($qs['question_text']) ?><?= $req ? ' <span class="text-danger">*</span>' : '' ?></p>
            <?php if ($t === 'text'): ?>
                <textarea name="<?= $qn ?>" class="form-control" rows="3" <?= $req ? 'required' : '' ?>></textarea>
            <?php elseif ($t === 'shorttext'): ?>
                <input type="text" name="<?= $qn ?>" class="form-control" maxlength="255" <?= $req ? 'required' : '' ?>>
            <?php elseif (in_array($t, ['date', 'time', 'number'], true)): ?>
                <input type="<?= $t ?>" name="<?= $qn ?>" class="form-control" style="max-width:260px"<?= $t === 'number' ? ' step="any"' : '' ?> <?= $req ? 'required' : '' ?>>
            <?php elseif ($t === 'datetime'): ?>
                <input type="datetime-local" name="<?= $qn ?>" class="form-control" style="max-width:260px" <?= $req ? 'required' : '' ?>>
            <?php elseif ($t === 'rating'): $L = (int) ($st['levels'] ?? 5); ?>
                <div class="d-flex gap-2 flex-wrap"><?php for ($n = 1; $n <= $L; $n++): $rid2 = 'r' . $qid . '_' . $n; ?>
                    <input type="radio" class="btn-check" name="<?= $qn ?>" id="<?= $rid2 ?>" value="<?= $n ?>" <?= $req ? 'required' : '' ?>>
                    <label class="btn btn-outline-warning" for="<?= $rid2 ?>"><?= $n ?><?= ($st['symbol'] ?? 'star') === 'star' ? ' ★' : '' ?></label>
                <?php endfor; ?></div>
            <?php elseif ($t === 'nps'): ?>
                <div class="d-flex gap-1 flex-wrap"><?php for ($n = 0; $n <= 10; $n++): $rid2 = 'n' . $qid . '_' . $n; ?>
                    <input type="radio" class="btn-check" name="<?= $qn ?>" id="<?= $rid2 ?>" value="<?= $n ?>" <?= $req ? 'required' : '' ?>>
                    <label class="btn btn-outline-primary" style="min-width:44px" for="<?= $rid2 ?>"><?= $n ?></label>
                <?php endfor; ?></div>
                <div class="d-flex justify-content-between small text-muted mt-1" style="max-width:520px"><span><?= e($st['left'] ?? '') ?></span><span><?= e($st['right'] ?? '') ?></span></div>
            <?php elseif ($t === 'select'): ?>
                <select name="<?= $qn ?>" class="form-select" style="max-width:360px" <?= $req ? 'required' : '' ?>>
                    <option value="">— Chọn —</option>
                    <?php foreach ($qs['options'] as $o): ?><option value="<?= $o['id'] ?>"><?= e($o['option_text']) ?></option><?php endforeach; ?>
                </select>
            <?php elseif ($t === 'ranking'): ?>
                <div class="small text-muted mb-1">Dùng mũi tên để sắp xếp: mục quan trọng nhất ở trên cùng.</div>
                <ul class="list-group rk-list" style="max-width:520px">
                    <?php foreach ($qs['options'] as $i => $o): ?>
                        <li class="list-group-item d-flex align-items-center gap-2">
                            <span class="badge bg-primary rk-n"><?= $i + 1 ?></span><span class="flex-grow-1"><?= e($o['option_text']) ?></span>
                            <input type="hidden" name="<?= $qn ?>[]" value="<?= $o['id'] ?>">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-mv="up"><i class="bi bi-arrow-up"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-mv="down"><i class="bi bi-arrow-down"></i></button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php elseif ($t === 'likert'): $scale = $st['scale'] ?? []; ?>
                <div class="table-responsive"><table class="table table-sm align-middle text-center mb-0">
                    <thead><tr><th></th><?php foreach ($scale as $lb): ?><th class="small fw-normal"><?= e($lb) ?></th><?php endforeach; ?></tr></thead>
                    <tbody><?php foreach ($qs['options'] as $o): ?>
                        <tr><td class="text-start"><?= e($o['option_text']) ?></td>
                            <?php foreach ($scale as $k => $lb): ?><td><input type="radio" class="form-check-input" name="<?= $qn ?>[<?= $o['id'] ?>]" value="<?= $k + 1 ?>" <?= $req ? 'required' : '' ?>></td><?php endforeach; ?></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php else: /* radio | checkbox */ foreach ($qs['options'] as $o): ?>
                <div class="form-check">
                    <input class="form-check-input" type="<?= $t ?>" id="so<?= $o['id'] ?>" name="<?= $qn ?><?= $t === 'checkbox' ? '[]' : '' ?>" value="<?= $o['id'] ?>" <?= ($t === 'radio' && $req) ? 'required' : '' ?>>
                    <label class="form-check-label" for="so<?= $o['id'] ?>"><?= e($o['option_text']) ?></label>
                </div>
            <?php endforeach; if (!empty($st['other'])): ?>
                <div class="form-check d-flex align-items-center gap-2">
                    <input class="form-check-input" type="<?= $t ?>" id="ot<?= $qid ?>" name="<?= $qn ?><?= $t === 'checkbox' ? '[]' : '' ?>" value="other" <?= ($t === 'radio' && $req) ? 'required' : '' ?>>
                    <label class="form-check-label" for="ot<?= $qid ?>">Khác:</label>
                    <input type="text" class="form-control form-control-sm" name="other[<?= $qid ?>]" maxlength="500" style="max-width:320px" placeholder="Nhập câu trả lời khác">
                </div>
            <?php endif; endif; ?>
        </div></div>
    <?php endforeach; ?>
    <button class="btn btn-primary">Gửi khảo sát</button>
</form>
</div>
<script>
document.querySelectorAll('.rk-list').forEach(ul => {      // sắp xếp thứ tự bằng nút mũi tên
    ul.addEventListener('click', e => {
        const b = e.target.closest('[data-mv]'); if (!b) return;
        const li = b.closest('li');
        if (b.dataset.mv === 'up' && li.previousElementSibling) ul.insertBefore(li, li.previousElementSibling);
        if (b.dataset.mv === 'down' && li.nextElementSibling) ul.insertBefore(li.nextElementSibling, li);
        [...ul.children].forEach((x, i) => { x.querySelector('.rk-n').textContent = i + 1; });
    });
});
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
