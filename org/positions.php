<?php
/** DANH MỤC CHỨC VỤ — dùng làm "người duyệt" trong Quy trình phê duyệt động */
require_once __DIR__ . '/../includes/init.php';
require_permission('org.manage');

if (is_post()) {
    $a = input('action'); $id = input_int('id');
    $code = strtoupper(mb_substr(input('code'), 0, 30)); $name = mb_substr(input('name'), 0, 120); $level = input_int('level');
    if ($a === 'save') {
        if ($code === '' || $name === '') flash('danger', 'Nhập đủ mã và tên chức vụ.');
        elseif (q_val('SELECT 1 FROM positions WHERE code = ? AND id <> ?', [$code, $id])) flash('danger', 'Mã chức vụ đã tồn tại.');
        elseif ($id) { q('UPDATE positions SET code = ?, name = ?, level = ? WHERE id = ?', [$code, $name, $level, $id]); log_activity('org_change', "Sửa chức vụ #$id: $name"); flash('success', 'Đã cập nhật chức vụ.'); }
        else { q('INSERT INTO positions (code, name, level) VALUES (?,?,?)', [$code, $name, $level]); log_activity('org_change', "Thêm chức vụ: $name"); flash('success', 'Đã thêm chức vụ.'); }
    } elseif ($a === 'delete') {
        $u = (int) q_val('SELECT COUNT(*) FROM users WHERE position_id = ?', [$id]);
        $s = (int) q_val('SELECT COUNT(*) FROM approval_workflow_steps WHERE approver_position_id = ?', [$id]);
        $w = (int) q_val('SELECT COUNT(*) FROM approval_workflows WHERE target_position_id = ?', [$id]);
        if ($u || $s || $w) flash('danger', "Không xóa được: đang có $u nhân viên, $s bước duyệt và $w quy trình dùng chức vụ này.");
        else { q('DELETE FROM positions WHERE id = ?', [$id]); log_activity('org_change', "Xóa chức vụ #$id"); flash('success', 'Đã xóa chức vụ.'); }
    }
    redirect('org/positions.php');
}

$rows = q_all('SELECT p.*, (SELECT COUNT(*) FROM users u WHERE u.position_id = p.id AND u.status = "active") AS n,
                      (SELECT COUNT(*) FROM approval_workflow_steps s WHERE s.approver_position_id = p.id) AS steps
               FROM positions p ORDER BY p.level DESC, p.name');
$edit = input_int('edit') ? q_one('SELECT * FROM positions WHERE id = ?', [input_int('edit')]) : null;

$pageTitle = 'Chức vụ';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-award text-primary"></i> Danh mục chức vụ</h3>
<div class="row g-4">
    <div class="col-lg-7"><div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Mã</th><th>Tên chức vụ</th><th class="text-center">Cấp</th><th class="text-center">Nhân viên</th><th class="text-center">Dùng trong bước duyệt</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $p): ?>
            <tr><td><code><?= e($p['code']) ?></code></td><td><?= e($p['name']) ?></td><td class="text-center"><?= $p['level'] ?></td><td class="text-center"><?= $p['n'] ?></td><td class="text-center"><?= $p['steps'] ?></td>
                <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?edit=<?= $p['id'] ?>"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline" onsubmit="return confirm('Xóa chức vụ này?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
        <?php endforeach; ?></tbody></table></div></div></div>
    <div class="col-lg-5"><form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
        <h5><?= $edit ? 'Sửa chức vụ' : 'Thêm chức vụ' ?></h5>
        <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <label class="form-label">Mã (viết tắt)</label><input name="code" class="form-control mb-2" required maxlength="30" value="<?= e($edit['code'] ?? '') ?>">
        <label class="form-label">Tên chức vụ</label><input name="name" class="form-control mb-2" required maxlength="120" value="<?= e($edit['name'] ?? '') ?>">
        <label class="form-label">Cấp bậc (số lớn = cấp cao)</label><input type="number" name="level" class="form-control mb-3" value="<?= (int) ($edit['level'] ?? 0) ?>">
        <div class="d-flex gap-2"><button class="btn btn-primary">Lưu</button><?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= url('org/positions.php') ?>">Hủy</a><?php endif; ?></div>
        <div class="form-text mt-2">Chức vụ ở đây sẽ xuất hiện trong ô chọn người duyệt khi cấu hình quy trình phê duyệt.</div>
    </form></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
