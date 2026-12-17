<?php
/** BÁO CÁO THÁNG: công, đi muộn/về sớm, tăng ca, nghỉ phép theo nhân viên — xuất CSV (mở được bằng Excel) */
require_once __DIR__ . '/../includes/init.php';
require_permission('report.view');

$month = preg_match('/^\d{4}-\d{2}$/', input('month')) ? input('month') : date('Y-m');
$dep = input_int('dep');
$first = "$month-01"; $last = date('Y-m-t', strtotime($first));

$rows = q_all("SELECT u.employee_code, u.full_name, d.name AS dep_name, p.name AS pos_name,
    (SELECT COUNT(*) FROM attendance a WHERE a.user_id = u.id AND a.work_date BETWEEN ? AND ? AND a.check_in IS NOT NULL) AS work_days,
    (SELECT COUNT(*) FROM attendance a WHERE a.user_id = u.id AND a.work_date BETWEEN ? AND ? AND a.late_minutes > 0) AS late_times,
    (SELECT COALESCE(SUM(a.late_minutes),0) FROM attendance a WHERE a.user_id = u.id AND a.work_date BETWEEN ? AND ?) AS late_min,
    (SELECT COUNT(*) FROM attendance a WHERE a.user_id = u.id AND a.work_date BETWEEN ? AND ? AND a.early_minutes > 0) AS early_times,
    (SELECT COALESCE(SUM(o.hours),0) FROM overtime_requests o WHERE o.user_id = u.id AND o.status = 'APPROVED' AND o.ot_date BETWEEN ? AND ?) AS ot_hours,
    (SELECT COALESCE(SUM(l.days),0) FROM leave_requests l WHERE l.user_id = u.id AND l.status = 'APPROVED' AND l.from_date BETWEEN ? AND ?) AS leave_days
    FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id
    WHERE u.status = 'active'" . ($dep ? ' AND u.department_id = ?' : '') . ' ORDER BY d.name, u.full_name',
    array_merge(array_merge(...array_fill(0, 6, [$first, $last])), $dep ? [$dep] : []));

if (input('export') === 'csv') {
    log_activity('export', "Xuất báo cáo tháng $month (" . count($rows) . ' dòng)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bao-cao-' . $month . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");      // BOM để Excel đọc đúng tiếng Việt
    fputcsv($out, ['Mã NV', 'Họ tên', 'Phòng ban', 'Chức vụ', 'Ngày công', 'Số lần đi muộn', 'Tổng phút muộn', 'Số lần về sớm', 'Giờ tăng ca (đã duyệt)', 'Ngày nghỉ phép (đã duyệt)']);
    foreach ($rows as $r) fputcsv($out, array_map('csv_safe', [$r['employee_code'], $r['full_name'], $r['dep_name'], $r['pos_name'], $r['work_days'], $r['late_times'], $r['late_min'], $r['early_times'], $r['ot_hours'], $r['leave_days']]));
    exit;
}
$deps = q_all('SELECT id, name FROM departments ORDER BY name');
$tot = ['work_days' => 0, 'ot_hours' => 0, 'leave_days' => 0, 'late_times' => 0];
foreach ($rows as $r) foreach ($tot as $k => $_) $tot[$k] += $r[$k];

$pageTitle = 'Báo cáo';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><h3 class="mb-0"><i class="bi bi-graph-up-arrow text-primary"></i> Báo cáo nhân sự tháng <?= date('m/Y', strtotime($first)) ?></h3>
<form class="d-flex gap-2" method="get"><input type="month" name="month" value="<?= e($month) ?>" class="form-control" onchange="this.form.submit()">
    <select name="dep" class="form-select" onchange="this.form.submit()"><option value="">Mọi phòng ban</option><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>" <?= $dep == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <a class="btn btn-success text-nowrap" href="?<?= http_build_query(['month' => $month, 'dep' => $dep ?: '', 'export' => 'csv']) ?>"><i class="bi bi-file-earmark-excel"></i> Xuất CSV</a></form></div>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Mã NV</th><th>Họ tên</th><th>Phòng ban</th><th>Chức vụ</th><th class="text-end">Ngày công</th><th class="text-end">Đi muộn (lần)</th><th class="text-end">Phút muộn</th><th class="text-end">Về sớm (lần)</th><th class="text-end">Giờ tăng ca</th><th class="text-end">Ngày nghỉ phép</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><code><?= e($r['employee_code']) ?></code></td><td><?= e($r['full_name']) ?></td><td><?= e($r['dep_name'] ?? '—') ?></td><td><?= e($r['pos_name'] ?? '—') ?></td>
        <td class="text-end"><?= $r['work_days'] ?></td><td class="text-end"><?= $r['late_times'] ?></td><td class="text-end"><?= $r['late_min'] ?></td><td class="text-end"><?= $r['early_times'] ?></td><td class="text-end"><?= (float) $r['ot_hours'] ?></td><td class="text-end"><?= (float) $r['leave_days'] ?></td></tr><?php endforeach; ?>
    </tbody><tfoot class="table-light fw-bold"><tr><td colspan="4">Tổng cộng (<?= count($rows) ?> nhân viên)</td><td class="text-end"><?= $tot['work_days'] ?></td><td class="text-end"><?= $tot['late_times'] ?></td><td></td><td></td><td class="text-end"><?= (float) $tot['ot_hours'] ?></td><td class="text-end"><?= (float) $tot['leave_days'] ?></td></tr></tfoot></table></div></div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
