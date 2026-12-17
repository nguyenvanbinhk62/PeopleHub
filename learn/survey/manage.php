<?php
/**
 * Tạo / sửa khảo sát và câu hỏi — MỌI người dùng đều tạo được khảo sát cho:
 *   - toàn công ty | một hoặc nhiều bộ phận (người thường: bộ phận của mình; Admin/Nhân sự: mọi bộ phận) | khóa học (giảng viên/admin)
 * Khảo sát mới ở trạng thái NHÁP (chỉ người tạo thấy) cho tới khi bấm "Phát hành" (có gửi thông báo tới đối tượng).
 */
require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/_common.php';
require_permission('survey.create');

$id = input_int('id');
$myDept = survey_user_dept(current_user_id());
$s = $id ? survey_or_deny($id) : ['title' => '', 'description' => '', 'course_id' => null, 'scope' => $myDept ? 'dept' : 'all', 'start_date' => null, 'end_date' => null, 'is_anonymous' => 0, 'is_published' => 0, 'notified_at' => null, 'created_by' => current_user_id()];
if ($id && !can_manage_survey($s)) deny();
$allowedDepts = survey_allowed_departments();
$allowedIds = array_map('intval', array_column($allowedDepts, 'id'));
$selDepts = $id ? array_map('intval', array_column(q_all('SELECT department_id FROM survey_departments WHERE survey_id = ?', [$id]), 'department_id')) : ($myDept ? [$myDept] : []);

// Khóa học được gắn khảo sát: admin = tất cả, giảng viên = khóa của mình, người khác = không có
$courses = has_role('admin') ? q_all('SELECT id, title FROM courses ORDER BY title') : q_all('SELECT id, title FROM courses WHERE teacher_id = ? ORDER BY title', [current_user_id()]);

