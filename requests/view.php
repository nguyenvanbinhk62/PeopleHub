<?php
/** CHI TIẾT ĐƠN + DÒNG THỜI GIAN PHÊ DUYỆT (Datetime từng cấp) + nút Duyệt / Từ chối / Hủy */
require_once __DIR__ . '/../includes/init.php';
require_login();

$type = input('type'); $id = input_int('id');
$req = request_type_ok($type) ? request_get($type, $id) : null;
if (!$req || !can_view_request($req, $type)) deny('Không tìm thấy đơn hoặc bạn không có quyền xem.');
$uid = current_user_id();

if (is_post()) {
    $a = input('action');
    if ($a === 'approve' || $a === 'reject') {
        $err = process_decision($type, $id, $uid, $a === 'approve' ? 'APPROVE' : 'REJECT', input('comment'));
        $err ? flash('danger', $err) : flash('success', $a === 'approve' ? 'Đã duyệt đơn.' : 'Đã từ chối đơn.');
    } elseif ($a === 'cancel') {
        $err = cancel_request($type, $id, $uid);
        $err ? flash('danger', $err) : flash('success', 'Đã hủy đơn.');
    }
    redirect("requests/view.php?type=$type&id=$id");
}

$meta = REQUEST_TYPES[$type];
$timeline = approval_timeline($type, $id);
$canAct = $req['status'] === 'PENDING' && can_act_on($type, $id, $uid);
$pending = current_pending_log($type, $id);
$wf = $req['workflow_id'] ? q_one('SELECT name FROM approval_workflows WHERE id = ?', [$req['workflow_id']]) : null;

$details = [];
switch ($type) {
    case 'OVERTIME':
        $details = ['Ngày tăng ca' => fmt_date($req['ot_date']), 'Khung giờ' => fmt_time($req['start_time']) . ' – ' . fmt_time($req['end_time']), 'Số giờ' => (float) $req['hours'] . ' giờ', 'Lý do' => $req['reason']]; break;
    case 'LEAVE':
        $details = ['Loại nghỉ' => q_val('SELECT name FROM leave_types WHERE id = ?', [$req['leave_type_id']]), 'Từ ngày' => fmt_date($req['from_date']), 'Đến ngày' => fmt_date($req['to_date']), 'Số ngày' => (float) $req['days'], 'Lý do' => $req['reason'], 'Bàn giao công việc' => $req['handover']]; break;
    case 'SHIFT':
        $details = ['Hình thức' => ($req['kind'] === 'CHANGE' ? 'Đổi ca' : 'Đăng ký ca') . ($req['is_manual'] ? ' — NHÂN SỰ THÊM TAY (bổ sung, cần trưởng bộ phận xác nhận)' : ''), 'Nhân sự thêm' => $req['is_manual'] && $req['created_by'] ? q_val('SELECT full_name FROM users WHERE id = ?', [$req['created_by']]) : null, 'Ngày làm việc' => fmt_date($req['work_date']), 'Ca hiện tại' => $req['old_shift_id'] ? q_val('SELECT name FROM shifts WHERE id = ?', [$req['old_shift_id']]) : '—', 'Ca muốn làm' => q_val('SELECT name FROM shifts WHERE id = ?', [$req['shift_id']]), 'Lý do' => $req['reason']]; break;
    case 'SCHEDULE_BATCH':
        $details = [
            'Tiêu đề' => $req['title'] ?? '',
            'Số nhân viên' => (int)($req['employee_count'] ?? 0),
            'Số ô thay đổi' => (int)($req['change_count'] ?? 0),
            'Bộ phận' => $req['department_id'] ? q_val('SELECT name FROM departments WHERE id = ?', [$req['department_id']]) : 'Nhiều bộ phận',
        ];
        $batchChanges = json_decode($req['changes_json'] ?? '[]', true) ?: [];
        break;
}
$icons = ['WAITING' => 'bi-hourglass', 'PENDING' => 'bi-hourglass-split', 'APPROVED' => 'bi-check-lg', 'REJECTED' => 'bi-x-lg', 'NOTIFIED' => 'bi-megaphone', 'SKIPPED' => 'bi-skip-forward', 'CANCELLED' => 'bi-slash-circle'];

$pageTitle = $meta['label'] . ' #' . $id;
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi <?= $meta['icon'] ?>"></i> <?= e($meta['label']) ?> #<?= $id ?> <?= request_status_badge($req['status']) ?></h3>
    <a class="btn btn-outline-secondary btn-sm" href="javascript:history.back()"><i class="bi bi-arrow-left"></i> Quay lại</a>
