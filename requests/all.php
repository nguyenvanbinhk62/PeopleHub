<?php
/** TẤT CẢ ĐƠN TỪ (HR / Admin) — lọc theo loại, trạng thái, người nộp, thời gian */
require_once __DIR__ . '/../includes/init.php';
require_permission('request.view_all');

$type = request_type_ok(input('type')) ? input('type') : '';
$status = in_array(input('status'), ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'], true) ? input('status') : '';
$kw = input('q'); $from = valid_date(input('from')); $to = valid_date(input('to'));

$parts = [];
foreach (REQUEST_TYPES as $t => $m) {
    if ($type && $type !== $t) continue;
    $parts[] = "SELECT '$t' AS rtype, r.id, r.user_id, r.status, r.created_at, r.finished_at FROM {$m['table']} r";
}
$union = implode(' UNION ALL ', $parts);
$where = '1=1'; $params = [];
if ($status) { $where .= ' AND x.status = ?'; $params[] = $status; }
if ($kw !== '') { $where .= ' AND (u.full_name LIKE ? OR u.employee_code LIKE ?)'; array_push($params, "%$kw%", "%$kw%"); }
if ($from) { $where .= ' AND x.created_at >= ?'; $params[] = "$from 00:00:00"; }
if ($to) { $where .= ' AND x.created_at < ?'; $params[] = date('Y-m-d', strtotime("$to +1 day")) . ' 00:00:00'; }
$total = (int) q_val("SELECT COUNT(*) FROM ($union) x JOIN users u ON u.id = x.user_id WHERE $where", $params);
[$off, $pages, $page] = paginate($total, 25, input_int('page', 1));
$rows = q_all("SELECT x.*, u.full_name, u.employee_code, p.name AS pos_name,
        (SELECT l.approver_id FROM request_approval_logs l WHERE l.request_type = x.rtype AND l.request_id = x.id AND l.status = 'PENDING' LIMIT 1) AS pending_approver
    FROM ($union) x JOIN users u ON u.id = x.user_id LEFT JOIN positions p ON p.id = u.position_id WHERE $where ORDER BY x.created_at DESC LIMIT 25 OFFSET $off", $params);
$qs = fn($e = []) => http_build_query(array_filter(array_merge(['type' => $type, 'status' => $status, 'q' => $kw, 'from' => $from, 'to' => $to], $e)));

$pageTitle = 'Tất cả đơn từ';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-collection text-primary"></i> Tất cả đơn từ <small class="text-muted fs-6">(<?= $total ?>)</small></h3>
<form class="row g-2 mb-3" method="get">
    <div class="col-md-2"><select name="type" class="form-select"><option value="">Mọi loại đơn</option><?php foreach (REQUEST_TYPES as $k => $m): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($m['label']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select name="status" class="form-select"><option value="">Mọi trạng thái</option><?php foreach (['PENDING' => 'Đang chờ duyệt', 'APPROVED' => 'Đã duyệt', 'REJECTED' => 'Từ chối', 'CANCELLED' => 'Đã hủy'] as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><input name="q" class="form-control" placeholder="Tên / mã nhân viên" value="<?= e($kw) ?>"></div>
    <div class="col-6 col-md-2"><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div><div class="col-6 col-md-2"><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Lọc</button></div>
</form>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>#</th><th>Loại</th><th>Người nộp</th><th>Nội dung</th><th>Đang chờ</th><th>Trạng thái</th><th>Gửi lúc</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $x): $r = request_get($x['rtype'], (int) $x['id']); $m = REQUEST_TYPES[$x['rtype']]; ?>
        <tr><td><?= $x['id'] ?></td><td><i class="bi <?= $m['icon'] ?>"></i> <?= e($m['label']) ?></td><td><strong><?= e($x['full_name']) ?></strong><br><small class="text-muted"><?= e($x['employee_code']) ?> · <?= e($x['pos_name'] ?? '') ?></small></td>
            <td><?= e(request_summary($x['rtype'], $r)) ?></td><td class="small"><?= $x['pending_approver'] ? e(q_val('SELECT full_name FROM users WHERE id = ?', [$x['pending_approver']])) : '—' ?></td>
            <td><?= request_status_badge($x['status']) ?></td><td class="small"><?= fmt_dt($x['created_at']) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('requests/view.php?type=' . $x['rtype'] . '&id=' . $x['id']) ?>">Chi tiết</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Không có đơn nào.</td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($pages > 1): ?><nav class="mt-3"><ul class="pagination pagination-sm flex-wrap"><?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
