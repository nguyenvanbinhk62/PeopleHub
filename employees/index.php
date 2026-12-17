<?php
/** HỒ SƠ NHÂN VIÊN: danh sách + lọc + khóa/nghỉ việc/reset mật khẩu */
require_once __DIR__ . '/../includes/init.php';
require_permission('employee.manage');
require_once BASE_PATH . '/includes/employee_io.php';

$canEdit = can_edit_employee_info();

if (is_post()) {
    $id = input_int('user_id'); $a = input('action');
    $u = q_one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$u) { flash('danger', 'Không tìm thấy nhân viên.'); }
    elseif ($id === current_user_id()) { flash('danger', 'Không thể tự thay đổi trạng thái / mật khẩu của chính mình tại đây.'); }
    elseif (in_array($u['role'], ['admin', 'hr'], true) && !is_admin()) { flash('danger', 'Chỉ Quản trị viên được thao tác trên tài khoản Quản trị / Nhân sự.'); }
    elseif (!$canEdit && in_array($a, ['reset', 'status'], true)) {
        // Khi công tắc HR tắt: chặn reset mật khẩu và đổi trạng thái tay trên danh sách
        flash('danger', 'Tài khoản Nhân sự hiện không được phép sửa thông tin / reset mật khẩu nhân viên. Dùng Nhập Excel nếu cần cập nhật hàng loạt, hoặc liên hệ Quản trị viên.');
    } elseif ($a === 'status' && in_array(input('status'), ['active', 'blocked', 'resigned'], true)) {
        q('UPDATE users SET status = ? WHERE id = ?', [input('status'), $id]);
        log_activity('employee_status', "{$u['username']} (#$id): {$u['status']} → " . input('status'));
        flash('success', 'Đã cập nhật trạng thái.');
    } elseif ($a === 'reset') {
        $tmp = generate_temp_password();
        q('UPDATE users SET password = ?, must_change_pw = 1 WHERE id = ?', [password_hash($tmp, PASSWORD_DEFAULT), $id]);
        log_activity('password_reset', "Reset mật khẩu của {$u['username']} (#$id) (mật khẩu tạm ngẫu nhiên)");
        notify($id, 'Mật khẩu của bạn đã được đặt lại. Hãy đăng nhập bằng mật khẩu tạm do quản trị cung cấp và đổi mật khẩu mới.', BASE_URL . '/profile.php?tab=password');
        flash('success', "Đã đặt lại mật khẩu của {$u['username']}. Mật khẩu tạm (chỉ hiện 1 lần): $tmp");
    }
    redirect('employees/index.php?' . http_build_query(array_filter(['q' => input('q'), 'dep' => input('dep'), 'pos' => input('pos'), 'role' => input('filter_role'), 'status' => input('filter_status') ?: 'all', 'page' => input('page')])));
}

$kw = input('q'); $dep = input_int('dep'); $pos = input_int('pos'); $st = input('status', 'active');
$roleF = in_array(input('role'), ['admin', 'hr', 'teacher', 'employee', 'student'], true) ? input('role') : '';
if (!in_array($st, ['active', 'blocked', 'resigned'], true)) $st = '';
[$where, $params] = employee_filter_sql(['q' => $kw, 'dep' => $dep, 'pos' => $pos, 'status' => $st, 'role' => $roleF]);