</div>
<div class="row g-4">
    <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
        <h5>Thông tin đơn</h5>
        <dl class="row mb-0">
            <dt class="col-sm-4">Người nộp</dt><dd class="col-sm-8"><?= e($req['full_name']) ?> (<?= e($req['employee_code']) ?>)<br><small class="text-muted"><?= e($req['position_name'] ?? '') ?> · <?= e($req['department_name'] ?? '') ?></small></dd>
            <?php foreach ($details as $k => $v): if ($v === null || $v === '') continue; ?><dt class="col-sm-4"><?= e($k) ?></dt><dd class="col-sm-8"><?= nl2br(e($v)) ?></dd><?php endforeach; ?>
            <dt class="col-sm-4">Gửi lúc</dt><dd class="col-sm-8"><?= fmt_dt($req['created_at']) ?></dd>
            <?php if ($req['finished_at']): ?><dt class="col-sm-4">Hoàn tất lúc</dt><dd class="col-sm-8"><?= fmt_dt($req['finished_at']) ?></dd><?php endif; ?>
            <?php if ($wf): ?><dt class="col-sm-4">Quy trình</dt><dd class="col-sm-8"><?= e($wf['name']) ?></dd><?php endif; ?>
        </dl>
        <?php if ($type === 'SCHEDULE_BATCH' && ($batchFile = schedule_batch_file((int) $req['id']))): ?>
        <hr>
        <h6 class="mb-2"><i class="bi bi-paperclip"></i> File đính kèm</h6>
        <a class="btn btn-outline-primary btn-sm" href="<?= url('requests/batch_file.php?id=' . (int) $req['id']) ?>"><i class="bi bi-download"></i> Tải về: <?= e($batchFile['name']) ?></a>
        <small class="text-muted ms-1">(<?= number_format($batchFile['size'] / 1024, 1) ?> KB — file người gửi đã tải lên; bảng chi tiết bên dưới là dữ liệu hệ thống sẽ áp dụng)</small>
        <?php endif; ?>
        <?php if ($type === 'SCHEDULE_BATCH' && !empty($batchChanges)):
            $sn = array_column(q_all('SELECT id, name FROM shifts'), 'name', 'id');
        ?>
        <hr>
        <h6 class="mb-2">Chi tiết thay đổi lịch (<?= count($batchChanges) ?> ô)</h6>
        <div class="table-responsive" style="max-height:280px;overflow:auto">
            <table class="table table-sm table-bordered mb-0">
                <thead><tr><th>Nhân viên</th><th>Ngày</th><th>Thay đổi</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($batchChanges, 0, 300) as $c): ?>
                    <tr>
                        <td><?= e($c['name'] ?? '') ?> <small class="text-muted"><?= e($c['code'] ?? '') ?></small></td>
                        <td><?= fmt_date($c['date'] ?? null) ?></td>
                        <td><?= e(($c['old_shift_id'] ?? null) ? ($sn[$c['old_shift_id']] ?? '?') : '—') ?>
                            → <strong><?= ($c['action'] ?? '') === 'remove' ? 'xóa ca' : e($sn[$c['shift_id'] ?? 0] ?? '?') ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (count($batchChanges) > 300): ?><tr><td colspan="3" class="text-muted">… và <?= count($batchChanges) - 300 ?> dòng khác</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if ($req['status'] === 'PENDING' && ((int) $req['user_id'] === $uid || (int) ($req['created_by'] ?? 0) === $uid || is_admin())): ?>
            <form method="post" class="mt-3" onsubmit="return confirm('Hủy đơn này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-circle"></i> Hủy đơn</button></form>
        <?php endif; ?>
    </div></div></div>

    <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
        <h5>Tiến trình phê duyệt</h5>
        <ul class="timeline">
            <li><span class="dot s-APPROVED"><i class="bi bi-send"></i></span><strong><?= e($req['full_name']) ?></strong> gửi đơn<div class="small text-muted"><?= fmt_dt($req['created_at']) ?></div></li>
        <?php foreach ($timeline as $l): [$lb] = LOG_STATUS[$l['status']]; ?>
            <li><span class="dot s-<?= $l['status'] ?>"><i class="bi <?= $icons[$l['status']] ?>"></i></span>
                <div><strong>Bước <?= $l['step_order'] ?>:</strong> <?= e($l['approver_name']) ?> <span class="text-muted">(<?= e($l['position_name'] ?? '') ?>)</span>
                    <span class="badge bg-<?= $l['action_type'] === 'NOTIFY' ? 'info text-dark' : 'light text-dark border' ?>"><?= $l['action_type'] === 'NOTIFY' ? 'Nhận thông tin' : 'Duyệt' ?></span></div>
                <div class="small"><span class="badge bg-<?= LOG_STATUS[$l['status']][1] ?> <?= in_array(LOG_STATUS[$l['status']][1], ['warning', 'info', 'light'], true) ? 'text-dark' : '' ?>"><?= e($lb) ?></span>
                    <?php if ($l['approved_at']): ?><span class="text-muted ms-1"><?= fmt_dt($l['approved_at']) ?></span><?php endif; ?>
                    <?php if ($l['acted_name'] && (int) $l['acted_by'] !== (int) $l['approver_id']): ?><span class="text-muted">· thao tác bởi <?= e($l['acted_name']) ?></span><?php endif; ?></div>
                <?php if ($l['comment']): ?><div class="small fst-italic border-start ps-2 mt-1">“<?= e($l['comment']) ?>”</div><?php endif; ?></li>
        <?php endforeach; ?>
        </ul>

        <?php if ($canAct): ?>
        <hr><form method="post"><?= csrf_field() ?>
            <?php if ((int) $pending['approver_id'] !== $uid): ?><div class="alert alert-warning py-2 small">Bạn đang thao tác <strong>thay</strong> người được giao duyệt (quyền quản trị).</div><?php endif; ?>
            <label class="form-label">Ý kiến / lý do (bắt buộc khi từ chối)</label><textarea name="comment" class="form-control mb-2" rows="2" maxlength="1000"></textarea>
            <div class="d-flex gap-2"><button name="action" value="approve" class="btn btn-success"><i class="bi bi-check-lg"></i> Duyệt</button>
                <button name="action" value="reject" class="btn btn-danger" onclick="if(!this.form.comment.value.trim()){alert('Vui lòng nhập lý do từ chối.');return false;} return confirm('Từ chối đơn này?')"><i class="bi bi-x-lg"></i> Từ chối</button></div>
        </form>
        <?php endif; ?>
    </div></div></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
