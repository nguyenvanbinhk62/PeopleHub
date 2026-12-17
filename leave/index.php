<?php
/** ĐƠN NGHỈ PHÉP + quỹ phép (request_type = LEAVE) */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();

/** Số ngày làm việc trong khoảng (bỏ Chủ nhật) */
function leave_days(string $from, string $to, bool $half): float
{
    if ($half && $from === $to) return 0.5;
    $n = 0;
    for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) if (date('w', $t) !== '0') $n++;
    return (float) $n;
}

if (is_post()) {
    if (input('action') === 'cancel') {
        $err = cancel_request('LEAVE', input_int('id'), $uid);
        $err ? flash('danger', $err) : flash('success', 'Đã hủy đơn nghỉ phép.');
        redirect('leave/index.php');
    }
    $type = q_one('SELECT * FROM leave_types WHERE id = ? AND is_active = 1', [input_int('leave_type_id')]);
    $from = valid_date(input('from_date')); $to = valid_date(input('to_date')); $reason = mb_substr(input('reason'), 0, 1000); $handover = mb_substr(input('handover'), 0, 1000);
    $err = null; $days = 0;

    if (!$type) $err = 'Chọn loại nghỉ.';
    elseif (!$from || !$to || $to < $from) $err = 'Chọn khoảng ngày nghỉ hợp lệ.';
    elseif ($reason === '') $err = 'Vui lòng nhập lý do nghỉ.';
    else {
        $days = leave_days($from, $to, input('half') === '1');
        if ($days <= 0) $err = 'Khoảng ngày đã chọn không có ngày làm việc nào.';
        elseif (q_val("SELECT 1 FROM leave_requests WHERE user_id = ? AND status IN ('PENDING','APPROVED') AND from_date <= ? AND to_date >= ?", [$uid, $to, $from])) $err = 'Khoảng ngày này trùng với một đơn nghỉ khác của bạn.';
        elseif ((float) $type['quota_days'] > 0 || $type['name'] === 'Phép năm') {
            $yearLeave = (int) substr($from, 0, 4);
            $quota = ($type['name'] === 'Phép năm')
                ? leave_annual_quota($uid, $yearLeave, $type)
                : (float) $type['quota_days'];
            if ($quota > 0) {
                $used = (float) q_val("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE user_id = ? AND leave_type_id = ? AND status IN ('APPROVED','PENDING') AND YEAR(from_date) = ?", [$uid, $type['id'], $yearLeave]);
                if ($used + $days > $quota) $err = 'Vượt quỹ "' . $type['name'] . '": đã dùng/đang chờ ' . $used . ' / ' . $quota . ' ngày, đơn này xin thêm ' . $days . ' ngày.';
            }
        }
    }
    if (!$err) {
        try {
            $newId = 0;
            with_tx(function () use ($uid, $type, $from, $to, $days, $reason, $handover, &$newId) {
                q('INSERT INTO leave_requests (user_id, leave_type_id, from_date, to_date, days, reason, handover) VALUES (?,?,?,?,?,?,?)', [$uid, $type['id'], $from, $to, $days, $reason, $handover ?: null]);
                $newId = (int) db()->lastInsertId();
                if ($e = submit_request('LEAVE', $newId)) throw new RuntimeException($e);
            });
        } catch (RuntimeException $ex) { $err = $ex->getMessage(); }
    }
    if ($err) { flash('danger', $err); }
    else { log_activity('request_create', "Tạo đơn nghỉ phép #$newId ($from → $to)"); flash('success', 'Đã gửi đơn nghỉ phép cho người duyệt cấp đầu tiên.'); redirect('requests/view.php?type=LEAVE&id=' . $newId); }
}

