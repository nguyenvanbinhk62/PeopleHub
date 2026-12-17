<?php
/**
 * NHẬP / XUẤT LỊCH LÀM VIỆC — chỉ quản trị viên hoặc tài khoản được cấp quyền chia lịch
 * (Quản trị > Phân quyền lịch làm việc), và chỉ trong phạm vi bộ phận được cấp.
 */
require_once __DIR__ . '/../includes/init.php';
require_login();
if (!can_import_export_schedule()) deny('Bạn chưa được phân quyền chia lịch làm việc nên không thể nhập/xuất lịch. Liên hệ quản trị viên (Quản trị > Phân quyền lịch làm việc).');
$scope = schedule_io_scope();
$deps = schedule_scope_departments($scope);
$monday = date('Y-m-d', strtotime('monday this week'));

/* ---------- XUẤT (Excel: sheet lịch đủ các ngày trong tháng + sheet Hướng dẫn) ---------- */
if (input('action') === 'export') {
    $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', input('month')) ? input('month') : date('Y-m');
    $from = "$month-01"; $to = date('Y-m-t', strtotime($from));
    $dep = input_int('dep');
    if ($dep) {
        if (!schedule_in_scope($scope, $dep)) deny('Bạn không có quyền với bộ phận này.');
        $ids = $scope === null ? dept_subtree_ids($dep) : array_values(array_intersect(dept_subtree_ids($dep), $scope));
        $depLabel = q_val('SELECT name FROM departments WHERE id = ?', [$dep]);
    } else {
        $ids = $scope;                                  // null = tất cả (admin)
        $depLabel = 'Tất cả bộ phận';
    }
    try {
        $data = schedule_export_data($from, $to, $ids);
        $file = schedule_build_xlsx($data, q_all('SELECT * FROM shifts WHERE is_active = 1 ORDER BY start_time'), date('m/Y', strtotime($from)), $scope === null, (string) $depLabel);
    } catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); redirect('shifts/schedule_io.php'); }
    log_activity('export', "Xuất lịch làm việc tháng $month (" . count($data['rows']) . ' nhân viên' . ($dep ? ", bộ phận #$dep" : '') . ')');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="lich-lam-viec-' . $month . '.xlsx"');
    header('Content-Length: ' . filesize($file));
    readfile($file); unlink($file);
    exit;
}

/* ---------- NHẬP: xem trước -> xác nhận ---------- */
$plan = null;
if (is_post()) {
    $a = input('action');
    if ($a === 'preview') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) flash('danger', 'Chọn file lịch (.xlsx) để nhập (lỗi upload mã ' . ($f['error'] ?? '?') . ').');
        elseif ($f['size'] > SCHEDULE_IMPORT_MAX_BYTES) flash('danger', 'File tối đa 2MB.');
        elseif (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) flash('danger', 'Chỉ nhận file .xlsx (tải từ hệ thống) hoặc .csv.');
        else {
            try { $plan = schedule_build_import_plan(schedule_read_upload($f['tmp_name'], $f['name']), $scope); }
            catch (RuntimeException $ex) { $plan = ['changes' => [], 'errors' => [$ex->getMessage()], 'stats' => ['rows' => 0, 'set' => 0, 'remove' => 0, 'unchanged' => 0, 'skipped' => 0]]; }
            schedule_batch_discard($_SESSION['sched_import']['token'] ?? null);          // bỏ file tạm của lần xem trước trước đó
            $token = bin2hex(random_bytes(16));
            $hasFile = schedule_batch_stash_upload($f['tmp_name'], $f['name'], $token);  // giữ file để đính kèm nếu phải gửi duyệt
            $_SESSION['sched_import'] = ['token' => $token, 'changes' => $plan['changes'], 'user' => current_user_id(), 'at' => time(), 'has_file' => $hasFile];
        }
    } elseif ($a === 'apply') {
        $s = $_SESSION['sched_import'] ?? null;
        unset($_SESSION['sched_import']);
        if (!$s || !hash_equals($s['token'], input('token')) || $s['user'] !== current_user_id() || time() - $s['at'] > 1800) {
            schedule_batch_discard($s['token'] ?? null);
            flash('danger', 'Dữ liệu xem trước đã hết hạn. Hãy tải file lên lại.');
            redirect('shifts/schedule_io.php');
        }
        $result = schedule_apply_import($s['changes'], $scope);
        // Đơn chờ duyệt -> đính kèm file gốc cho người phê duyệt tải về; ghi trực tiếp / lỗi -> xóa file tạm
        if (($result['mode'] ?? '') === 'pending' && empty($result['error']) && !empty($result['request_id'])) schedule_batch_attach($s['token'], (int) $result['request_id']);
        else schedule_batch_discard($s['token']);
        if (!empty($result['error'])) {
            flash('danger', $result['error']);
            redirect('shifts/schedule_io.php');
        }
        if (($result['mode'] ?? '') === 'pending') {
            $rid = (int) ($result['request_id'] ?? 0);
            log_activity('schedule_import', "Gửi duyệt nhập lịch hàng loạt #$rid (" . (int)($result['employee_count'] ?? 0) . ' NV, ' . (int)$result['count'] . ' ô)');
            flash('success', 'Đã gửi đơn nhập lịch hàng loạt chờ phê duyệt. ' . (int)($result['employee_count'] ?? 0) . ' nhân viên, ' . (int)$result['count'] . ' ô thay đổi.');
            if ($rid) {
                redirect('requests/view.php?type=SCHEDULE_BATCH&id=' . $rid);
            }
            redirect('shifts/schedule_io.php');
        }
        log_activity('schedule_import', 'Nhập lịch làm việc: ' . (int)$result['count'] . ' ô được cập nhật (ghi trực tiếp)');
        flash('success', 'Đã cập nhật ' . (int)$result['count'] . ' ô lịch (ghi trực tiếp, không cần duyệt).');
        redirect('shifts/schedule_io.php');
    }
}
$shifts = q_all('SELECT * FROM shifts WHERE is_active = 1 ORDER BY start_time');
$shiftName = array_column(q_all('SELECT id, name FROM shifts'), 'name', 'id');

