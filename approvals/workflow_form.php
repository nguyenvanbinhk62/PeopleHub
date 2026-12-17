<?php
/** THÊM / SỬA QUY TRÌNH PHÊ DUYỆT — số bước không giới hạn (Phương án 2: chuẩn hóa nhiều dòng) */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$id = input_int('id');
$wf = $id ? q_one('SELECT * FROM approval_workflows WHERE id = ?', [$id]) : null;
if ($id && !$wf) deny('Không tìm thấy quy trình.');
$positions = q_all('SELECT id, name, level FROM positions ORDER BY level DESC, name');
$posIds = array_map('intval', array_column($positions, 'id'));

$steps = $id ? q_all('SELECT approver_position_id AS pos, action_type AS act FROM approval_workflow_steps WHERE workflow_id = ? ORDER BY step_order', [$id]) : [['pos' => '', 'act' => 'APPROVE']];

if (is_post()) {
    $name = mb_substr(input('name'), 0, 150); $type = input('request_type'); $target = input_int('target_position_id') ?: null;
    $active = input('is_active') === '1' ? 1 : 0;
    $posIn = (array) ($_POST['step_pos'] ?? []); $actIn = (array) ($_POST['step_act'] ?? []);
    $newSteps = [];
    foreach ($posIn as $i => $p) {
        if ((int) $p === 0) continue;
        $newSteps[] = ['pos' => (int) $p, 'act' => ($actIn[$i] ?? '') === 'NOTIFY' ? 'NOTIFY' : 'APPROVE'];
    }
    $steps = $newSteps ?: $steps;
    $err = null;
    if ($name === '') $err = 'Nhập tên quy trình.';
    elseif (!request_type_ok($type)) $err = 'Chọn loại đơn.';
    elseif ($target && !in_array($target, $posIds, true)) $err = 'Chức vụ người nộp không hợp lệ.';
    elseif (!$newSteps) $err = 'Cần ít nhất 1 bước.';
    elseif (!array_filter($newSteps, fn($s) => $s['act'] === 'APPROVE')) $err = 'Cần ít nhất 1 bước "Phê duyệt" (bước "Nhận thông tin" không thể đứng một mình).';
    else foreach ($newSteps as $s) if (!in_array($s['pos'], $posIds, true)) { $err = 'Có chức vụ duyệt không hợp lệ.'; break; }

    if ($err) { flash('danger', $err); }
    else {
        with_tx(function () use (&$id, $name, $type, $target, $active, $newSteps) {
            if ($id) {
                q('UPDATE approval_workflows SET name=?, request_type=?, target_position_id=?, is_active=? WHERE id=?', [$name, $type, $target, $active, $id]);
                q('DELETE FROM approval_workflow_steps WHERE workflow_id = ?', [$id]);
            } else {
                q('INSERT INTO approval_workflows (name, request_type, target_position_id, is_active) VALUES (?,?,?,?)', [$name, $type, $target, $active]);
                $id = (int) db()->lastInsertId();
            }
            foreach ($newSteps as $i => $s) q('INSERT INTO approval_workflow_steps (workflow_id, step_order, approver_position_id, action_type) VALUES (?,?,?,?)', [$id, $i + 1, $s['pos'], $s['act']]);
        });
        $dup = q_val('SELECT COUNT(*) FROM approval_workflows WHERE request_type = ? AND is_active = 1 AND id <> ? AND ((target_position_id IS NULL AND ? IS NULL) OR target_position_id = ?)', [$type, $id, $target, $target]);
        log_activity($wf ? 'workflow_update' : 'workflow_create', ($wf ? 'Sửa' : 'Tạo') . " quy trình #$id: $name (" . count($newSteps) . ' bước)');
        flash('success', 'Đã lưu quy trình.' . ($dup && $active ? ' Lưu ý: có quy trình đang bật khác cùng loại đơn + cùng đối tượng — hệ thống sẽ dùng quy trình tạo trước.' : ''));
        redirect('approvals/workflows.php');
    }
    $wf = array_merge($wf ?? [], ['name' => $name, 'request_type' => $type, 'target_position_id' => $target, 'is_active' => $active]);
}

