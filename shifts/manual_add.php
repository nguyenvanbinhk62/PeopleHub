<?php
/**
 * BỔ SUNG CA (NHÂN SỰ THÊM TAY)
 * Đơn đăng ký/đổi ca bắt buộc gửi TRƯỚC ngày đi làm. Nếu nhân viên quên, bộ phận Nhân sự được thêm tay cho
 * ngày đã qua / hôm nay, nhưng ca chỉ có hiệu lực sau khi TRƯỞNG BỘ PHẬN của nhân viên đó xác nhận
 * (đơn đi qua engine phê duyệt với 1 bước duy nhất do trưởng bộ phận duyệt).
 */
require_once __DIR__ . '/../includes/init.php';
require_permission('schedule.manual_add');
$uid = current_user_id();
const MANUAL_ADD_MAX_DAYS_BACK = 60;

if (is_post()) {
    $emp = q_one("SELECT * FROM users WHERE id = ? AND status = 'active'", [input_int('user_id')]);
    $date = valid_date(input('work_date')); $shiftId = input_int('shift_id'); $reason = mb_substr(input('reason'), 0, 1000);
    $shift = q_one('SELECT * FROM shifts WHERE id = ? AND is_active = 1', [$shiftId]);
    $cur = ($emp && $date) ? q_one('SELECT * FROM work_schedules WHERE user_id = ? AND work_date = ?', [$emp['id'], $date]) : null;
    $kind = $cur ? 'CHANGE' : 'REGISTER';
    $head = $emp ? resolve_department_head($emp) : null;
    $err = null;

    if (!$emp) $err = 'Chọn nhân viên hợp lệ.';
    elseif (!$date) $err = 'Chọn ngày làm việc hợp lệ.';
    elseif ($date > date('Y-m-d')) $err = 'Chỉ thêm tay cho ngày đã qua hoặc hôm nay. Ngày sau hôm nay: nhân viên tự đăng ký, hoặc người chia lịch xếp ca trong "Lịch làm việc".';
    elseif ($date < date('Y-m-d', strtotime('-' . MANUAL_ADD_MAX_DAYS_BACK . ' days'))) $err = 'Chỉ bổ sung được trong ' . MANUAL_ADD_MAX_DAYS_BACK . ' ngày gần nhất.';
    elseif (!$shift) $err = 'Chọn ca làm hợp lệ.';
    elseif ($reason === '') $err = 'Nhập lý do bổ sung (ví dụ: quên đăng ký, sự cố hệ thống...).';
    elseif ($cur && (int) $cur['shift_id'] === $shiftId) $err = 'Nhân viên đã có đúng ca này trong ngày đã chọn.';
    elseif (q_val("SELECT 1 FROM shift_requests WHERE user_id = ? AND work_date = ? AND status = 'PENDING'", [$emp['id'], $date])) $err = 'Nhân viên đã có đơn ca cho ngày này đang chờ duyệt.';
    elseif (!$head) $err = 'Không tìm thấy trưởng bộ phận để xác nhận cho nhân viên này. Hãy kiểm tra quản lý trực tiếp / chức vụ Trưởng phòng.';

    $newId = 0;
    if (!$err) {
        try {
            with_tx(function () use ($uid, $emp, $kind, $date, $shiftId, $cur, $reason, $head, &$newId) {
                q('INSERT INTO shift_requests (user_id, kind, work_date, shift_id, old_shift_id, reason, is_manual, created_by) VALUES (?,?,?,?,?,?,1,?)',
                  [$emp['id'], $kind, $date, $shiftId, $cur['shift_id'] ?? null, $reason, $uid]);
                $newId = (int) db()->lastInsertId();
                $e = submit_request('SHIFT', $newId, $head);
                if ($e) throw new RuntimeException($e);
            });
        } catch (RuntimeException $ex) { $err = $ex->getMessage(); }
    }
    if ($err) { flash('danger', $err); }
    else {
        log_activity('request_create', "Nhân sự thêm tay ca #$newId cho {$emp['employee_code']} ngày $date (chờ trưởng bộ phận xác nhận)");
        flash('success', 'Đã gửi trưởng bộ phận xác nhận. Ca chỉ được tính vào lịch sau khi được xác nhận.');
        redirect('shifts/manual_add.php');
    }
}

