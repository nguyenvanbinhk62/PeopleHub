<?php
/** ĐĂNG KÝ CA / ĐỔI CA — đơn chạy qua engine phê duyệt động (request_type = SHIFT) */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();

if (is_post()) {
    if (input('action') === 'cancel') {
        $err = cancel_request('SHIFT', input_int('id'), $uid);
        $err ? flash('danger', $err) : flash('success', 'Đã hủy đơn.');
        redirect('shifts/register.php');
    }
    $kind = input('kind') === 'CHANGE' ? 'CHANGE' : 'REGISTER';
    $date = valid_date(input('work_date')); $shiftId = input_int('shift_id'); $reason = mb_substr(input('reason'), 0, 1000);
    $shift = q_one('SELECT * FROM shifts WHERE id = ? AND is_active = 1', [$shiftId]);
    $cur = $date ? q_one('SELECT * FROM work_schedules WHERE user_id = ? AND work_date = ?', [$uid, $date]) : null;
    $err = null;

    if ($e = shift_request_date_error($date)) $err = $e;          // phải đăng ký TRƯỚC ngày đi làm
    elseif (!$shift) $err = 'Chọn ca làm hợp lệ.';
    elseif (q_val("SELECT 1 FROM shift_requests WHERE user_id = ? AND work_date = ? AND status = 'PENDING'", [$uid, $date])) $err = 'Bạn đã có đơn ca cho ngày này đang chờ duyệt.';
    elseif ($kind === 'REGISTER' && $cur) $err = 'Ngày này bạn đã có ca được xếp' . (schedule_source_locked($cur['source'] ?? null) ? ' (đã được cấp trên duyệt, bị khóa)' : '') . '. Muốn thay đổi hãy chọn "Đổi ca đã xếp" rồi gửi duyệt lại.';
    elseif ($kind === 'CHANGE' && !$cur) $err = 'Ngày này bạn chưa có ca để đổi. Hãy chọn "Đăng ký ca".';
    elseif ($kind === 'CHANGE' && (int) $cur['shift_id'] === $shiftId) $err = 'Ca mới trùng với ca hiện tại.';
    elseif ($kind === 'CHANGE' && $reason === '') $err = 'Vui lòng nhập lý do đổi ca.';
    elseif ((int) $shift['max_staff'] > 0 && (int) q_val('SELECT COUNT(*) FROM work_schedules WHERE work_date = ? AND shift_id = ?', [$date, $shiftId]) >= (int) $shift['max_staff'])
        $err = 'Ca này đã đủ định biên tối đa (' . $shift['max_staff'] . ' người) trong ngày đã chọn.';

    if (!$err) {
        try {
            $newId = 0;
            $err = with_tx(function () use ($uid, $kind, $date, $shiftId, $cur, $reason, &$newId) {
                q('INSERT INTO shift_requests (user_id, kind, work_date, shift_id, old_shift_id, reason) VALUES (?,?,?,?,?,?)', [$uid, $kind, $date, $shiftId, $cur['shift_id'] ?? null, $reason ?: null]);
                $newId = (int) db()->lastInsertId();
                $e = submit_request('SHIFT', $newId);
                if ($e) throw new RuntimeException($e);
                return null;
            });
        } catch (RuntimeException $ex) { $err = $ex->getMessage(); }
    }
    if ($err) { flash('danger', $err); }
    else { log_activity('request_create', "Tạo đơn ca #$newId ($kind) ngày $date"); flash('success', 'Đã gửi đơn. Hệ thống đã chuyển cho người duyệt cấp đầu tiên.'); redirect('requests/view.php?type=SHIFT&id=' . $newId); }
}

$shifts = q_all('SELECT * FROM shifts WHERE is_active = 1 ORDER BY start_time');
$flow = preview_flow('SHIFT', q_one('SELECT * FROM users WHERE id = ?', [$uid]));
$mine = q_all('SELECT r.*, s.name AS shift_name, s.color, o.name AS old_name FROM shift_requests r JOIN shifts s ON s.id = r.shift_id LEFT JOIN shifts o ON o.id = r.old_shift_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 30', [$uid]);
$upcoming = q_all('SELECT w.work_date, w.source, s.name, s.color, s.start_time, s.end_time FROM work_schedules w JOIN shifts s ON s.id = w.shift_id WHERE w.user_id = ? AND w.work_date >= CURDATE() ORDER BY w.work_date LIMIT 10', [$uid]);

