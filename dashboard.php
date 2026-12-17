<?php
require_once __DIR__ . '/includes/init.php';
require_login();
$uid = current_user_id();
$isHr = has_role('admin', 'hr');
$today = date('Y-m-d');

/* ---- Cá nhân ---- */
$myShift = q_one('SELECT s.* FROM work_schedules w JOIN shifts s ON s.id = w.shift_id WHERE w.user_id = ? AND w.work_date = ?', [$uid, $today]);
$myAtt   = q_one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$uid, $today]);
$myPending = [];
foreach (REQUEST_TYPES as $t => $m) {
    foreach (q_all("SELECT id, created_at FROM {$m['table']} WHERE user_id = ? AND status = 'PENDING' ORDER BY id DESC LIMIT 5", [$uid]) as $r) {
        $myPending[] = ['type' => $t, 'id' => $r['id'], 'created_at' => $r['created_at']];
    }
}
$leaveTypeRow = q_one('SELECT * FROM leave_types WHERE id = 1');
$leaveQuota = $leaveTypeRow ? leave_annual_quota($uid, (int) date('Y'), $leaveTypeRow) : 0;
$leaveUsed = (float) q_val("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE user_id = ? AND leave_type_id = 1 AND status IN ('APPROVED','PENDING') AND YEAR(from_date) = YEAR(CURDATE())", [$uid]);
$leaveLeft = $leaveTypeRow ? [
    'name' => $leaveTypeRow['name'],
    'quota_days' => $leaveQuota,
    'remain' => $leaveQuota - $leaveUsed,
] : null;

/* ---- Việc chờ tôi duyệt ---- */
$toApprove = q_all("SELECT l.request_type, l.request_id, l.created_at, u.full_name
    FROM request_approval_logs l JOIN users u ON u.id = (CASE l.request_type
        WHEN 'OVERTIME' THEN (SELECT user_id FROM overtime_requests WHERE id = l.request_id)
        WHEN 'LEAVE' THEN (SELECT user_id FROM leave_requests WHERE id = l.request_id)
        ELSE (SELECT user_id FROM shift_requests WHERE id = l.request_id) END)
    WHERE l.approver_id = ? AND l.status = 'PENDING' AND l.action_type = 'APPROVE' ORDER BY l.id DESC LIMIT 6", [$uid]);

/* ---- Toàn công ty (HR/Admin) ---- */
$stats = $depChart = $otChart = null;
if ($isHr) {
    $stats = [
        'total'    => (int) q_val("SELECT COUNT(*) FROM users WHERE status = 'active'"),
        'resigned' => (int) q_val("SELECT COUNT(*) FROM users WHERE status = 'resigned'"),
        'present'  => (int) q_val('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND check_in IS NOT NULL', [$today]),
        'late'     => (int) q_val('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND late_minutes > 0', [$today]),
        'early'    => (int) q_val('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND early_minutes > 0', [$today]),
        'sched'    => (int) q_val('SELECT COUNT(*) FROM work_schedules WHERE work_date = ?', [$today]),
        'absent'   => (int) q_val("SELECT COUNT(*) FROM work_schedules w JOIN shifts s ON s.id = w.shift_id
                        WHERE w.work_date = ? AND s.start_time <= CURTIME() AND s.end_time > s.start_time
                          AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.user_id = w.user_id AND a.work_date = w.work_date AND a.check_in IS NOT NULL)
                          AND NOT EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.user_id = w.user_id AND lr.status = 'APPROVED' AND ? BETWEEN lr.from_date AND lr.to_date)", [$today, $today]),
        'ot_wait'  => (int) q_val("SELECT COUNT(*) FROM overtime_requests WHERE status = 'PENDING'"),
        'sh_wait'  => (int) q_val("SELECT COUNT(*) FROM shift_requests WHERE status = 'PENDING'"),
        'lv_wait'  => (int) q_val("SELECT COUNT(*) FROM leave_requests WHERE status = 'PENDING'"),
    ];
    $depChart = q_all("SELECT COALESCE(d.name, 'Chưa xếp phòng') AS label, COUNT(*) AS n FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.status = 'active' GROUP BY d.id, d.name ORDER BY n DESC");
    $otChart  = q_all("SELECT DATE_FORMAT(ot_date, '%m/%Y') AS label, SUM(hours) AS h FROM overtime_requests WHERE status = 'APPROVED' AND ot_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY YEAR(ot_date), MONTH(ot_date), label ORDER BY YEAR(ot_date), MONTH(ot_date)");
}

