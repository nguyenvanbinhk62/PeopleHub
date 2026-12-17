<?php
/** PHÒNG BAN / BỘ PHẬN (cây 2 cấp trở lên) */
require_once __DIR__ . '/../includes/init.php';
require_permission('org.manage');

$canExtraLeave = is_admin() || can('leave.manage');

if (is_post()) {
    $a = input('action'); $id = input_int('id'); $name = mb_substr(input('name'), 0, 120);
    $parent = input_int('parent_id') ?: null;
    $extraLeave = $canExtraLeave ? max(0, (float) input('extra_leave_days')) : null;
    if ($a === 'save') {
        if ($name === '') {
            flash('danger', 'Vui lòng nhập tên phòng ban.');
        } elseif ($id && $parent === $id) {
            flash('danger', 'Phòng ban không thể là cha của chính nó.');
        } else {
            // chặn vòng lặp cha-con
            $p = $parent; $loop = false;
            for ($i = 0; $p && $i < 20; $i++) { if ($id && $p === $id) { $loop = true; break; } $p = (int) q_val('SELECT parent_id FROM departments WHERE id = ?', [$p]) ?: null; }
            if ($loop) { flash('danger', 'Không thể chọn phòng ban con làm phòng ban cha.'); }
            elseif ($id) {
                if ($canExtraLeave && $extraLeave !== null) {
                    q('UPDATE departments SET name = ?, parent_id = ?, extra_leave_days = ? WHERE id = ?', [$name, $parent, $extraLeave, $id]);
                } else {
                    q('UPDATE departments SET name = ?, parent_id = ? WHERE id = ?', [$name, $parent, $id]);
                }
                log_activity('org_change', "Sửa phòng ban #$id: $name"); flash('success', 'Đã cập nhật phòng ban.');
            } else {
                if ($canExtraLeave && $extraLeave !== null) {
                    q('INSERT INTO departments (name, parent_id, extra_leave_days) VALUES (?, ?, ?)', [$name, $parent, $extraLeave]);
                } else {
                    q('INSERT INTO departments (name, parent_id) VALUES (?, ?)', [$name, $parent]);
                }
                log_activity('org_change', "Thêm phòng ban: $name"); flash('success', 'Đã thêm phòng ban.');
            }
        }
    } elseif ($a === 'delete') {
        $n = (int) q_val('SELECT COUNT(*) FROM users WHERE department_id = ?', [$id]);
        $c = (int) q_val('SELECT COUNT(*) FROM departments WHERE parent_id = ?', [$id]);
        if ($n || $c) flash('danger', "Không xóa được: còn $n nhân viên và $c phòng ban con thuộc phòng này.");
        else { q('DELETE FROM departments WHERE id = ?', [$id]); log_activity('org_change', "Xóa phòng ban #$id"); flash('success', 'Đã xóa phòng ban.'); }
    }
    redirect('org/departments.php');
}

$deps = q_all('SELECT d.*, p.name AS parent_name, (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.status = "active") AS n FROM departments d LEFT JOIN departments p ON p.id = d.parent_id ORDER BY COALESCE(d.parent_id, d.id), d.parent_id IS NOT NULL, d.name');
$edit = input_int('edit') ? q_one('SELECT * FROM departments WHERE id = ?', [input_int('edit')]) : null;

$pageTitle = 'Phòng ban';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-diagram-3 text-primary"></i> Phòng ban / bộ phận</h3>
<div class="row g-4">
    <div class="col-lg-7"><div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Tên</th><th>Thuộc</th><th class="text-center">Nhân viên</th><?php if ($canExtraLeave): ?><th class="text-center">Phép độc hại</th><?php endif; ?><th></th></tr></thead><tbody>
        <?php foreach ($deps as $d): ?>
            <tr><td><?= $d['parent_id'] ? '<span class="text-muted">└─</span> ' : '<strong>' ?><?= e($d['name']) ?><?= $d['parent_id'] ? '' : '</strong>' ?></td>
                <td><?= e($d['parent_name'] ?? '—') ?></td><td class="text-center"><?= $d['n'] ?></td>
                <?php if ($canExtraLeave): ?><td class="text-center"><?= (float)($d['extra_leave_days'] ?? 0) > 0 ? '<span class="badge bg-warning text-dark">+' . rtrim(rtrim(number_format((float)$d['extra_leave_days'], 1), '0'), '.') . ' ngày</span>' : '—' ?></td><?php endif; ?>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="?edit=<?= $d['id'] ?>"><i class="bi bi-pencil"></i></a>
                    <form method="post" class="d-inline" onsubmit="return confirm('Xóa phòng ban này?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $d['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                </td></tr>
        <?php endforeach; ?>
        </tbody></table></div></div></div>
    <div class="col-lg-5"><form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
        <h5><?= $edit ? 'Sửa phòng ban' : 'Thêm phòng ban' ?></h5>
        <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <label class="form-label">Tên phòng ban</label><input name="name" class="form-control mb-2" required maxlength="120" value="<?= e($edit['name'] ?? '') ?>">
        <label class="form-label">Thuộc phòng ban (cha)</label>
        <select name="parent_id" class="form-select mb-3"><option value="">— Cấp cao nhất —</option>
            <?php foreach ($deps as $d): if ($edit && $d['id'] == $edit['id']) continue; ?><option value="<?= $d['id'] ?>" <?= ($edit['parent_id'] ?? 0) == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
        </select>
        <?php if ($canExtraLeave): ?>
        <label class="form-label">Ngày phép năm thêm (bộ phận độc hại)</label>
        <input type="number" step="0.5" min="0" max="30" name="extra_leave_days" class="form-control mb-1" value="<?= (float)($edit['extra_leave_days'] ?? 0) ?>">
        <div class="form-text mb-3">Nhân viên thuộc bộ phận này sẽ được cộng thêm số ngày phép năm này mỗi năm (tự động nếu vẫn đang làm việc). Chỉ nhân sự / quản trị mới chỉnh được.</div>
        <?php endif; ?>
        <div class="d-flex gap-2"><button class="btn btn-primary">Lưu</button><?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= url('org/departments.php') ?>">Hủy</a><?php endif; ?></div>
    </form></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