$pageTitle = 'Nhập / xuất lịch làm việc';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-file-earmark-spreadsheet text-primary"></i> Nhập / xuất lịch làm việc</h3>
    <a class="btn btn-outline-secondary btn-sm" href="<?= url('shifts/schedule.php') ?>"><i class="bi bi-arrow-left"></i> Về lịch làm việc</a>
</div>
<div class="row g-4">
    <div class="col-lg-5">
        <form method="get" class="card card-body shadow-sm mb-3"><input type="hidden" name="action" value="export">
            <h5><i class="bi bi-download"></i> Xuất lịch (Excel)</h5>
            <label class="form-label small mb-0">Tháng</label><input type="month" name="month" class="form-control mb-2" value="<?= date('Y-m') ?>" required>
            <label class="form-label small mb-0">Bộ phận</label>
            <select name="dep" class="form-select mb-3"><?php if ($scope === null): ?><option value="">Tất cả bộ phận</option><?php endif; ?><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select>
            <button class="btn btn-success"><i class="bi bi-file-earmark-excel"></i> Tải file lịch tháng</button>
            <div class="form-text">File có sẵn đủ các ngày trong tháng (kèm ca hiện có) và sheet "Hướng dẫn". Điền xong có thể nhập lại ngay.</div>
            <div class="form-text"><a href="<?= url('assets/templates/mau-lich-lam-viec.xlsx') ?>" download><i class="bi bi-file-earmark-arrow-down"></i> Tải file mẫu (có sheet Hướng dẫn)</a></div>
        </form>
        <div class="card card-body shadow-sm small">
            <h6>Quy cách file nhập</h6>
            <ul class="mb-2 ps-3">
                <li>Dùng file tải từ hệ thống (sheet <strong>Lịch làm việc</strong>), không đổi dòng tiêu đề. File .csv cũ vẫn nhập được.</li>
                <li>Ô ghi <strong>tên ca</strong> đúng danh mục: <?= e(implode(', ', array_column($shifts, 'name'))) ?>.</li>
                <li>Ô <strong>để trống</strong> = giữ nguyên; ghi <code>OFF</code> = xóa ca của ngày đó.</li>
                <li>Chỉ nhập cho <strong>ngày từ hôm nay</strong>. Ngày đã qua: dùng <a href="<?= url('shifts/manual_add.php') ?>">Bổ sung ca (nhân sự thêm tay)</a>.</li>
                <li>Ca <strong>đã được cấp trên duyệt bị khóa</strong>: file nhập không ghi đè được (dòng đó báo lỗi). Nhân viên tạo lại đơn "Đổi ca" và chờ duyệt<?= schedule_can_override_lock() ? '; bạn là Nhân sự/Quản trị nên vẫn ghi đè được' : '' ?>.</li>
                <li>Chỉ nhập được nhân viên thuộc bộ phận bạn được phân quyền.</li>
                <li><strong>Nhập ≥ 2 nhân viên</strong>: gửi đơn theo <em>luồng phê duyệt dự kiến</em> (giống đăng ký/đổi ca). Quản lý bộ phận cũng phải gửi duyệt.</li>
                <li><strong>HR nhập khối Văn phòng</strong> hoặc <strong>Admin</strong>: ghi trực tiếp, không cần duyệt.</li>
                <li>Đăng ký / đổi ca <strong>cá nhân</strong> (1 người) vẫn theo luồng đơn SHIFT cũ.</li>
            </ul>
        </div>
    </div>
    <div class="col-lg-7">
        <form method="post" enctype="multipart/form-data" class="card card-body shadow-sm mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="preview">
            <h5><i class="bi bi-upload"></i> Nhập lịch (Excel)</h5>
            <input type="file" name="file" accept=".xlsx,.csv" class="form-control mb-2" required>
            <button class="btn btn-primary align-self-start"><i class="bi bi-eye"></i> Kiểm tra &amp; xem trước</button>
            <div class="form-text">Chưa ghi gì vào lịch cho đến khi bạn bấm xác nhận ở bước sau.</div>
        </form>
        <?php if ($plan): $st = $plan['stats']; ?>
        <div class="card shadow-sm"><div class="card-body">
            <h5>Kết quả kiểm tra</h5>
            <p class="mb-2"><span class="badge bg-success">Thêm/đổi ca: <?= $st['set'] ?></span> <span class="badge bg-warning text-dark">Xóa ca: <?= $st['remove'] ?></span>
                <span class="badge bg-secondary">Không đổi: <?= $st['unchanged'] ?></span> <span class="badge bg-<?= $plan['errors'] ? 'danger' : 'light text-dark' ?>">Lỗi/bỏ qua: <?= count($plan['errors']) ?></span></p>
            <?php if ($plan['errors']): ?><div class="alert alert-danger small" style="max-height:220px;overflow:auto"><strong>Các dòng lỗi (sẽ KHÔNG được nhập):</strong><ul class="mb-0"><?php foreach (array_slice($plan['errors'], 0, 100) as $er): ?><li><?= e($er) ?></li><?php endforeach; ?><?php if (count($plan['errors']) > 100): ?><li>… và <?= count($plan['errors']) - 100 ?> lỗi khác.</li><?php endif; ?></ul></div><?php endif; ?>
            <?php if ($plan['changes']):
                $needApproval = schedule_import_needs_approval($plan['changes']);
                $empN = count(array_unique(array_column($plan['changes'], 'user_id')));
            ?>
            <div class="table-responsive" style="max-height:300px;overflow:auto"><table class="table table-sm mb-2"><thead><tr><th>Nhân viên</th><th>Ngày</th><th>Thay đổi</th></tr></thead><tbody>
                <?php foreach (array_slice($plan['changes'], 0, 200) as $c): ?><tr><td><?= e($c['name']) ?> <small class="text-muted"><?= e($c['code']) ?></small></td><td><?= fmt_date($c['date']) ?></td>
                    <td><?= e($c['old_shift_id'] ? ($shiftName[$c['old_shift_id']] ?? '?') : '—') ?> → <strong><?= $c['shift_id'] ? e($shiftName[$c['shift_id']] ?? '?') : 'xóa ca' ?></strong></td></tr><?php endforeach; ?>
                <?php if (count($plan['changes']) > 200): ?><tr><td colspan="3" class="text-muted">… và <?= count($plan['changes']) - 200 ?> thay đổi khác.</td></tr><?php endif; ?></tbody></table></div>
            <?php if ($needApproval):
                $batchFlow = preview_flow('SCHEDULE_BATCH', q_one('SELECT * FROM users WHERE id = ?', [current_user_id()]));
            ?>
            <div class="border rounded p-2 mb-2 bg-light">
                <div class="small mb-2"><i class="bi bi-people"></i> File thay đổi lịch của <strong><?= $empN ?> nhân viên</strong> (≥ 2 người) — gửi đơn chờ duyệt, lịch chỉ ghi sau khi duyệt xong. File Excel bạn vừa tải lên sẽ được <strong>đính kèm vào đơn</strong> để người phê duyệt tải về xem.</div>
                <?php render_flow_preview($batchFlow); ?>
            </div>
            <form method="post" onsubmit="return confirm('Gửi <?= count($plan['changes']) ?> thay đổi (<?= $empN ?> NV) để phê duyệt?')"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($_SESSION['sched_import']['token'] ?? '') ?>">
                <button class="btn btn-warning"><i class="bi bi-send"></i> Gửi duyệt nhập lịch (<?= $empN ?> NV, <?= count($plan['changes']) ?> ô)</button></form>
            <?php else: ?>
            <div class="alert alert-info small mb-2">
                <?php if ($empN < 2): ?>Chỉ 1 nhân viên — ghi trực tiếp (không cần duyệt hàng loạt).
                <?php else: ?>Ghi trực tiếp (Admin hoặc HR nhập cho khối Văn phòng).<?php endif; ?>
            </div>
            <form method="post" onsubmit="return confirm('Áp dụng <?= count($plan['changes']) ?> thay đổi vào lịch làm việc?')"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($_SESSION['sched_import']['token'] ?? '') ?>">
                <button class="btn btn-success"><i class="bi bi-check2-circle"></i> Xác nhận nhập <?= count($plan['changes']) ?> thay đổi</button></form>
            <?php endif; ?>
            <?php else: ?><div class="text-muted">Không có thay đổi hợp lệ nào để nhập.</div><?php endif; ?>
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