$pageTitle = 'Tổng quan';
require BASE_PATH . '/includes/header.php';
$card = fn($label, $num, $icon, $color, $href = null) =>
    '<div class="col-6 col-md-4 col-xl-2"><div class="card stat-card shadow-sm h-100" style="--stat:' . $color . '"><div class="card-body d-flex justify-content-between align-items-center">'
    . '<div><div class="text-muted small">' . e($label) . '</div><div class="stat-num">' . $num . '</div></div><i class="bi ' . $icon . ' stat-icon"></i></div>'
    . ($href ? '<a class="stretched-link" href="' . e($href) . '"></a>' : '') . '</div></div>';
?>
<h3 class="mb-3">Xin chào, <?= e($_SESSION['name']) ?> 👋</h3>

<?php if ($isHr): ?>
<div class="row g-3 mb-4">
    <?= $card('Đang làm việc', $stats['total'], 'bi-people-fill', '#0d6efd', url('employees/index.php')) ?>
    <?= $card('Đi làm hôm nay', $stats['present'] . ' / ' . $stats['sched'], 'bi-person-check-fill', '#198754', url('attendance/manage.php')) ?>
    <?= $card('Đi muộn', $stats['late'], 'bi-alarm-fill', '#fd7e14', url('attendance/manage.php')) ?>
    <?= $card('Về sớm', $stats['early'], 'bi-box-arrow-left', '#6f42c1', url('attendance/manage.php')) ?>
    <?= $card('Vắng mặt', $stats['absent'], 'bi-person-x-fill', '#dc3545', url('attendance/manage.php')) ?>
    <?= $card('Đã nghỉ việc', $stats['resigned'], 'bi-door-open-fill', '#6c757d', url('employees/index.php?status=resigned')) ?>
</div>
<div class="row g-3 mb-4">
    <?= $card('Tăng ca chờ duyệt', $stats['ot_wait'], 'bi-alarm', '#ffc107', url('requests/all.php?type=OVERTIME&status=PENDING')) ?>
    <?= $card('Ca chờ duyệt', $stats['sh_wait'], 'bi-arrow-left-right', '#0dcaf0', url('requests/all.php?type=SHIFT&status=PENDING')) ?>
    <?= $card('Nghỉ phép chờ duyệt', $stats['lv_wait'], 'bi-calendar2-x', '#20c997', url('requests/all.php?type=LEAVE&status=PENDING')) ?>
