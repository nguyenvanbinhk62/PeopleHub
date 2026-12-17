<?php
/** HỘP THƯ "CHỜ TÔI DUYỆT" + lịch sử tôi đã xử lý. Duyệt hàng loạt. */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();

if (is_post()) {
    $ok = $fail = 0; $lastErr = null;
    foreach ((array) ($_POST['sel'] ?? []) as $key) {            // key dạng "OVERTIME:12"
        [$t, $i] = array_pad(explode(':', (string) $key, 2), 2, 0);
        $err = process_decision($t, (int) $i, $uid, 'APPROVE', input('comment'));
        if ($err) { $fail++; $lastErr = $err; } else { $ok++; }
    }
    if ($ok) flash('success', "Đã duyệt $ok đơn.");
    if ($fail) flash('danger', "$fail đơn không duyệt được" . ($lastErr ? ": $lastErr" : '.'));
    if (!$ok && !$fail) flash('warning', 'Bạn chưa chọn đơn nào.');
    redirect('approvals/inbox.php');
}

$tab = input('tab') === 'done' ? 'done' : 'todo';
$filterType = request_type_ok(input('type')) ? input('type') : '';
$sql = "SELECT l.id AS log_id, l.request_type, l.request_id, l.step_order, l.status, l.approved_at, l.created_at, l.comment
        FROM request_approval_logs l WHERE l.approver_id = ? AND l.action_type = 'APPROVE' AND l.status " . ($tab === 'todo' ? "= 'PENDING'" : "IN ('APPROVED','REJECTED')")
     . ($filterType ? ' AND l.request_type = ?' : '') . ' ORDER BY ' . ($tab === 'todo' ? 'l.id ASC' : 'l.approved_at DESC') . ' LIMIT 100';
$logs = q_all($sql, $filterType ? [$uid, $filterType] : [$uid]);
$notified = $tab === 'todo' ? q_all("SELECT l.request_type, l.request_id, l.approved_at FROM request_approval_logs l WHERE l.approver_id = ? AND l.action_type = 'NOTIFY' AND l.status = 'NOTIFIED' ORDER BY l.approved_at DESC LIMIT 10", [$uid]) : [];

$pageTitle = 'Chờ tôi duyệt';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-check2-square text-success"></i> Duyệt đơn</h3>
<div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
    <ul class="nav nav-pills">
        <li class="nav-item"><a class="nav-link <?= $tab === 'todo' ? 'active' : '' ?>" href="?tab=todo">Chờ tôi duyệt <?php if ($tab === 'todo' && $logs): ?><span class="badge bg-light text-dark"><?= count($logs) ?></span><?php endif; ?></a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'done' ? 'active' : '' ?>" href="?tab=done">Tôi đã xử lý</a></li>
    </ul>
    <form method="get" class="d-flex gap-2"><input type="hidden" name="tab" value="<?= $tab ?>">
        <select name="type" class="form-select" onchange="this.form.submit()"><option value="">Mọi loại đơn</option><?php foreach (REQUEST_TYPES as $k => $m): ?><option value="<?= $k ?>" <?= $filterType === $k ? 'selected' : '' ?>><?= e($m['label']) ?></option><?php endforeach; ?></select></form>
</div>

<form method="post"><?= csrf_field() ?>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><?php if ($tab === 'todo'): ?><th style="width:34px"><input type="checkbox" class="form-check-input" id="all"></th><?php endif; ?><th>Loại</th><th>Người nộp</th><th>Nội dung</th><th>Bước</th><th><?= $tab === 'todo' ? 'Nhận lúc' : 'Kết quả' ?></th><th></th></tr></thead><tbody>
    <?php foreach ($logs as $l): $r = request_get($l['request_type'], (int) $l['request_id']); if (!$r) continue; $m = REQUEST_TYPES[$l['request_type']]; ?>
        <tr><?php if ($tab === 'todo'): ?><td><input type="checkbox" class="form-check-input row-chk" name="sel[]" value="<?= $l['request_type'] . ':' . $l['request_id'] ?>"></td><?php endif; ?>
            <td><span class="badge bg-<?= $m['color'] ?> <?= in_array($m['color'], ['warning', 'info'], true) ? 'text-dark' : '' ?>"><i class="bi <?= $m['icon'] ?>"></i> <?= e($m['label']) ?></span></td>
            <td><strong><?= e($r['full_name']) ?></strong><br><small class="text-muted"><?= e($r['position_name'] ?? '') ?> · <?= e($r['department_name'] ?? '') ?></small></td>
            <td><?= e(request_summary($l['request_type'], $r)) ?></td><td>Bước <?= $l['step_order'] ?></td>
            <td class="small"><?= $tab === 'todo' ? time_ago($l['created_at']) : (($l['status'] === 'APPROVED' ? '<span class="badge bg-success">Đã duyệt</span>' : '<span class="badge bg-danger">Từ chối</span>') . '<br>' . fmt_dt($l['approved_at'])) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= url('requests/view.php?type=' . $l['request_type'] . '&id=' . $l['request_id']) ?>"><?= $tab === 'todo' ? 'Xem & duyệt' : 'Chi tiết' ?></a></td></tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-inbox fs-1 d-block mb-2"></i><?= $tab === 'todo' ? 'Không có đơn nào đang chờ bạn duyệt.' : 'Chưa có đơn nào bạn đã xử lý.' ?></td></tr><?php endif; ?>
    </tbody></table></div></div>
<?php if ($tab === 'todo' && $logs): ?>
<div class="d-flex gap-2 mt-3 flex-wrap"><input name="comment" class="form-control w-auto flex-grow-1" style="max-width:420px" placeholder="Ghi chú khi duyệt hàng loạt (không bắt buộc)">
    <button class="btn btn-success" onclick="return confirm('Duyệt tất cả đơn đã chọn?')"><i class="bi bi-check2-all"></i> Duyệt các đơn đã chọn</button>
    <span class="align-self-center small text-muted">Muốn từ chối: mở từng đơn và nhập lý do.</span></div>
<?php endif; ?>
</form>

<?php if ($notified): ?>
<h6 class="mt-4"><i class="bi bi-megaphone text-info"></i> Thông tin đã chuyển đến tôi (chỉ để biết)</h6>
<div class="list-group shadow-sm"><?php foreach ($notified as $n): $r = request_get($n['request_type'], (int) $n['request_id']); if (!$r) continue; ?>
    <a class="list-group-item list-group-item-action d-flex justify-content-between" href="<?= url('requests/view.php?type=' . $n['request_type'] . '&id=' . $n['request_id']) ?>"><span><strong><?= e($r['full_name']) ?></strong> — <?= e(request_summary($n['request_type'], $r)) ?> <?= request_status_badge($r['status']) ?></span><small class="text-muted"><?= fmt_dt($n['approved_at']) ?></small></a><?php endforeach; ?></div>
<?php endif; ?>
<script>document.getElementById('all')?.addEventListener('change', e => document.querySelectorAll('.row-chk').forEach(c => c.checked = e.target.checked));</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