$pageTitle = 'Đăng ký / đổi ca';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-arrow-left-right text-primary"></i> Đăng ký / đổi ca làm việc</h3>
<div class="row g-4">
    <div class="col-lg-5">
        <form method="post" class="card card-body shadow-sm mb-3"><?= csrf_field() ?>
            <h5>Tạo đơn</h5>
            <div class="btn-group mb-3" role="group">
                <input type="radio" class="btn-check" name="kind" id="k1" value="REGISTER" checked><label class="btn btn-outline-primary" for="k1">Đăng ký ca</label>
                <input type="radio" class="btn-check" name="kind" id="k2" value="CHANGE"><label class="btn btn-outline-primary" for="k2">Đổi ca đã xếp</label>
            </div>
            <label class="form-label">Ngày làm việc</label><input type="date" name="work_date" class="form-control mb-2" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required value="<?= e(input('work_date')) ?>">
            <div class="form-text mb-2"><i class="bi bi-info-circle"></i> Phải đăng ký / đổi ca <strong>trước ngày đi làm</strong> (từ ngày mai trở đi). Đơn muộn sẽ không được tính — nhờ bộ phận Nhân sự thêm tay (cần trưởng bộ phận xác nhận).</div>
            <div class="form-text mb-2"><i class="bi bi-lock"></i> Ca <strong>đã được cấp trên duyệt sẽ bị khóa</strong>, không tự sửa được. Muốn cập nhật lại: chọn <strong>"Đổi ca đã xếp"</strong>, gửi đơn và chờ duyệt — duyệt xong hệ thống tự cập nhật lịch làm việc.</div>
            <label class="form-label">Ca muốn làm</label>
            <select name="shift_id" class="form-select mb-2" required><option value="">— Chọn ca —</option><?php foreach ($shifts as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> (<?= fmt_time($s['start_time']) ?>–<?= fmt_time($s['end_time']) ?>)</option><?php endforeach; ?></select>
            <label class="form-label">Lý do / ghi chú</label><textarea name="reason" class="form-control mb-3" rows="2" maxlength="1000"></textarea>
            <?php render_flow_preview($flow); ?>
            <button class="btn btn-primary mt-3"><i class="bi bi-send"></i> Gửi đơn</button>
        </form>
        <div class="card shadow-sm"><div class="card-body"><h6>Ca sắp tới của tôi</h6>
            <?php foreach ($upcoming as $w): ?><div class="small"><span class="shift-dot" style="background:<?= e($w['color']) ?>"></span><?= fmt_date($w['work_date']) ?> — <?= e($w['name']) ?> (<?= fmt_time($w['start_time']) ?>–<?= fmt_time($w['end_time']) ?>)<?php if (schedule_source_locked($w['source'])): ?> <i class="bi bi-lock-fill text-muted" title="Đã được cấp trên duyệt — muốn thay đổi hãy tạo đơn Đổi ca"></i><?php endif; ?></div><?php endforeach; ?>
            <?php if (!$upcoming): ?><div class="text-muted small">Chưa có ca nào được xếp.</div><?php endif; ?></div></div>
    </div>
    <div class="col-lg-7"><div class="card shadow-sm"><div class="card-body"><h5>Đơn của tôi</h5>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Ngày</th><th>Loại</th><th>Ca</th><th>Trạng thái</th><th></th></tr></thead><tbody>
        <?php foreach ($mine as $r): ?>
            <tr><td><?= fmt_date($r['work_date']) ?></td><td><?= $r['kind'] === 'CHANGE' ? 'Đổi ca' : 'Đăng ký' ?><?= $r['is_manual'] ? ' <span class="badge bg-secondary">HR thêm tay</span>' : '' ?></td>
                <td><?= $r['old_name'] ? e($r['old_name']) . ' → ' : '' ?><span class="shift-dot" style="background:<?= e($r['color']) ?>"></span><?= e($r['shift_name']) ?></td>
                <td><?= request_status_badge($r['status']) ?></td>
                <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= url('requests/view.php?type=SHIFT&id=' . $r['id']) ?>">Chi tiết</a>
                <?php if ($r['status'] === 'PENDING'): ?><form method="post" class="d-inline" onsubmit="return confirm('Hủy đơn này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Hủy</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$mine): ?><tr><td colspan="5" class="text-center text-muted py-4">Bạn chưa có đơn nào.</td></tr><?php endif; ?></tbody></table></div>
    </div></div></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