</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm mb-4"><div class="card-body">
            <h5><i class="bi bi-calendar-day text-primary"></i> Hôm nay — <?= date('d/m/Y') ?></h5>
            <?php if ($myShift): ?>
                <p class="mb-1"><span class="shift-dot" style="background:<?= e($myShift['color']) ?>"></span><strong><?= e($myShift['name']) ?></strong> (<?= fmt_time($myShift['start_time']) ?>–<?= fmt_time($myShift['end_time']) ?>)</p>
            <?php else: ?><p class="text-muted mb-1">Bạn chưa có ca làm hôm nay.</p><?php endif; ?>
            <p class="mb-2 small">
                <?php if ($myAtt && $myAtt['check_in']): ?>
                    Vào: <strong><?= date('H:i', strtotime($myAtt['check_in'])) ?></strong>
                    <?= $myAtt['late_minutes'] ? '<span class="badge bg-warning text-dark">muộn ' . $myAtt['late_minutes'] . ' phút</span>' : '' ?>
                    · Ra: <strong><?= $myAtt['check_out'] ? date('H:i', strtotime($myAtt['check_out'])) : '—' ?></strong>
                <?php else: ?>Chưa chấm công vào.<?php endif; ?>
            </p>
            <a href="<?= url('attendance/index.php') ?>" class="btn btn-sm btn-primary"><i class="bi bi-fingerprint"></i> Chấm công</a>
        </div></div>

        <div class="card shadow-sm"><div class="card-body">
            <h5><i class="bi bi-hourglass-split text-warning"></i> Đơn của tôi đang chờ duyệt</h5>
            <?php if (!$myPending): ?><p class="text-muted small mb-0">Không có đơn nào đang chờ.</p><?php endif; ?>
            <?php foreach ($myPending as $p): $r = request_get($p['type'], (int) $p['id']); ?>
                <a class="d-block text-decoration-none text-body border-bottom py-1 small" href="<?= url('requests/view.php?type=' . $p['type'] . '&id=' . $p['id']) ?>">
                    <i class="bi <?= REQUEST_TYPES[$p['type']]['icon'] ?>"></i> <?= e(request_summary($p['type'], $r)) ?>
                </a>
            <?php endforeach; ?>
            <?php if ($leaveLeft && (float) $leaveLeft['quota_days'] > 0): ?>
                <hr><div class="small">Phép năm còn lại: <strong><?= rtrim(rtrim(number_format((float) $leaveLeft['remain'], 1), '0'), '.') ?></strong> / <?= rtrim(rtrim((string) $leaveLeft['quota_days'], '0'), '.') ?> ngày</div>
            <?php endif; ?>
        </div></div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm mb-4"><div class="card-body">
            <div class="d-flex justify-content-between"><h5><i class="bi bi-check2-square text-success"></i> Đơn chờ tôi duyệt</h5><a href="<?= url('approvals/inbox.php') ?>" class="small">Xem tất cả</a></div>
            <?php if (!$toApprove): ?><p class="text-muted mb-0">Không có đơn nào cần bạn duyệt. 🎉</p><?php endif; ?>
            <div class="list-group list-group-flush">
            <?php foreach ($toApprove as $a): $r = request_get($a['request_type'], (int) $a['request_id']); ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between" href="<?= url('requests/view.php?type=' . $a['request_type'] . '&id=' . $a['request_id']) ?>">
                    <span><i class="bi <?= REQUEST_TYPES[$a['request_type']]['icon'] ?>"></i> <strong><?= e($a['full_name']) ?></strong> — <?= e(request_summary($a['request_type'], $r)) ?></span>
                    <small class="text-muted"><?= time_ago($a['created_at']) ?></small>
                </a>
            <?php endforeach; ?>
            </div>
        </div></div>

        <?php if ($isHr): ?>
        <div class="row g-4">
            <div class="col-md-6"><div class="card shadow-sm h-100"><div class="card-body"><h6>Nhân sự theo phòng ban</h6><canvas id="depChart" height="220"></canvas></div></div></div>
            <div class="col-md-6"><div class="card shadow-sm h-100"><div class="card-body"><h6>Giờ tăng ca đã duyệt (6 tháng)</h6><canvas id="otChart" height="220"></canvas></div></div></div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php if ($isHr): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('depChart'), { type: 'doughnut', data: { labels: <?= json_encode(array_column($depChart, 'label'), JSON_UNESCAPED_UNICODE) ?>, datasets: [{ data: <?= json_encode(array_map('intval', array_column($depChart, 'n'))) ?> }] }, options: { plugins: { legend: { position: 'bottom' } } } });
new Chart(document.getElementById('otChart'), { type: 'bar', data: { labels: <?= json_encode(array_column($otChart, 'label')) ?>, datasets: [{ label: 'Giờ tăng ca', data: <?= json_encode(array_map('floatval', array_column($otChart, 'h'))) ?>, backgroundColor: '#fd7e14' }] }, options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } } });
</script>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
