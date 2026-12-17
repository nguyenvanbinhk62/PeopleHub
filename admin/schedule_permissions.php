<?php
/**
 * QUẢN TRỊ > PHÂN QUYỀN LỊCH LÀM VIỆC
 * Cấp cho 1 tài khoản quyền chia lịch (xếp ca + import/export) cho 1 bộ phận (gồm các bộ phận con).
 * Chỉ tài khoản được cấp quyền (và quản trị viên) mới import/export được lịch.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

if (is_post()) {
    $a = input('action');
    if ($a === 'grant') {
        $user = q_one("SELECT id, full_name, username FROM users WHERE id = ? AND status = 'active'", [input_int('user_id')]);
        $deps = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['department_ids'] ?? [])))));
        $deps = $deps ? array_column(q_all('SELECT id FROM departments WHERE id IN (' . implode(',', array_fill(0, count($deps), '?')) . ')', $deps), 'id') : [];
        if (!$user) flash('danger', 'Chọn tài khoản hợp lệ (đang làm việc).');
        elseif (!$deps) flash('danger', 'Chọn ít nhất 1 bộ phận.');
        else {
            $n = 0;
            foreach ($deps as $d) $n += q('INSERT IGNORE INTO schedule_permissions (user_id, department_id, granted_by) VALUES (?,?,?)', [$user['id'], $d, current_user_id()])->rowCount();
            log_activity('schedule_perm', "Cấp quyền chia lịch cho {$user['username']} (#{$user['id']}): bộ phận " . implode(',', $deps));
            flash('success', $n ? "Đã cấp quyền chia lịch cho {$user['full_name']} ($n bộ phận)." : 'Tài khoản đã có quyền ở các bộ phận đã chọn.');
        }
    } elseif ($a === 'revoke') {
        $p = q_one('SELECT p.*, u.username FROM schedule_permissions p JOIN users u ON u.id = p.user_id WHERE p.id = ?', [input_int('id')]);
        if ($p) {
            q('DELETE FROM schedule_permissions WHERE id = ?', [$p['id']]);
            log_activity('schedule_perm', "Thu hồi quyền chia lịch của {$p['username']} (#{$p['user_id']}) ở bộ phận #{$p['department_id']}");
            flash('success', 'Đã thu hồi quyền.');
        }
    }
    redirect('admin/schedule_permissions.php');
}

$rows = q_all("SELECT p.id, p.created_at, u.full_name, u.username, u.employee_code, u.status, d.name AS dep, g.full_name AS granted_name,
                      (SELECT COUNT(*) FROM departments c WHERE c.parent_id = p.department_id) AS child_count
               FROM schedule_permissions p JOIN users u ON u.id = p.user_id JOIN departments d ON d.id = p.department_id LEFT JOIN users g ON g.id = p.granted_by
               ORDER BY u.full_name, d.name");
$users = q_all("SELECT u.id, u.full_name, u.employee_code, p.name AS pos FROM users u LEFT JOIN positions p ON p.id = u.position_id WHERE u.status = 'active' ORDER BY u.full_name");
$deps = q_all('SELECT id, name FROM departments ORDER BY name');

$pageTitle = 'Phân quyền lịch làm việc';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-shield-check text-primary"></i> Phân quyền lịch làm việc</h3>
<div class="alert alert-info small">Tài khoản được cấp quyền cho một bộ phận (gồm các bộ phận con) sẽ <strong>xếp ca và import/export lịch làm việc</strong> của bộ phận đó. Tài khoản không được cấp quyền (kể cả Nhân sự) <strong>không import/export được</strong>. Quản trị viên luôn có quyền. Mọi thao tác chỉ áp dụng cho ngày từ hôm nay trở đi.</div>
<div class="row g-4">
    <div class="col-lg-4">
        <form method="post" class="card card-body shadow-sm"><?= csrf_field() ?><input type="hidden" name="action" value="grant">
            <h5>Cấp quyền</h5>
            <label class="form-label">Tài khoản được phân công chia lịch</label>
            <select name="user_id" class="form-select mb-2" required><option value="">— Chọn tài khoản —</option>
                <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>"><?= e($u['full_name']) ?> (<?= e($u['employee_code']) ?><?= $u['pos'] ? ' · ' . e($u['pos']) : '' ?>)</option><?php endforeach; ?></select>
            <label class="form-label">Bộ phận (chọn được nhiều)</label>
            <select name="department_ids[]" class="form-select mb-3" multiple size="6" required><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select>
            <button class="btn btn-primary"><i class="bi bi-plus-circle"></i> Cấp quyền</button>
        </form>
    </div>
    <div class="col-lg-8"><div class="card shadow-sm"><div class="card-body"><h5>Tài khoản đang có quyền</h5>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Tài khoản</th><th>Bộ phận</th><th>Cấp bởi</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['full_name']) ?><br><small class="text-muted"><?= e($r['username']) ?> · <?= e($r['employee_code']) ?><?= $r['status'] !== 'active' ? ' · <span class="text-danger">không hoạt động</span>' : '' ?></small></td>
                <td><?= e($r['dep']) ?><?= $r['child_count'] ? ' <small class="text-muted">(+ bộ phận con)</small>' : '' ?></td>
                <td><small><?= e($r['granted_name'] ?? '—') ?><br><?= fmt_dt($r['created_at']) ?></small></td>
                <td class="text-end"><form method="post" onsubmit="return confirm('Thu hồi quyền này?')"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Thu hồi</button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-muted py-4">Chưa cấp quyền cho ai (chỉ quản trị viên import/export được).</td></tr><?php endif; ?></tbody></table></div>
    </div></div></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