if (is_post()) {
    $action = input('action');
    if ($action === 'save') {
        $scope = in_array(input('scope'), ['all', 'dept', 'course'], true) ? input('scope') : 'all';
        $courseId = null; $deptIds = [];
        $back = 'learn/survey/manage.php' . ($id ? '?id=' . $id : '');
        if ($scope === 'course') {
            $courseId = input_int('course_id') ?: null;
            if (!$courseId || !in_array($courseId, array_map('intval', array_column($courses, 'id')), true)) { flash('danger', 'Hãy chọn một khóa học của bạn.'); redirect($back); }
        } elseif ($scope === 'dept') {
            foreach (array_map('intval', (array) ($_POST['dept_ids'] ?? [])) as $d) {
                if (in_array($d, $allowedIds, true)) $deptIds = array_merge($deptIds, array_intersect(dept_subtree_ids($d), $allowedIds));   // chọn bộ phận cha = gồm cả bộ phận con
            }
            $deptIds = array_values(array_unique($deptIds));
            if (!$deptIds) { flash('danger', 'Hãy chọn ít nhất 1 bộ phận nhận khảo sát' . (!$allowedIds ? ' (tài khoản của bạn chưa thuộc bộ phận nào — hãy chọn "Toàn công ty" hoặc nhờ Nhân sự cập nhật hồ sơ).' : '.')); redirect($back); }
        }
        $dbScope = $scope === 'dept' ? 'dept' : 'all';
        $data = [input('title') ?: 'Khảo sát', input('description'), $courseId, $dbScope, input('start_date') ?: null, input('end_date') ?: null, isset($_POST['is_anonymous']) ? 1 : 0];
        with_tx(function () use (&$id, $data, $deptIds, $scope) {
            if ($id) {
                q('UPDATE surveys SET title=?, description=?, course_id=?, scope=?, start_date=?, end_date=?, is_anonymous=? WHERE id=?', [...$data, $id]);
            } else {
                q('INSERT INTO surveys (title, description, course_id, scope, start_date, end_date, is_anonymous, is_published, created_by) VALUES (?,?,?,?,?,?,?,0,?)', [...$data, current_user_id()]);
                $id = (int) db()->lastInsertId();
            }
            if ($scope === 'dept') {                       // chỉ ghi lại danh sách bộ phận của phạm vi "bộ phận"; các bộ phận nằm ngoài quyền chọn của người sửa được giữ nguyên
                q('DELETE FROM survey_departments WHERE survey_id = ?', [$id]);
                foreach ($deptIds as $d) q('INSERT INTO survey_departments (survey_id, department_id) VALUES (?, ?)', [$id, $d]);
            }
        });
        flash('success', $s['is_published'] ?? 0 ? 'Đã lưu khảo sát.' : 'Đã lưu bản nháp. Thêm câu hỏi rồi bấm "Phát hành" để gửi cho đối tượng.');
    } elseif (($action === 'publish' || $action === 'remind') && $id) {
        $nq = (int) q_val("SELECT COUNT(*) FROM survey_questions WHERE survey_id = ? AND type <> 'section'", [$id]);
        if ($nq < 1) { flash('danger', 'Cần ít nhất 1 câu hỏi trước khi phát hành.'); redirect('learn/survey/manage.php?id=' . $id); }
        if ($s['course_id'] === null && ($s['scope'] ?? 'all') === 'dept' && !q_val('SELECT 1 FROM survey_departments WHERE survey_id = ?', [$id])) { flash('danger', 'Khảo sát theo bộ phận chưa có bộ phận nào.'); redirect('learn/survey/manage.php?id=' . $id); }
        if ($action === 'publish') { q('UPDATE surveys SET is_published = 1 WHERE id = ?', [$id]); $s['is_published'] = 1; }
        if (!$s['is_published']) { redirect('learn/survey/manage.php?id=' . $id); }
        $first = $action === 'publish' && !$s['notified_at'];
        if ($first || $action === 'remind') {
            $ids = survey_audience_ids($s);
            $answered = array_map('intval', array_column(q_all('SELECT user_id FROM survey_responses WHERE survey_id = ?', [$id]), 'user_id'));
            $n = 0; $link = url('learn/survey/take.php?id=' . $id);
            foreach (array_diff($ids, $answered) as $uid) {
                notify($uid, ($first ? 'Khảo sát mới: "' : 'Nhắc: bạn chưa trả lời khảo sát "') . $s['title'] . '"' . ($s['end_date'] ? ' — hạn ' . date('d/m H:i', strtotime($s['end_date'])) : ''), $link, 'course', $first ? "svnew$id" : "svrm$id:" . date('Ymd'));
                $n++;
            }
            q('UPDATE surveys SET notified_at = NOW() WHERE id = ?', [$id]);
            log_activity('survey_' . ($first ? 'publish' : 'remind'), ($first ? 'Phát hành' : 'Nhắc') . " khảo sát \"{$s['title']}\" (#$id) tới $n người");
            flash('success', $first ? "Đã phát hành khảo sát và gửi thông báo tới $n người." : "Đã gửi nhắc tới $n người chưa trả lời.");
        } else {
            flash('success', 'Đã phát hành lại khảo sát.');
        }
    } elseif ($action === 'unpublish' && $id) {
        q('UPDATE surveys SET is_published = 0 WHERE id = ?', [$id]);
        flash('success', 'Đã chuyển khảo sát về bản nháp (đối tượng không còn thấy). Phản hồi đã có vẫn được giữ.');
    } elseif ($action === 'add_question' && $id) {
        $kind = input('kind');
        $text = input('question_text');
        $lines = fn($k) => array_values(array_filter(array_map('trim', explode("\n", $_POST[$k] ?? '')), 'strlen'));
        $set = ['required' => isset($_POST['required']) ? 1 : 0];
        $opts = []; $type = null; $err = null;
        switch ($kind) {
            case 'choice':
                $opts = $lines('options');
                $type = isset($_POST['dropdown']) ? 'select' : (isset($_POST['multiple']) ? 'checkbox' : 'radio');
                if (isset($_POST['other']) && $type !== 'select') $set['other'] = 1;
                if (count($opts) < 2) $err = 'Câu hỏi lựa chọn cần ít nhất 2 mục (mỗi dòng 1 mục).';
                break;
            case 'text':    $type = isset($_POST['long']) ? 'text' : 'shorttext'; break;
            case 'rating':  $type = 'rating'; $set['levels'] = min(10, max(3, input_int('levels') ?: 5)); $set['symbol'] = input('symbol') === 'number' ? 'number' : 'star'; break;
            case 'date':    $type = isset($_POST['with_time']) ? 'datetime' : 'date'; break;
            case 'time':    $type = 'time'; break;
            case 'number':  $type = 'number'; break;
            case 'ranking':
                $opts = $lines('options'); $type = 'ranking';
                if (count($opts) < 2) $err = 'Câu hỏi xếp thứ tự cần ít nhất 2 mục.';
                break;
            case 'likert':
                $opts = $lines('options'); $type = 'likert'; $set['scale'] = $lines('scale');
                if (!$opts || count($set['scale']) < 2) $err = 'Likert cần ít nhất 1 phát biểu và 2 mức độ.';
                break;
            case 'nps':     $type = 'nps'; $set['left'] = input('left'); $set['right'] = input('right'); break;
            case 'section': $type = 'section'; $set = ['desc' => input('desc')]; break;
            default:        $err = 'Loại câu hỏi không hợp lệ.';
        }
        if (!$err && $text === '') $err = 'Hãy nhập nội dung câu hỏi (hoặc tiêu đề mục).';
        if ($err) {
            flash('danger', $err);
        } else {
            $order = (int) q_val('SELECT COALESCE(MAX(order_num),0)+1 FROM survey_questions WHERE survey_id = ?', [$id]);
            q('INSERT INTO survey_questions (survey_id, question_text, type, order_num, settings) VALUES (?,?,?,?,?)', [$id, $text, $type, $order, json_encode($set, JSON_UNESCAPED_UNICODE)]);
            $qid = db()->lastInsertId();
            if (in_array($type, SURVEY_WITH_OPTIONS, true)) foreach ($opts as $o) q('INSERT INTO survey_options (question_id, option_text) VALUES (?,?)', [$qid, $o]);
        }
    } elseif ($action === 'move' && $id) {
        $ids = array_map('intval', array_column(q_all('SELECT id FROM survey_questions WHERE survey_id = ? ORDER BY order_num, id', [$id]), 'id'));
        $pos = array_search(input_int('question_id'), $ids, true);
        $to = $pos === false ? false : $pos + (input('dir') === 'up' ? -1 : 1);
        if ($pos !== false && isset($ids[$to])) {
            [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
            foreach ($ids as $i => $qid) q('UPDATE survey_questions SET order_num = ? WHERE id = ?', [$i + 1, $qid]);
        }
    } elseif ($action === 'delete_question' && $id) {
        q('DELETE FROM survey_questions WHERE id = ? AND survey_id = ?', [input_int('question_id'), $id]);
    } elseif ($action === 'delete' && $id) {
        q('DELETE FROM surveys WHERE id = ?', [$id]);
        flash('success', 'Đã xóa khảo sát.');
        redirect('learn/survey/index.php');
    }
    redirect('learn/survey/manage.php?id=' . $id);
}

$ctrl = function (array $qs): string {      // nút lên / xuống / xóa của 1 câu hỏi
    $f = csrf_field() . '<input type="hidden" name="question_id" value="' . (int) $qs['id'] . '">';
    $b = fn($a, $d, $icon) => '<form method="post" class="d-inline">' . $f . '<input type="hidden" name="action" value="' . $a . '"><input type="hidden" name="dir" value="' . $d . '"><button class="btn btn-sm btn-link text-secondary p-1"><i class="bi ' . $icon . '"></i></button></form>';
    return '<div class="text-nowrap">' . $b('move', 'up', 'bi-arrow-up') . $b('move', 'down', 'bi-arrow-down')
         . '<form method="post" class="d-inline" onsubmit="return confirm(\'Xóa câu hỏi này?\')">' . $f . '<input type="hidden" name="action" value="delete_question"><button class="btn btn-sm btn-link text-danger p-1"><i class="bi bi-trash"></i></button></form></div>';
};
$kinds = [   // loại câu hỏi giống Microsoft Forms: khóa => [icon, nhãn]
    'choice' => ['bi-record-circle', 'Lựa chọn'], 'text' => ['bi-fonts', 'Văn bản'], 'rating' => ['bi-hand-thumbs-up', 'Xếp loại'],
    'date' => ['bi-calendar3', 'Ngày'], 'ranking' => ['bi-arrow-down-up', 'Xếp thứ tự'], 'likert' => ['bi-table', 'Likert'],
    'nps' => ['bi-speedometer2', 'Net Promoter Score®'], 'section' => ['bi-square', 'Mục'], 'time' => ['bi-clock', 'Giờ'], 'number' => ['bi-123', 'Số'],
];
$questions = $id ? survey_questions($id) : [];
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
$pageTitle = $id ? 'Sửa khảo sát' : 'Tạo khảo sát';
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/survey/index.php') ?>">&larr; Khảo sát</a></nav>
<h3><?= $pageTitle ?></h3>
<form method="post" class="card card-body shadow-sm mb-4">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <div class="row g-2">
        <div class="col-md-8"><label class="form-label">Tiêu đề</label><input name="title" class="form-control" value="<?= e($s['title']) ?>" required></div>
        <div class="col-md-4 d-flex align-items-end"><div class="form-text">Khảo sát mới là <strong>bản nháp</strong>, chỉ bạn thấy cho tới khi bấm "Phát hành".</div></div>
        <div class="col-12"><label class="form-label fw-semibold">Gửi khảo sát cho ai?</label>
            <?php $curScope = $s['course_id'] ? 'course' : (($s['scope'] ?? 'all') === 'dept' ? 'dept' : 'all'); ?>
            <div class="d-flex flex-wrap gap-3 mb-2">
                <div class="form-check"><input class="form-check-input" type="radio" name="scope" id="scAll" value="all" <?= $curScope === 'all' ? 'checked' : '' ?>><label class="form-check-label" for="scAll"><i class="bi bi-globe2"></i> Toàn công ty (tất cả nhân viên)</label></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="scope" id="scDept" value="dept" <?= $curScope === 'dept' ? 'checked' : '' ?>><label class="form-check-label" for="scDept"><i class="bi bi-diagram-3"></i> Nhân viên theo bộ phận</label></div>
                <?php if ($courses): ?><div class="form-check"><input class="form-check-input" type="radio" name="scope" id="scCourse" value="course" <?= $curScope === 'course' ? 'checked' : '' ?>><label class="form-check-label" for="scCourse"><i class="bi bi-journal-bookmark"></i> Học viên của khóa học</label></div><?php endif; ?>
            </div>
            <div id="boxDept" class="border rounded p-2 bg-light <?= $curScope === 'dept' ? '' : 'd-none' ?>">
                <?php if ($allowedDepts): ?>
                <div class="small text-muted mb-1">Chọn một hoặc nhiều bộ phận (chọn bộ phận cha sẽ gồm cả bộ phận con)<?= has_role('admin', 'hr') ? '' : ' — bạn chỉ chọn được bộ phận của mình' ?>:</div>
                <div class="row g-1"><?php foreach ($allowedDepts as $d): ?>
                    <div class="col-md-4 col-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="dept_ids[]" id="d<?= $d['id'] ?>" value="<?= $d['id'] ?>" <?= in_array((int) $d['id'], $selDepts, true) ? 'checked' : '' ?>><label class="form-check-label" for="d<?= $d['id'] ?>"><?= e($d['name']) ?></label></div></div>
                <?php endforeach; ?></div>
                <?php else: ?><div class="text-danger small">Tài khoản của bạn chưa thuộc bộ phận nào nên chưa chọn được bộ phận. Hãy chọn "Toàn công ty" hoặc nhờ Nhân sự cập nhật hồ sơ.</div><?php endif; ?>
            </div>
            <?php if ($courses): ?><div id="boxCourse" class="<?= $curScope === 'course' ? '' : 'd-none' ?>">
                <select name="course_id" class="form-select"><option value="">— Chọn khóa học —</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $c['id'] == $s['course_id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select>
            </div><?php endif; ?>
        </div>
        <div class="col-12"><label class="form-label">Mô tả</label><textarea name="description" class="form-control"><?= e($s['description']) ?></textarea></div>
        <div class="col-md-4"><label class="form-label">Bắt đầu</label><input type="datetime-local" name="start_date" class="form-control" value="<?= $dt($s['start_date']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Kết thúc</label><input type="datetime-local" name="end_date" class="form-control" value="<?= $dt($s['end_date']) ?>"></div>
        <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input type="checkbox" class="form-check-input" name="is_anonymous" id="anon" <?= $s['is_anonymous'] ? 'checked' : '' ?>><label for="anon" class="form-check-label">Ẩn danh khi thống kê</label></div></div>
    </div>
    <div class="mt-3"><button class="btn btn-primary">Lưu thông tin</button></div>
</form>
<script>
(function () {
    const sync = () => {
        const v = (document.querySelector('input[name=scope]:checked') || {}).value;
        document.getElementById('boxDept').classList.toggle('d-none', v !== 'dept');
        const c = document.getElementById('boxCourse'); if (c) c.classList.toggle('d-none', v !== 'course');
    };
    document.querySelectorAll('input[name=scope]').forEach(r => r.addEventListener('change', sync));
})();
</script>

<?php if ($id): ?>
    <?php $aud = survey_audience_ids($s); [$scLabel, $scColor] = survey_scope_label($s); ?>
    <div class="card shadow-sm mb-4 border-<?= $s['is_published'] ? 'success' : 'warning' ?>"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <?php if ($s['is_published']): ?><span class="badge bg-success">Đã phát hành</span><?php else: ?><span class="badge bg-warning text-dark">Bản nháp</span><?php endif; ?>
            <span class="badge bg-<?= $scColor ?>"><?= e($scLabel) ?></span>
            <span class="small text-muted ms-1"><?= count($aud) ?> người nhận<?= $s['notified_at'] ? ' · đã thông báo ' . e(date('d/m H:i', strtotime($s['notified_at']))) : '' ?></span>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if (!$s['is_published']): ?>
                <form method="post" onsubmit="return confirm('Phát hành khảo sát và gửi thông báo tới <?= count($aud) ?> người?')"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><button class="btn btn-success"><i class="bi bi-send"></i> Phát hành &amp; gửi thông báo</button></form>
            <?php else: ?>
                <a class="btn btn-outline-info btn-sm" href="<?= url('learn/survey/stats.php?id=' . $id) ?>"><i class="bi bi-bar-chart"></i> Xem thống kê</a>
                <form method="post" onsubmit="return confirm('Nhắc những người chưa trả lời?')"><?= csrf_field() ?><input type="hidden" name="action" value="remind"><button class="btn btn-outline-primary btn-sm"><i class="bi bi-bell"></i> Nhắc người chưa trả lời</button></form>
                <form method="post" onsubmit="return confirm('Chuyển về bản nháp? Đối tượng sẽ không thấy khảo sát nữa.')"><?= csrf_field() ?><input type="hidden" name="action" value="unpublish"><button class="btn btn-outline-secondary btn-sm">Thu hồi về nháp</button></form>
            <?php endif; ?>
        </div>
    </div></div>
    <h5>Câu hỏi</h5>
    <?php $n = 0; foreach ($questions as $qs): $st = $qs['settings']; ?>
        <?php if ($qs['type'] === 'section'): ?>
            <div class="card mb-2 border-primary"><div class="card-body d-flex justify-content-between">
                <div><span class="badge bg-primary">Mục</span> <strong><?= e($qs['question_text']) ?></strong>
                    <?php if (!empty($st['desc'])): ?><div class="small text-muted"><?= e($st['desc']) ?></div><?php endif; ?></div>
                <?= $ctrl($qs) ?>
            </div></div>
        <?php else: $n++;
            $sum = [];
            if (!empty($st['required'])) $sum[] = 'Bắt buộc';
            if ($qs['type'] === 'rating') $sum[] = ($st['levels'] ?? 5) . ' mức';
            if ($qs['type'] === 'nps') $sum[] = 'Thang 0–10';
            if ($qs['type'] === 'likert') $sum[] = 'Thang: ' . implode(' / ', $st['scale'] ?? []);
            if (!empty($st['other'])) $sum[] = 'Có mục "Khác"';
            if ($qs['options']) $sum[] = ($qs['type'] === 'likert' ? 'Phát biểu: ' : '') . implode(' · ', array_column($qs['options'], 'option_text'));
        ?>
            <div class="card mb-2"><div class="card-body d-flex justify-content-between">
                <div><strong><?= $n ?>. <?= e($qs['question_text']) ?></strong> <span class="badge bg-light text-dark"><?= e(SURVEY_TYPES[$qs['type']] ?? $qs['type']) ?></span>
                    <?php if ($sum): ?><div class="small text-muted"><?= e(implode(' — ', $sum)) ?></div><?php endif; ?></div>
                <?= $ctrl($qs) ?>
            </div></div>
        <?php endif; ?>
    <?php endforeach; ?>

    <div class="card card-body shadow-sm mt-3">
        <h6 class="mb-3"><i class="bi bi-plus-circle"></i> Thêm câu hỏi mới</h6>
        <div class="row g-2 mb-2" id="kindGrid">
            <?php foreach ($kinds as $k => [$icon, $label]): ?>
                <div class="col-md-4"><button type="button" class="kind-card w-100" data-kind="<?= $k ?>"><i class="bi <?= $icon ?>"></i> <span><?= $label ?></span></button></div>
            <?php endforeach; ?>
        </div>
        <form method="post" id="qForm" class="d-none border-top pt-3 mt-2">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_question"><input type="hidden" name="kind" value="">
            <input name="question_text" class="form-control mb-2" placeholder="Nhập câu hỏi" required>

            <div data-for="choice" class="d-none">
                <textarea name="options" class="form-control mb-2" rows="4" placeholder="Các lựa chọn — mỗi dòng 1 lựa chọn"></textarea>
                <div class="d-flex flex-wrap gap-3 mb-2">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="multiple" id="fMul"><label class="form-check-label" for="fMul">Cho phép chọn nhiều đáp án</label></div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="dropdown" id="fDrop"><label class="form-check-label" for="fDrop">Menu thả xuống</label></div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="other" id="fOther"><label class="form-check-label" for="fOther">Thêm lựa chọn "Khác"</label></div>
                </div>
            </div>
            <div data-for="text" class="d-none"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="long" id="fLong"><label class="form-check-label" for="fLong">Câu trả lời dài</label></div></div>
            <div data-for="rating" class="d-none row g-2 mb-2">
                <div class="col-md-3"><label class="form-label small mb-0">Số mức</label><select name="levels" class="form-select"><?php for ($i = 3; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= $i === 5 ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
                <div class="col-md-3"><label class="form-label small mb-0">Ký hiệu</label><select name="symbol" class="form-select"><option value="star">Ngôi sao ★</option><option value="number">Số</option></select></div>
            </div>
            <div data-for="date" class="d-none"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="with_time" id="fTime"><label class="form-check-label" for="fTime">Kèm giờ</label></div></div>
            <div data-for="ranking" class="d-none"><textarea name="options" class="form-control mb-2" rows="4" placeholder="Các mục cần xếp thứ tự — mỗi dòng 1 mục"></textarea></div>
            <div data-for="likert" class="d-none row g-2 mb-2">
                <div class="col-md-6"><label class="form-label small mb-0">Các phát biểu (mỗi dòng 1 phát biểu)</label><textarea name="options" class="form-control" rows="5"></textarea></div>
                <div class="col-md-6"><label class="form-label small mb-0">Các mức độ (mỗi dòng 1 mức, từ thấp đến cao)</label><textarea name="scale" class="form-control" rows="5">Hoàn toàn không đồng ý
Không đồng ý
Trung lập
Đồng ý
Hoàn toàn đồng ý</textarea></div>
            </div>
            <div data-for="nps" class="d-none row g-2 mb-2">
                <div class="col-md-6"><input name="left" class="form-control" placeholder="Nhãn bên trái (0) — vd: Hoàn toàn không có khả năng"></div>
                <div class="col-md-6"><input name="right" class="form-control" placeholder="Nhãn bên phải (10) — vd: Rất có khả năng"></div>
            </div>
            <div data-for="section" class="d-none"><textarea name="desc" class="form-control mb-2" rows="2" placeholder="Mô tả mục (tùy chọn)"></textarea></div>

            <div class="form-check form-switch mb-3" data-req><input class="form-check-input" type="checkbox" name="required" id="fReq"><label class="form-check-label" for="fReq">Bắt buộc</label></div>
            <button class="btn btn-success">Thêm câu hỏi</button> <button type="button" class="btn btn-link" id="qCancel">Hủy</button>
        </form>
    </div>
    <script>
    (function () {   // chọn loại câu hỏi -> hiện đúng các tùy chọn của loại đó
        const grid = document.getElementById('kindGrid'), f = document.getElementById('qForm');
        if (!grid || !f) return;
        const group = { time: '', number: '' };            // giờ / số: không có tùy chọn riêng
        grid.addEventListener('click', e => {
            const b = e.target.closest('[data-kind]'); if (!b) return;
            const k = b.dataset.kind;
            f.classList.remove('d-none'); f.querySelector('[name=kind]').value = k;
            f.querySelectorAll('[data-for]').forEach(d => {
                const on = d.dataset.for === k;
                d.classList.toggle('d-none', !on);
                d.querySelectorAll('textarea,input,select').forEach(x => { x.disabled = !on; });   // chỉ gửi các trường của loại đang chọn
            });
            f.querySelector('[data-req]').classList.toggle('d-none', k === 'section');
            grid.querySelectorAll('.kind-card').forEach(x => x.classList.toggle('active', x === b));
            const t = f.querySelector('[name=question_text]');
            t.placeholder = k === 'section' ? 'Tiêu đề mục' : 'Nhập câu hỏi'; t.focus();
        });
        document.getElementById('qCancel').addEventListener('click', () => { f.classList.add('d-none'); grid.querySelectorAll('.kind-card').forEach(x => x.classList.remove('active')); });
        f.querySelectorAll('[data-for] textarea,[data-for] input,[data-for] select').forEach(x => { x.disabled = true; });
    })();
    </script>
    <form method="post" class="mt-3" onsubmit="return confirm('Xóa khảo sát và toàn bộ phản hồi?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
        <button class="btn btn-outline-danger btn-sm">Xóa khảo sát</button></form>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
