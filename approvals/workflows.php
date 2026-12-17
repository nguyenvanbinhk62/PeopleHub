<?php
/** DANH SÁCH QUY TRÌNH PHÊ DUYỆT ĐỘNG (admin) */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

if (is_post()) {
    $id = input_int('id'); $a = input('action');
    $wf = q_one('SELECT * FROM approval_workflows WHERE id = ?', [$id]);
    if ($wf && $a === 'toggle') {
        q('UPDATE approval_workflows SET is_active = 1 - is_active WHERE id = ?', [$id]);
        log_activity('workflow_update', ($wf['is_active'] ? 'Tắt' : 'Bật') . " quy trình #$id {$wf['name']}");
        flash('success', 'Đã cập nhật trạng thái quy trình.');
    } elseif ($wf && $a === 'delete') {
        q('DELETE FROM approval_workflows WHERE id = ?', [$id]);          // steps xóa theo (CASCADE); đơn đang chạy giữ nguyên logs
        log_activity('workflow_delete', "Xóa quy trình #$id {$wf['name']}");
        flash('success', 'Đã xóa quy trình. Các đơn đang chạy vẫn tiếp tục theo luồng đã chốt khi tạo đơn.');
    } elseif ($wf && $a === 'copy') {
        with_tx(function () use ($wf, $id) {
            q('INSERT INTO approval_workflows (name, request_type, target_position_id, is_active) VALUES (?,?,?,0)', [$wf['name'] . ' (bản sao)', $wf['request_type'], $wf['target_position_id']]);
            $new = (int) db()->lastInsertId();
            q('INSERT INTO approval_workflow_steps (workflow_id, step_order, approver_position_id, action_type) SELECT ?, step_order, approver_position_id, action_type FROM approval_workflow_steps WHERE workflow_id = ?', [$new, $id]);
        });
        log_activity('workflow_create', "Nhân bản quy trình #$id");
        flash('success', 'Đã nhân bản (đang ở trạng thái tắt, hãy sửa rồi bật lên).');
    }
    redirect('approvals/workflows.php');
}

$type = request_type_ok(input('type')) ? input('type') : '';
$wfs = q_all('SELECT w.*, p.name AS target_name FROM approval_workflows w LEFT JOIN positions p ON p.id = w.target_position_id' . ($type ? ' WHERE w.request_type = ?' : '') . ' ORDER BY w.request_type, (w.target_position_id IS NULL), w.id', $type ? [$type] : []);
$steps = [];
foreach (q_all('SELECT s.*, p.name FROM approval_workflow_steps s JOIN positions p ON p.id = s.approver_position_id ORDER BY s.workflow_id, s.step_order') as $s) $steps[$s['workflow_id']][] = $s;
$inflight = [];
foreach (q_all("SELECT workflow_id, COUNT(*) n FROM (SELECT workflow_id FROM overtime_requests WHERE status='PENDING' UNION ALL SELECT workflow_id FROM leave_requests WHERE status='PENDING' UNION ALL SELECT workflow_id FROM shift_requests WHERE status='PENDING') t GROUP BY workflow_id") as $r) $inflight[$r['workflow_id']] = $r['n'];

$pageTitle = 'Quy trình phê duyệt';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-diagram-2 text-primary"></i> Thiết lập quy trình phê duyệt động</h3>
    <div class="d-flex gap-2">
        <form method="get"><select name="type" class="form-select" onchange="this.form.submit()"><option value="">Mọi loại đơn</option><?php foreach (REQUEST_TYPES as $k => $m): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($m['label']) ?></option><?php endforeach; ?></select></form>
        <a class="btn btn-primary" href="<?= url('approvals/workflow_form.php') ?>"><i class="bi bi-plus-lg"></i> Thêm quy trình</a>
    </div>
</div>
<div class="alert alert-info small"><i class="bi bi-info-circle"></i> Khi nhân viên nộp đơn, hệ thống chọn quy trình <strong>đúng chức vụ người nộp</strong> trước; nếu không có thì dùng quy trình <strong>áp dụng chung</strong>. Người duyệt từng bước được tìm theo chuỗi quản lý trực tiếp → cùng phòng ban → toàn công ty. Sửa quy trình <strong>không ảnh hưởng</strong> các đơn đang chạy.</div>
<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Quy trình</th><th>Loại đơn</th><th>Áp dụng cho</th><th>Các bước duyệt</th><th>Đơn đang chạy</th><th>Trạng thái</th><th></th></tr></thead><tbody>
    <?php foreach ($wfs as $w): $m = REQUEST_TYPES[$w['request_type']] ?? ['label' => $w['request_type'], 'icon' => 'bi-file', 'color' => 'secondary']; ?>
        <tr class="<?= $w['is_active'] ? '' : 'text-muted' ?>">
            <td><strong><?= e($w['name']) ?></strong></td><td><i class="bi <?= $m['icon'] ?>"></i> <?= e($m['label']) ?></td>
            <td><?= $w['target_name'] ? e($w['target_name']) : '<span class="badge bg-secondary">Chung</span>' ?></td>
            <td><div class="flow-preview"><?php foreach ($steps[$w['id']] ?? [] as $i => $s): ?><?= $i ? '<span class="flow-arrow"><i class="bi bi-chevron-right"></i></span>' : '' ?><span class="flow-step <?= $s['action_type'] === 'NOTIFY' ? 'notify' : '' ?> py-0"><?= $s['action_type'] === 'NOTIFY' ? '<i class="bi bi-megaphone text-info"></i> ' : '' ?><?= e($s['name']) ?></span><?php endforeach; ?></div></td>
            <td><?= (int) ($inflight[$w['id']] ?? 0) ?></td>
            <td><?= $w['is_active'] ? '<span class="badge bg-success">Đang bật</span>' : '<span class="badge bg-secondary">Tắt</span>' ?></td>
            <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-primary" href="<?= url('approvals/workflow_form.php?id=' . $w['id']) ?>" title="Sửa"><i class="bi bi-pencil"></i></a>
                <?php foreach (['toggle' => ['bi-power', 'Bật/tắt', 'outline-warning'], 'copy' => ['bi-files', 'Nhân bản', 'outline-secondary'], 'delete' => ['bi-trash', 'Xóa', 'outline-danger']] as $act => [$ic, $tt, $cl]): ?>
                    <form method="post" class="d-inline" <?= $act === 'delete' ? 'onsubmit="return confirm(\'Xóa quy trình này?\')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="id" value="<?= $w['id'] ?>"><button class="btn btn-sm btn-<?= $cl ?>" title="<?= $tt ?>"><i class="bi <?= $ic ?>"></i></button></form>
                <?php endforeach; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$wfs): ?><tr><td colspan="7" class="text-center text-muted py-4">Chưa có quy trình nào.</td></tr><?php endif; ?></tbody></table></div></div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
