<?php
/** DANH MỤC LOẠI NGHỈ & QUỸ PHÉP */
require_once __DIR__ . '/../includes/init.php';
require_permission('leave.manage');

if (is_post()) {
    $a = input('action'); $id = input_int('id');
    if ($a === 'save') {
        $name = mb_substr(input('name'), 0, 80); $quota = max(0, (float) input('quota_days'));
        if ($name === '') flash('danger', 'Nhập tên loại nghỉ.');
        else {
            $p = [$name, input('is_paid') === '1' ? 1 : 0, $quota, input('is_active') === '1' ? 1 : 0];
            if ($id) q('UPDATE leave_types SET name=?, is_paid=?, quota_days=?, is_active=? WHERE id=?', [...$p, $id]);
            else q('INSERT INTO leave_types (name, is_paid, quota_days, is_active) VALUES (?,?,?,?)', $p);
            log_activity('org_change', ($id ? 'Sửa' : 'Thêm') . " loại nghỉ: $name"); flash('success', 'Đã lưu loại nghỉ.');
        }
    } elseif ($a === 'delete') {
        if (q_val('SELECT 1 FROM leave_requests WHERE leave_type_id = ? LIMIT 1', [$id])) flash('danger', 'Loại nghỉ đã có đơn — hãy tắt "Đang dùng" thay vì xóa.');
        else { q('DELETE FROM leave_types WHERE id = ?', [$id]); flash('success', 'Đã xóa.'); }
    }
    redirect('leave/types.php');
}
$rows = q_all('SELECT * FROM leave_types ORDER BY id');
$edit = input_int('edit') ? q_one('SELECT * FROM leave_types WHERE id = ?', [input_int('edit')]) : null;

$pageTitle = 'Loại nghỉ phép';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-calendar-heart text-primary"></i> Loại nghỉ phép & quỹ phép</h3>
<div class="row g-4">
    <div class="col-lg-7"><div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Loại</th><th>Có lương</th><th>Quỹ / năm</th><th>Trạng thái</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= $r['is_paid'] ? 'Có' : 'Không' ?></td><td><?= (float) $r['quota_days'] > 0 ? (float) $r['quota_days'] . ' ngày' : 'Không giới hạn' ?></td><td><?= $r['is_active'] ? '<span class="badge bg-success">Đang dùng</span>' : '<span class="badge bg-secondary">Tắt</span>' ?></td>
            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?edit=<?= $r['id'] ?>"><i class="bi bi-pencil"></i></a>
            <form method="post" class="d-inline" onsubmit="return confirm('Xóa?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr><?php endforeach; ?>
        </tbody></table></div></div></div>
    <div class="col-lg-5"><form method="post" class="card card-body shadow-sm"><?= csrf_field() ?><h5><?= $edit ? 'Sửa loại nghỉ' : 'Thêm loại nghỉ' ?></h5>
        <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <label class="form-label">Tên</label><input name="name" class="form-control mb-2" required maxlength="80" value="<?= e($edit['name'] ?? '') ?>">
        <label class="form-label">Quỹ ngày / năm (0 = không giới hạn)</label><input type="number" step="0.5" min="0" name="quota_days" class="form-control mb-1" value="<?= (float) ($edit['quota_days'] ?? 0) ?>">
        <div class="form-text mb-2">Với loại <strong>Phép năm</strong>: số này là quỹ gốc. Hệ thống tự cộng thêm ngày phép độc hại của bộ phận (cấu hình ở Phòng ban) + số tháng làm đủ công theo lịch ca trong năm. Phép năm chưa dùng được cộng dồn sang năm sau, tổng tối đa <?= (int) LEAVE_ANNUAL_MAX_ACCUMULATED ?> ngày.</div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_paid" value="1" id="p" <?= ($edit['is_paid'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="p">Nghỉ có lương</label></div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="a" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="a">Đang dùng</label></div>
        <div class="d-flex gap-2"><button class="btn btn-primary">Lưu</button><?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= url('leave/types.php') ?>">Hủy</a><?php endif; ?></div>
    </form></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