$types = q_all('SELECT * FROM leave_types WHERE is_active = 1 ORDER BY id');
$year = (int) date('Y');
$balances = q_all("SELECT lt.id, lt.name, lt.quota_days,
        COALESCE((SELECT SUM(days) FROM leave_requests lr WHERE lr.user_id = ? AND lr.leave_type_id = lt.id AND lr.status = 'APPROVED' AND YEAR(lr.from_date) = ?), 0) AS used,
        COALESCE((SELECT SUM(days) FROM leave_requests lr WHERE lr.user_id = ? AND lr.leave_type_id = lt.id AND lr.status = 'PENDING' AND YEAR(lr.from_date) = ?), 0) AS waiting
    FROM leave_types lt WHERE lt.is_active = 1 ORDER BY lt.id", [$uid, $year, $uid, $year]);
// Áp dụng quỹ phép năm động (base + độc hại + tháng làm đủ công)
foreach ($balances as &$b) {
    if ($b['name'] === 'Phép năm') {
        $bd = leave_annual_breakdown($uid, $year, $b);
        $b['quota_days'] = $bd['total'];
        $b['own'] = $bd['own'];
        $b['carry'] = $bd['carry'];
        $b['extra_info'] = true;
    }
}
unset($b);
$flow = preview_flow('LEAVE', q_one('SELECT * FROM users WHERE id = ?', [$uid]));
$mine = q_all('SELECT r.*, t.name AS type_name FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 40', [$uid]);

$pageTitle = 'Nghỉ phép';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-calendar2-x text-info"></i> Nghỉ phép</h3>
<div class="row g-3 mb-4">
<?php foreach ($balances as $b): if ((float) $b['quota_days'] <= 0) continue; $left = $b['quota_days'] - $b['used'] - $b['waiting']; ?>
    <div class="col-6 col-md-3"><div class="card stat-card shadow-sm" style="--stat:#20c997"><div class="card-body py-2"><div class="small text-muted"><?= e($b['name']) ?> <?= $year ?></div>
        <div class="stat-num" style="font-size:1.5rem"><?= rtrim(rtrim(number_format((float)$left, 1), '0'), '.') ?> <small class="fs-6 text-muted">/ <?= rtrim(rtrim(number_format((float)$b['quota_days'], 1), '0'), '.') ?> ngày còn lại</small></div>
        <div class="small text-muted">Đã nghỉ <?= (float) $b['used'] ?> · chờ duyệt <?= (float) $b['waiting'] ?></div>
        <?php if (!empty($b['extra_info'])): ?>
        <div class="small text-muted mt-1">Phép năm <?= $year ?>: <?= rtrim(rtrim(number_format((float)$b['own'], 1), '0'), '.') ?> (quỹ gốc + độc hại + tháng đủ công)
            · Phép dư năm trước: <?= rtrim(rtrim(number_format((float)$b['carry'], 1), '0'), '.') ?>
            · Cộng dồn tối đa <?= (int) LEAVE_ANNUAL_MAX_ACCUMULATED ?> ngày</div>
        <?php endif; ?>
        </div></div></div>
<?php endforeach; ?>
</div>
<div class="row g-4">
    <div class="col-lg-5"><form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
        <h5>Tạo đơn nghỉ phép</h5>
        <label class="form-label">Loại nghỉ</label><select name="leave_type_id" class="form-select mb-2" required><?php foreach ($types as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['name']) ?><?= $t['is_paid'] ? '' : ' (không lương)' ?></option><?php endforeach; ?></select>
        <div class="row g-2 mb-2"><div class="col"><label class="form-label">Từ ngày</label><input type="date" name="from_date" id="lf" class="form-control" required value="<?= e(input('from_date')) ?>"></div>
            <div class="col"><label class="form-label">Đến ngày</label><input type="date" name="to_date" id="lt" class="form-control" required value="<?= e(input('to_date')) ?>"></div></div>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="half" value="1" id="half"><label class="form-check-label" for="half">Nghỉ nửa ngày (chỉ khi từ ngày = đến ngày)</label></div>
        <label class="form-label">Lý do</label><textarea name="reason" class="form-control mb-2" rows="2" required maxlength="1000"><?= e(input('reason')) ?></textarea>
        <label class="form-label">Bàn giao công việc</label><textarea name="handover" class="form-control mb-3" rows="2" maxlength="1000"><?= e(input('handover')) ?></textarea>
        <?php render_flow_preview($flow); ?>
        <div class="form-text mt-2">Chủ nhật không tính vào số ngày nghỉ.</div>
        <button class="btn btn-primary mt-2"><i class="bi bi-send"></i> Gửi đơn</button>
    </form></div>
    <div class="col-lg-7"><div class="card shadow-sm"><div class="card-body"><h5>Đơn nghỉ của tôi</h5>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Loại</th><th>Thời gian</th><th>Số ngày</th><th>Trạng thái</th><th></th></tr></thead><tbody>
        <?php foreach ($mine as $r): ?>
            <tr><td><?= e($r['type_name']) ?></td><td><?= fmt_date($r['from_date']) ?><?= $r['to_date'] !== $r['from_date'] ? ' → ' . fmt_date($r['to_date']) : '' ?></td><td><?= (float) $r['days'] ?></td><td><?= request_status_badge($r['status']) ?></td>
                <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= url('requests/view.php?type=LEAVE&id=' . $r['id']) ?>">Chi tiết</a>
                <?php if ($r['status'] === 'PENDING'): ?><form method="post" class="d-inline" onsubmit="return confirm('Hủy đơn này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Hủy</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$mine): ?><tr><td colspan="5" class="text-center text-muted py-4">Chưa có đơn nghỉ nào.</td></tr><?php endif; ?></tbody></table></div>
    </div></div></div>
</div>
<script>
const lf = document.getElementById('lf'), lt = document.getElementById('lt');
lf.addEventListener('change', () => { if (!lt.value || lt.value < lf.value) lt.value = lf.value; lt.min = lf.value; });
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
