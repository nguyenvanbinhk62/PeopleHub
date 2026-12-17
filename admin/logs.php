<?php
/** NHẬT KÝ HOẠT ĐỘNG TOÀN HỆ THỐNG (chỉ quản trị viên): lọc, phân trang, xuất CSV */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$kw   = input('q');
$act  = input('act');
$uid  = input_int('user_id');
$from = report_date_simple(input('from'));
$to   = report_date_simple(input('to'));

function report_date_simple(string $s): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

$where = '1=1'; $params = [];
if ($kw !== '') {
    $where .= ' AND (l.description LIKE ? OR l.username LIKE ? OR l.ip LIKE ? OR u.full_name LIKE ?)';
    array_push($params, "%$kw%", "%$kw%", "%$kw%", "%$kw%");
}
if ($act !== '' && isset(LOG_ACTIONS[$act])) { $where .= ' AND l.action = ?'; $params[] = $act; }
if ($uid)  { $where .= ' AND l.user_id = ?'; $params[] = $uid; }
if ($from) { $where .= ' AND l.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to)   { $where .= ' AND l.created_at < ?';  $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'; }
$base = "FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $where";

// ---- Xuất CSV theo bộ lọc hiện tại (tối đa 5000 dòng) ----
if (input('export') === 'csv') {
    $rows = q_all("SELECT l.*, u.full_name $base ORDER BY l.id DESC LIMIT 5000", $params);
    log_activity('export', 'Xuất nhật ký hoạt động (' . count($rows) . ' dòng)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="nhat-ky-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Thời gian', 'Người dùng', 'Tên đăng nhập', 'Hoạt động', 'Chi tiết', 'IP', 'Thiết bị']);
    // csv_safe(): username / mô tả nhật ký do NGƯỜI DÙNG (kể cả kẻ tấn công chưa đăng nhập) nhập được -> chặn CSV/Formula Injection khi quản trị mở bằng Excel
    foreach ($rows as $r) fputcsv($out, array_map('csv_safe', [date('d/m/Y H:i:s', strtotime($r['created_at'])), $r['full_name'] ?? '(không xác định)', $r['username'], log_action_label($r['action'])[0], $r['description'], $r['ip'], ua_short($r['user_agent'])]));
    exit;
}

$per = 30;
$total = (int) q_val("SELECT COUNT(*) $base", $params);
$pages = max(1, (int) ceil($total / $per));
$page = min(max(1, input_int('page', 1)), $pages);
$logs = q_all("SELECT l.*, u.full_name, u.avatar $base ORDER BY l.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$qsBase = ['q' => $kw, 'act' => $act, 'user_id' => $uid ?: '', 'from' => $from, 'to' => $to];
$qs = fn(array $extra = []) => http_build_query(array_filter(array_merge($qsBase, $extra), fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Nhật ký hoạt động';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-clock-history text-primary"></i> Nhật ký hoạt động</h3>
    <a class="btn btn-success" href="<?= url('admin/logs.php?' . $qs(['export' => 'csv'])) ?>"><i class="bi bi-filetype-csv"></i> Xuất CSV (theo bộ lọc)</a>
</div>
<form class="row g-2 mb-3" method="get">
    <?php if ($uid): ?><input type="hidden" name="user_id" value="<?= $uid ?>"><?php endif; ?>
    <div class="col-md-3"><input name="q" class="form-control" placeholder="Tìm người dùng, nội dung, IP" value="<?= e($kw) ?>"></div>
    <div class="col-md-3"><select name="act" class="form-select"><option value="">Tất cả hoạt động</option>
        <?php foreach (LOG_ACTIONS as $k => [$lb]): ?><option value="<?= $k ?>" <?= $act === $k ? 'selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?>
    </select></div>
    <div class="col-6 col-md-2"><input type="date" name="from" class="form-control" value="<?= e($from) ?>" title="Từ ngày"></div>
    <div class="col-6 col-md-2"><input type="date" name="to" class="form-control" value="<?= e($to) ?>" title="Đến ngày"></div>
    <div class="col-md-2 d-flex gap-1"><button class="btn btn-primary flex-grow-1">Lọc</button><a class="btn btn-outline-secondary" href="<?= url('admin/logs.php') ?>">Xóa</a></div>
</form>
<?php if ($uid): ?><div class="alert alert-info py-2">Đang lọc theo người dùng #<?= $uid ?>. <a href="<?= url('admin/logs.php?' . $qs(['user_id' => ''])) ?>">Bỏ lọc</a></div><?php endif; ?>
<div class="small text-muted mb-2"><?= number_format($total) ?> bản ghi</div>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Thời gian</th><th>Người dùng</th><th>Hoạt động</th><th>Chi tiết</th><th>IP</th><th>Thiết bị</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): [$lb, $col] = log_action_label($l['action']); ?>
        <tr>
            <td class="text-nowrap"><?= date('d/m/Y H:i:s', strtotime($l['created_at'])) ?></td>
            <td><?php if ($l['user_id']): ?><a href="<?= url('admin/logs.php?' . $qs(['user_id' => $l['user_id']])) ?>"><?= e($l['full_name'] ?? $l['username']) ?></a><br><small class="text-muted"><?= e($l['username']) ?></small>
                <?php else: ?><span class="text-muted">(không xác định)</span><?= $l['username'] ? '<br><small class="text-muted">' . e($l['username']) . '</small>' : '' ?><?php endif; ?></td>
            <td><span class="badge bg-<?= $col ?>"><?= e($lb) ?></span></td>
            <td><?= e($l['description']) ?></td>
            <td class="text-nowrap"><?= e($l['ip']) ?></td><td class="text-nowrap small"><?= e(ua_short($l['user_agent'])) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="6" class="text-center text-muted py-4">Không có bản ghi nào.</td></tr><?php endif; ?>
    </tbody></table></div></div>
<?php if ($pages > 1): ?>
    <nav class="mt-3"><ul class="pagination pagination-sm flex-wrap">
        <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/logs.php?' . $qs(['page' => $i])) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
        <li class="page-item disabled"><span class="page-link">/ <?= $pages ?> trang</span></li>
    </ul></nav>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