$total = (int) q_val("SELECT COUNT(*) FROM users u WHERE $where", $params);
[$off, $pages, $page] = paginate($total, 20, input_int('page', 1));
$rows = q_all("SELECT u.*, d.name AS dep_name, p.name AS pos_name, m.full_name AS mgr_name
    FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id LEFT JOIN users m ON m.id = u.manager_id
    WHERE $where ORDER BY u.employee_code LIMIT 20 OFFSET $off", $params);
$deps = q_all('SELECT id, name FROM departments ORDER BY name'); $poss = q_all('SELECT id, name FROM positions ORDER BY level DESC');
$qs = fn($extra = []) => http_build_query(array_filter(array_merge(['q' => $kw, 'dep' => $dep, 'pos' => $pos, 'role' => $roleF, 'status' => $st ?: 'all'], $extra), fn($v) => $v !== '' && $v !== 0 && $v !== null));
$roleCounts = array_column(q_all('SELECT role, COUNT(*) AS n FROM users GROUP BY role'), 'n', 'role');
$canIO = can_import_employees();

$pageTitle = 'Hồ sơ nhân viên';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-people text-primary"></i> Hồ sơ nhân viên <small class="text-muted fs-6">(<?= $total ?>)</small></h3>
    <div class="d-flex gap-2 flex-wrap">
    <?php if ($canIO): ?>
        <a class="btn btn-success" href="<?= url('employees/import.php') ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Nhập / xuất Excel</a>
        <a class="btn btn-outline-success" href="<?= url('employees/import.php?action=export&' . $qs()) ?>" title="Xuất đúng danh sách đang lọc"><i class="bi bi-download"></i> Xuất danh sách lọc</a>
    <?php endif; ?>
    <?php if ($canEdit): ?>
        <a class="btn btn-primary" href="<?= url('employees/form.php') ?>"><i class="bi bi-person-plus"></i> Thêm 1 nhân viên</a>
    <?php endif; ?>
    </div>
</div>
<div class="d-flex flex-wrap gap-1 mb-2 small">
    <?php foreach (['' => 'Tất cả', 'student' => 'Học viên', 'employee' => 'Nhân viên', 'teacher' => 'Giảng viên', 'hr' => 'Nhân sự', 'admin' => 'Quản trị'] as $rk => $rl): ?>
        <a class="badge rounded-pill text-decoration-none <?= $roleF === $rk ? 'bg-primary' : 'bg-light text-dark border' ?>" href="?<?= $qs(['role' => $rk, 'page' => null]) ?>"><?= $rl ?> <?= $rk === '' ? array_sum($roleCounts) : (int) ($roleCounts[$rk] ?? 0) ?></a>
    <?php endforeach; ?>
</div>
<form class="row g-2 mb-3" method="get">
    <div class="col-md-3"><input type="hidden" name="role" value="<?= e($roleF) ?>"><input name="q" class="form-control" placeholder="Tìm tên, mã NV, username, email" value="<?= e($kw) ?>"></div>
    <div class="col-md-2"><select name="dep" class="form-select"><option value="">Mọi phòng ban</option><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>" <?= $dep == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select name="pos" class="form-select"><option value="">Mọi chức vụ</option><?php foreach ($poss as $d): ?><option value="<?= $d['id'] ?>" <?= $pos == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select name="status" class="form-select"><option value="all">Mọi trạng thái</option><?php foreach (['active', 'blocked', 'resigned'] as $s): ?><option value="<?= $s ?>" <?= $st === $s ? 'selected' : '' ?>><?= user_status_label($s)[0] ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Lọc</button></div>
</form>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Mã NV</th><th>Họ tên</th><th>Phòng ban</th><th>Chức vụ</th><th>Quản lý trực tiếp</th><th>Quyền</th><th>Trạng thái</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $u): [$sl, $sc] = user_status_label($u['status']); ?>
        <tr>
            <td><code><?= e($u['employee_code']) ?></code></td>
            <td><img src="<?= avatar_url($u) ?>" width="28" height="28" class="rounded-circle me-1" style="object-fit:cover" alt=""><strong><?= e($u['full_name']) ?></strong><br><small class="text-muted"><?= e($u['username']) ?> · <?= e($u['email']) ?></small></td>
            <td><?= e($u['dep_name'] ?? '—') ?></td><td><?= e($u['pos_name'] ?? '—') ?></td><td><?= e($u['mgr_name'] ?? '—') ?></td>
            <td><span class="badge bg-<?= $u['role'] === 'admin' ? 'danger' : ($u['role'] === 'hr' ? 'info text-dark' : ($u['role'] === 'teacher' ? 'warning text-dark' : 'light text-dark border')) ?>"><?= role_label($u['role']) ?></span></td>
            <td><span class="badge bg-<?= $sc ?>"><?= $sl ?></span></td>
            <td class="text-end text-nowrap">
                <?php
                // HR không thao tác trên tài khoản admin/hr; admin luôn được
                $canTouch = is_admin() || !in_array($u['role'], ['admin', 'hr'], true);
                ?>
                <?php if ($canEdit && $canTouch): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= url('employees/form.php?id=' . $u['id']) ?>" title="Sửa"><i class="bi bi-pencil"></i></a>
                <?php if ($u['id'] != current_user_id()): ?>
                    <form method="post" class="d-inline" onsubmit="return confirm('Đặt lại mật khẩu về mặc định?')"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Reset mật khẩu"><i class="bi bi-key"></i></button></form>
                    <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="q" value="<?= e($kw) ?>"><input type="hidden" name="filter_status" value="<?= e($st) ?>"><input type="hidden" name="filter_role" value="<?= e($roleF) ?>"><input type="hidden" name="dep" value="<?= $dep ?>"><input type="hidden" name="pos" value="<?= $pos ?>"><input type="hidden" name="page" value="<?= $page ?>">
                        <select name="status" class="form-select form-select-sm d-inline-block w-auto" onchange="if(confirm('Đổi trạng thái?')) this.form.submit(); else this.value='<?= $u['status'] ?>'">
                            <?php foreach (['active', 'blocked', 'resigned'] as $s): ?><option value="<?= $s ?>" <?= $u['status'] === $s ? 'selected' : '' ?>><?= user_status_label($s)[0] ?></option><?php endforeach; ?>
                        </select></form>
                <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Không có nhân viên nào.</td></tr><?php endif; ?>
    </tbody></table></div></div>
<?php if ($pages > 1): ?><nav class="mt-3"><ul class="pagination pagination-sm flex-wrap">
    <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a></li><?php endfor; ?>
</ul></nav><?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