$pageTitle = $id ? 'Sửa quy trình' : 'Thêm quy trình';
require BASE_PATH . '/includes/header.php';
$posOpts = fn($sel) => '<option value="">— Chọn chức vụ —</option>' . implode('', array_map(fn($p) => '<option value="' . $p['id'] . '"' . ((int) $sel === (int) $p['id'] ? ' selected' : '') . '>' . e($p['name']) . '</option>', $positions));
?>
<h3><?= $id ? 'Sửa quy trình phê duyệt' : 'Thêm quy trình phê duyệt' ?></h3>
<form method="post" class="card card-body shadow-sm"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label">Tên quy trình *</label><input name="name" class="form-control" required maxlength="150" value="<?= e($wf['name'] ?? '') ?>" placeholder="VD: Tăng ca khối Sản xuất"></div>
        <div class="col-md-3"><label class="form-label">Loại đơn *</label><select name="request_type" class="form-select" required><?php foreach (REQUEST_TYPES as $k => $m): ?><option value="<?= $k ?>" <?= ($wf['request_type'] ?? input('type')) === $k ? 'selected' : '' ?>><?= e($m['label']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Chức vụ người nộp đơn</label><select name="target_position_id" class="form-select"><option value="">— Áp dụng chung (mọi chức vụ) —</option><?php foreach ($positions as $p): ?><option value="<?= $p['id'] ?>" <?= ($wf['target_position_id'] ?? 0) == $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" <?= ($wf['is_active'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="act">Đang bật</label></div></div>
    </div>

    <h5>Các bước duyệt <small class="text-muted fs-6">(thực hiện lần lượt từ trên xuống)</small></h5>
    <div id="steps" class="d-grid gap-2 mb-2"></div>
    <button type="button" class="btn btn-outline-primary btn-sm align-self-start" id="addStep"><i class="bi bi-plus-lg"></i> Thêm bước</button>
    <div class="form-text mt-2"><strong>Phê duyệt</strong>: người giữ chức vụ phải bấm Duyệt/Từ chối. <strong>Nhận thông tin</strong>: tự động chuyển thông tin (kèm Datetime) cho người giữ chức vụ — thường dùng cho Nhân sự, đặt cuối quy trình.</div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-check-lg"></i> Lưu quy trình</button><a class="btn btn-outline-secondary" href="<?= url('approvals/workflows.php') ?>">Hủy</a></div>
</form>

<template id="rowTpl"><div class="step-row d-flex gap-2 align-items-center border rounded p-2">
    <span class="badge bg-primary step-no" style="min-width:2.2rem">1</span>
    <select name="step_pos[]" class="form-select" required><?= $posOpts(0) ?></select>
    <select name="step_act[]" class="form-select" style="max-width:210px"><option value="APPROVE">Phê duyệt</option><option value="NOTIFY">Nhận thông tin (HR)</option></select>
    <button type="button" class="btn btn-sm btn-outline-secondary up" title="Lên"><i class="bi bi-arrow-up"></i></button>
    <button type="button" class="btn btn-sm btn-outline-secondary down" title="Xuống"><i class="bi bi-arrow-down"></i></button>
    <button type="button" class="btn btn-sm btn-outline-danger del" title="Xóa bước"><i class="bi bi-trash"></i></button></div></template>
<script>
const box = document.getElementById('steps'), tpl = document.getElementById('rowTpl');
function renum() { [...box.children].forEach((r, i) => r.querySelector('.step-no').textContent = i + 1); }
function addRow(pos, act) {
    const n = tpl.content.firstElementChild.cloneNode(true);
    if (pos) n.querySelector('[name="step_pos[]"]').value = pos;
    if (act) n.querySelector('[name="step_act[]"]').value = act;
    box.appendChild(n); renum();
}
box.addEventListener('click', e => {
    const row = e.target.closest('.step-row'); if (!row) return;
    if (e.target.closest('.up') && row.previousElementSibling) box.insertBefore(row, row.previousElementSibling);
    if (e.target.closest('.down') && row.nextElementSibling) box.insertBefore(row.nextElementSibling, row);
    if (e.target.closest('.del')) { if (box.children.length > 1) row.remove(); else alert('Cần ít nhất 1 bước.'); }
    renum();
});
document.getElementById('addStep').addEventListener('click', () => addRow('', 'APPROVE'));
<?php foreach ($steps as $s): ?>addRow(<?= json_encode((string) $s['pos']) ?>, <?= json_encode($s['act']) ?>);
<?php endforeach; ?>
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