$emps = q_all("SELECT u.id, u.full_name, u.employee_code, d.name AS dep FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.status = 'active' ORDER BY u.full_name");
$shifts = q_all('SELECT * FROM shifts WHERE is_active = 1 ORDER BY start_time');
$recent = q_all("SELECT r.*, u.full_name, u.employee_code, s.name AS shift_name, s.color, c.full_name AS creator,
                        (SELECT h.full_name FROM request_approval_logs l JOIN users h ON h.id = l.approver_id WHERE l.request_type = 'SHIFT' AND l.request_id = r.id AND l.action_type = 'APPROVE' ORDER BY l.step_order LIMIT 1) AS head_name
                 FROM shift_requests r JOIN users u ON u.id = r.user_id JOIN shifts s ON s.id = r.shift_id LEFT JOIN users c ON c.id = r.created_by
                 WHERE r.is_manual = 1 ORDER BY r.id DESC LIMIT 30");

$pageTitle = 'Bổ sung ca (nhân sự thêm tay)';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-person-plus text-primary"></i> Bổ sung ca — nhân sự thêm tay</h3>
<div class="alert alert-info small">Đơn đăng ký/đổi ca phải gửi <strong>trước ngày đi làm</strong>; gửi muộn sẽ không được tính. Trường hợp cần bổ sung, nhân sự thêm tay tại đây — ca <strong>chỉ có hiệu lực khi trưởng bộ phận của nhân viên xác nhận</strong>.</div>
<div class="row g-4">
    <div class="col-lg-5">
        <form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
            <label class="form-label">Nhân viên</label>
            <select name="user_id" class="form-select mb-2" required><option value="">— Chọn nhân viên —</option>
                <?php foreach ($emps as $u): ?><option value="<?= $u['id'] ?>" <?= input_int('user_id') === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?> (<?= e($u['employee_code']) ?><?= $u['dep'] ? ' · ' . e($u['dep']) : '' ?>)</option><?php endforeach; ?></select>
            <label class="form-label">Ngày làm việc (đã qua hoặc hôm nay)</label>
            <input type="date" name="work_date" class="form-control mb-2" required max="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d', strtotime('-' . MANUAL_ADD_MAX_DAYS_BACK . ' days')) ?>" value="<?= e(input('work_date')) ?>">
            <label class="form-label">Ca làm</label>
            <select name="shift_id" class="form-select mb-2" required><option value="">— Chọn ca —</option><?php foreach ($shifts as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> (<?= fmt_time($s['start_time']) ?>–<?= fmt_time($s['end_time']) ?>)</option><?php endforeach; ?></select>
            <label class="form-label">Lý do bổ sung *</label><textarea name="reason" class="form-control mb-3" rows="2" maxlength="1000" required><?= e(input('reason')) ?></textarea>
            <button class="btn btn-primary"><i class="bi bi-send"></i> Gửi trưởng bộ phận xác nhận</button>
        </form>
    </div>
    <div class="col-lg-7"><div class="card shadow-sm"><div class="card-body"><h5>Các ca đã thêm tay</h5>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Nhân viên</th><th>Ngày</th><th>Ca</th><th>Người xác nhận</th><th>Trạng thái</th><th></th></tr></thead><tbody>
        <?php foreach ($recent as $r): ?>
            <tr><td><?= e($r['full_name']) ?><br><small class="text-muted"><?= e($r['employee_code']) ?> · thêm bởi <?= e($r['creator'] ?? '—') ?></small></td>
                <td><?= fmt_date($r['work_date']) ?></td><td><span class="shift-dot" style="background:<?= e($r['color']) ?>"></span><?= e($r['shift_name']) ?></td>
                <td><?= e($r['head_name'] ?? '—') ?></td><td><?= request_status_badge($r['status']) ?></td>
                <td><a class="btn btn-sm btn-outline-primary" href="<?= url('requests/view.php?type=SHIFT&id=' . $r['id']) ?>">Chi tiết</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="6" class="text-center text-muted py-4">Chưa có ca nào được thêm tay.</td></tr><?php endif; ?></tbody></table></div>
    </div></div></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
