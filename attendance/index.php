<?php
/** CHẤM CÔNG TRÊN WEB: vào / ra ca, tự tính đi muộn - về sớm theo ca được xếp */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id(); $today = date('Y-m-d');

$shift = q_one('SELECT s.* FROM work_schedules w JOIN shifts s ON s.id = w.shift_id WHERE w.user_id = ? AND w.work_date = ?', [$uid, $today]);
// Ca qua đêm bắt đầu hôm qua: nếu chưa check-out thì vẫn cho ra ca
$att = q_one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$uid, $today]);

const NO_SHIFT_MSG = 'Bạn chưa đăng ký ca làm việc hôm nay. Vui lòng liên hệ Nhân sự để được hướng dẫn / bổ sung ca.';

if (is_post()) {
    $a = input('action'); $now = date('Y-m-d H:i:s');
    if (!$shift) {                                    // chưa đăng ký / chưa được xếp ca -> không vào/ra ca được
        flash('danger', NO_SHIFT_MSG);
        if (is_ajax()) json_response(['ok' => false, 'error' => NO_SHIFT_MSG], 403);
    } elseif ($a === 'in') {
        if ($att && $att['check_in']) flash('warning', 'Hôm nay bạn đã chấm công vào rồi.');
        else {
            $late = 0;
            if ($shift) {
                $start = strtotime("$today {$shift['start_time']}");
                $late = max(0, (int) floor((time() - $start) / 60) - (int) $shift['grace_minutes']);
            }
            q('INSERT INTO attendance (user_id, work_date, check_in, late_minutes) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE check_in = VALUES(check_in), late_minutes = VALUES(late_minutes)', [$uid, $today, $now, $late]);
            log_activity('attendance', 'Chấm công vào' . ($late ? " (muộn $late phút)" : ''));
            flash('success', 'Đã chấm công vào lúc ' . date('H:i') . ($late ? " — đi muộn $late phút." : '.'));
        }
    } elseif ($a === 'out') {
        if (!$att || !$att['check_in']) flash('danger', 'Bạn chưa chấm công vào.');
        elseif ($att['check_out']) flash('warning', 'Bạn đã chấm công ra rồi.');
        else {
            $early = 0;
            if ($shift && $shift['end_time'] > $shift['start_time']) {
                $end = strtotime("$today {$shift['end_time']}");
                $early = max(0, (int) floor(($end - time()) / 60) - (int) $shift['grace_minutes']);
            }
            q('UPDATE attendance SET check_out = ?, early_minutes = ? WHERE id = ?', [$now, $early, $att['id']]);
            log_activity('attendance', 'Chấm công ra' . ($early ? " (về sớm $early phút)" : ''));
            flash('success', 'Đã chấm công ra lúc ' . date('H:i') . ($early ? " — về sớm $early phút." : '.'));
        }
    }
    redirect('attendance/index.php');
}

$month = preg_match('/^\d{4}-\d{2}$/', input('month')) ? input('month') : date('Y-m');
$rows = q_all('SELECT a.*, s.name AS shift_name FROM attendance a LEFT JOIN work_schedules w ON w.user_id = a.user_id AND w.work_date = a.work_date LEFT JOIN shifts s ON s.id = w.shift_id
               WHERE a.user_id = ? AND DATE_FORMAT(a.work_date, "%Y-%m") = ? ORDER BY a.work_date DESC', [$uid, $month]);
$sum = ['days' => 0, 'late' => 0, 'early' => 0, 'hours' => 0.0];
foreach ($rows as $r) { if ($r['check_in']) $sum['days']++; if ($r['late_minutes']) $sum['late']++; if ($r['early_minutes']) $sum['early']++; if ($r['check_in'] && $r['check_out']) $sum['hours'] += (strtotime($r['check_out']) - strtotime($r['check_in'])) / 3600; }

$pageTitle = 'Chấm công';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-fingerprint text-success"></i> Chấm công</h3>
<div class="row g-4">
    <div class="col-lg-4"><div class="card shadow-sm text-center"><div class="card-body py-4">
        <div class="display-5 fw-bold" id="clock"><?= date('H:i:s') ?></div>
        <div class="text-muted mb-3"><?= date('d/m/Y') ?></div>
        <?php if ($shift): ?><p class="mb-2"><span class="shift-dot" style="background:<?= e($shift['color']) ?>"></span><strong><?= e($shift['name']) ?></strong> <?= fmt_time($shift['start_time']) ?>–<?= fmt_time($shift['end_time']) ?></p>
        <?php else: ?><div class="alert alert-warning small text-start"><i class="bi bi-exclamation-triangle-fill"></i> <?= e(NO_SHIFT_MSG) ?></div><?php endif; ?>
        <p class="small">Vào: <strong><?= !empty($att['check_in']) ? date('H:i', strtotime($att['check_in'])) : '—' ?></strong> · Ra: <strong><?= !empty($att['check_out']) ? date('H:i', strtotime($att['check_out'])) : '—' ?></strong></p>
        <form method="post" class="d-flex gap-2 justify-content-center"><?= csrf_field() ?>
            <button name="action" value="in" class="btn btn-success btn-lg" <?= !$shift || !empty($att['check_in']) ? 'disabled' : '' ?>><i class="bi bi-box-arrow-in-right"></i> Vào ca</button>
            <button name="action" value="out" class="btn btn-danger btn-lg" <?= !$shift || empty($att['check_in']) || !empty($att['check_out']) ? 'disabled' : '' ?>><i class="bi bi-box-arrow-right"></i> Ra ca</button>
        </form>
    </div></div></div>
    <div class="col-lg-8"><div class="card shadow-sm"><div class="card-body">
        <form class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2" method="get"><h5 class="mb-0">Lịch sử chấm công</h5><input type="month" name="month" class="form-control w-auto" value="<?= e($month) ?>" onchange="this.form.submit()"></form>
        <div class="row text-center mb-3 g-2">
            <div class="col-3"><div class="fs-4 fw-bold"><?= $sum['days'] ?></div><div class="small text-muted">Ngày công</div></div>
            <div class="col-3"><div class="fs-4 fw-bold text-warning"><?= $sum['late'] ?></div><div class="small text-muted">Lần đi muộn</div></div>
            <div class="col-3"><div class="fs-4 fw-bold text-purple" style="color:#6f42c1"><?= $sum['early'] ?></div><div class="small text-muted">Lần về sớm</div></div>
            <div class="col-3"><div class="fs-4 fw-bold"><?= round($sum['hours'], 1) ?></div><div class="small text-muted">Tổng giờ</div></div>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Ngày</th><th>Ca</th><th>Vào</th><th>Ra</th><th>Ghi chú</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td><?= fmt_date($r['work_date']) ?></td><td><?= e($r['shift_name'] ?? '—') ?></td><td><?= $r['check_in'] ? date('H:i', strtotime($r['check_in'])) : '—' ?></td><td><?= $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : '—' ?></td>
            <td><?= $r['late_minutes'] ? '<span class="badge bg-warning text-dark">Muộn ' . $r['late_minutes'] . "'</span> " : '' ?><?= $r['early_minutes'] ? '<span class="badge bg-secondary">Sớm ' . $r['early_minutes'] . "'</span>" : '' ?><?= e($r['note']) ?></td></tr><?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-3">Không có dữ liệu.</td></tr><?php endif; ?></tbody></table></div>
    </div></div></div>
</div>
<script>setInterval(() => { document.getElementById('clock').textContent = new Date().toLocaleTimeString('vi-VN', { hour12: false }); }, 1000);</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
