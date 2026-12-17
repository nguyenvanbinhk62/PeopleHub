<?php
/** ĐĂNG KÝ TĂNG CA — duyệt theo luồng động đã cấu hình (request_type = OVERTIME) */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();

if (is_post()) {
    if (input('action') === 'cancel') {
        $err = cancel_request('OVERTIME', input_int('id'), $uid);
        $err ? flash('danger', $err) : flash('success', 'Đã hủy đơn tăng ca.');
        redirect('overtime/index.php');
    }
    $date = valid_date(input('ot_date')); $st = valid_time(input('start_time')); $en = valid_time(input('end_time')); $reason = mb_substr(input('reason'), 0, 1000);
    $err = null; $hours = ($st && $en) ? hours_between($st, $en) : 0;

    if (!$date) $err = 'Chọn ngày tăng ca.';
    elseif ($date < date('Y-m-d', strtotime('-3 days'))) $err = 'Chỉ đăng ký tăng ca trong vòng 3 ngày gần nhất hoặc cho ngày sắp tới.';
    elseif (!$st || !$en || $st === $en) $err = 'Nhập giờ bắt đầu / kết thúc hợp lệ.';
    elseif ($reason === '') $err = 'Vui lòng nhập lý do tăng ca.';
    else {
        $dayTotal = (float) q_val("SELECT COALESCE(SUM(hours),0) FROM overtime_requests WHERE user_id = ? AND ot_date = ? AND status IN ('PENDING','APPROVED')", [$uid, $date]);
        if ($hours > OT_MAX_HOURS_PER_DAY || $dayTotal + $hours > OT_MAX_HOURS_PER_DAY) $err = 'Vượt trần tăng ca ' . OT_MAX_HOURS_PER_DAY . ' giờ/ngày (đã đăng ký ' . $dayTotal . 'h trong ngày này).';
        elseif (q_val("SELECT 1 FROM overtime_requests WHERE user_id = ? AND ot_date = ? AND status IN ('PENDING','APPROVED') AND start_time < ? AND (end_time > ? OR end_time <= start_time)", [$uid, $date, $en > $st ? $en : '23:59:59', $st])) $err = 'Khung giờ này trùng với một đơn tăng ca khác của bạn trong ngày.';
    }
    if (!$err) {
        try {
            $newId = 0;
            with_tx(function () use ($uid, $date, $st, $en, $hours, $reason, &$newId) {
                q('INSERT INTO overtime_requests (user_id, ot_date, start_time, end_time, hours, reason) VALUES (?,?,?,?,?,?)', [$uid, $date, $st, $en, $hours, $reason]);
                $newId = (int) db()->lastInsertId();
                if ($e = submit_request('OVERTIME', $newId)) throw new RuntimeException($e);
            });
        } catch (RuntimeException $ex) { $err = $ex->getMessage(); }
    }
    if ($err) { flash('danger', $err); }
    else {
        log_activity('request_create', "Tạo đơn tăng ca #$newId ngày $date ($hours h)");
        $month = (float) q_val("SELECT COALESCE(SUM(hours),0) FROM overtime_requests WHERE user_id = ? AND status IN ('PENDING','APPROVED') AND DATE_FORMAT(ot_date,'%Y-%m') = ?", [$uid, substr($date, 0, 7)]);
        if ($month > OT_MAX_HOURS_PER_MONTH) flash('warning', "Cảnh báo: tổng giờ tăng ca tháng " . date('m/Y', strtotime($date)) . " của bạn là {$month}h, vượt trần " . OT_MAX_HOURS_PER_MONTH . 'h/tháng.');
        flash('success', 'Đã gửi đơn tăng ca cho người duyệt cấp đầu tiên.');
        redirect('requests/view.php?type=OVERTIME&id=' . $newId);
    }
}

$flow = preview_flow('OVERTIME', q_one('SELECT * FROM users WHERE id = ?', [$uid]));
$mine = q_all('SELECT * FROM overtime_requests WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$uid]);
$monthH = (float) q_val("SELECT COALESCE(SUM(hours),0) FROM overtime_requests WHERE user_id = ? AND status = 'APPROVED' AND DATE_FORMAT(ot_date,'%Y-%m') = ?", [$uid, date('Y-m')]);

$pageTitle = 'Tăng ca';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-alarm text-warning"></i> Đăng ký tăng ca</h3>
<div class="row g-4">
    <div class="col-lg-5"><form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
        <h5>Tạo đơn tăng ca</h5>
        <label class="form-label">Ngày tăng ca</label><input type="date" name="ot_date" class="form-control mb-2" required value="<?= e(input('ot_date', date('Y-m-d'))) ?>">
        <div class="row g-2 mb-2"><div class="col"><label class="form-label">Từ giờ</label><input type="time" name="start_time" id="st" class="form-control" required value="<?= e(input('start_time', '17:00')) ?>"></div>
            <div class="col"><label class="form-label">Đến giờ</label><input type="time" name="end_time" id="en" class="form-control" required value="<?= e(input('end_time', '19:00')) ?>"></div>
            <div class="col-3"><label class="form-label">Số giờ</label><input id="hrs" class="form-control" disabled></div></div>
        <label class="form-label">Lý do</label><textarea name="reason" class="form-control mb-3" rows="2" maxlength="1000" required><?= e(input('reason')) ?></textarea>
        <?php render_flow_preview($flow); ?>
        <div class="form-text mt-2">Trần tăng ca: <?= OT_MAX_HOURS_PER_DAY ?>h/ngày, <?= OT_MAX_HOURS_PER_MONTH ?>h/tháng. Tháng này đã được duyệt: <strong><?= $monthH ?>h</strong>.</div>
        <button class="btn btn-primary mt-3"><i class="bi bi-send"></i> Gửi đơn</button>
    </form></div>
    <div class="col-lg-7"><div class="card shadow-sm"><div class="card-body"><h5>Đơn tăng ca của tôi</h5>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Ngày</th><th>Giờ</th><th>Số giờ</th><th>Trạng thái</th><th></th></tr></thead><tbody>
        <?php foreach ($mine as $r): ?>
            <tr><td><?= fmt_date($r['ot_date']) ?></td><td><?= fmt_time($r['start_time']) ?>–<?= fmt_time($r['end_time']) ?></td><td><?= (float) $r['hours'] ?>h</td><td><?= request_status_badge($r['status']) ?></td>
                <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= url('requests/view.php?type=OVERTIME&id=' . $r['id']) ?>">Chi tiết</a>
                <?php if ($r['status'] === 'PENDING'): ?><form method="post" class="d-inline" onsubmit="return confirm('Hủy đơn này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Hủy</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$mine): ?><tr><td colspan="5" class="text-center text-muted py-4">Chưa có đơn tăng ca nào.</td></tr><?php endif; ?></tbody></table></div>
    </div></div></div>
</div>
<script>
const st = document.getElementById('st'), en = document.getElementById('en'), hrs = document.getElementById('hrs');
function calc() { if (!st.value || !en.value) return; let a = st.value.split(':'), b = en.value.split(':'); let m = (b[0] * 60 + +b[1]) - (a[0] * 60 + +a[1]); if (m <= 0) m += 1440; hrs.value = (m / 60).toFixed(2).replace(/\.?0+$/, ''); }
st.addEventListener('input', calc); en.addEventListener('input', calc); calc();
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
