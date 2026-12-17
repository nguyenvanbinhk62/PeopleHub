<?php
/**
 * QUẢN LÝ TÀI KHOẢN (Quản trị) — dùng chung bảng `users` với Hồ sơ nhân viên:
 * nhân viên import từ Excel (Nhân sự/Quản trị) xuất hiện ở đây với quyền mặc định "Học viên".
 * Tại đây Quản trị đổi quyền (từng người hoặc hàng loạt), khóa/mở khóa, reset mật khẩu.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');
require_once BASE_PATH . '/includes/employee_io.php';

const USER_ROLES = ['admin', 'hr', 'teacher', 'employee', 'student'];
const USER_PER_PAGE = 25;

/** Số quản trị viên đang hoạt động (để không cho hạ quyền/khóa người cuối cùng) */
function active_admin_count(): int { return (int) q_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'"); }

function set_user_role(array $u, string $role): bool
{
    if ($u['role'] === $role) return false;
    if ($u['role'] === 'admin' && $u['status'] === 'active' && active_admin_count() <= 1) return false;     // giữ lại ít nhất 1 admin
    q('UPDATE users SET role = ? WHERE id = ?', [$role, $u['id']]);
    log_activity('user_role', "Đổi vai trò của {$u['username']} (#{$u['id']}): {$u['role']} → $role");
    return true;
}

function set_user_status(array $u, string $status): bool
{
    if ($u['status'] === $status) return false;
    if ($u['role'] === 'admin' && $u['status'] === 'active' && $status !== 'active' && active_admin_count() <= 1) return false;
    q('UPDATE users SET status = ? WHERE id = ?', [$status, $u['id']]);
    log_activity($status === 'active' ? 'user_unlock' : 'user_lock', "Đổi trạng thái {$u['username']} (#{$u['id']}): {$u['status']} → $status");
    return true;
}

/** Đặt lại mật khẩu về MẬT KHẨU TẠM NGẪU NHIÊN (bắt buộc đổi khi đăng nhập). @return string mật khẩu tạm để quản trị chuyển cho người dùng */
function reset_user_password(array $u): string
{
    $tmp = generate_temp_password();
    q('UPDATE users SET password = ?, must_change_pw = 1, reset_token = NULL, reset_expires = NULL WHERE id = ?', [password_hash($tmp, PASSWORD_DEFAULT), $u['id']]);
    log_activity('password_reset', "Admin reset mật khẩu của {$u['username']} (#{$u['id']}) (mật khẩu tạm ngẫu nhiên)");
    log_activity('password_reset', 'Mật khẩu được quản trị viên đặt lại', (int) $u['id'], $u['username']);
    notify((int) $u['id'], 'Mật khẩu của bạn đã được đặt lại. Hãy đăng nhập bằng mật khẩu tạm do quản trị cung cấp và đổi mật khẩu mới.', 'profile.php?tab=password', 'info');
    return $tmp;
}

$back = fn() => redirect('admin/users.php?' . http_build_query(array_filter(['q' => input('q'), 'role' => input('filter_role'), 'status' => input('filter_status'), 'dep' => input('filter_dep'), 'page' => input('page')])));

if (is_post()) {
    $action = input('action');
    $me = current_user_id();

    if ($action === 'bulk') {                                   // thao tác hàng loạt trên các dòng đã tick
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), fn($i) => $i > 0 && $i !== $me)));
        $op = input('bulk_op');
        if (!$ids) { flash('danger', 'Chưa chọn tài khoản nào (không thể thao tác trên chính mình).'); $back(); }
        $users = q_all('SELECT id, username, role, status FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        $done = 0; $skipped = 0; $temps = [];
        with_tx(function () use ($users, $op, &$done, &$skipped, &$temps) {
            foreach ($users as $u) {
                $ok = false;
                if (str_starts_with($op, 'role:') && in_array(substr($op, 5), USER_ROLES, true)) $ok = set_user_role($u, substr($op, 5));
                elseif ($op === 'lock') $ok = set_user_status($u, 'blocked');
                elseif ($op === 'unlock') $ok = set_user_status($u, 'active');
                elseif ($op === 'reset') { $temps[$u['username']] = reset_user_password($u); $ok = true; }
                $ok ? $done++ : $skipped++;
            }
        });
        flash($done ? 'success' : 'warning', "Đã áp dụng cho $done tài khoản" . ($skipped ? " ($skipped bỏ qua: không thay đổi hoặc là quản trị viên cuối cùng)" : '') . '.');
        if ($temps) {      // mật khẩu tạm chỉ hiện 1 lần, ngay sau khi đặt lại
            flash('info', 'Mật khẩu tạm (chỉ hiện 1 lần): ' . implode(' · ', array_map(fn($k, $v) => "$k: $v", array_keys($temps), $temps)));
        }
        $back();
    }

    if ($action === 'create') {
        $role = in_array(input('role'), USER_ROLES, true) ? input('role') : EMPLOYEE_IMPORT_DEFAULT_ROLE;
        $username = input('username'); $email = input('email'); $code = mb_substr(input('employee_code'), 0, 20) ?: next_employee_code();
        $pwErr = password_policy_error((string) ($_POST['password'] ?? ''), $username);
        if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Tên đăng nhập hoặc email không hợp lệ.');
        } elseif ($pwErr) {
            flash('danger', $pwErr);
        } elseif (q_val('SELECT 1 FROM users WHERE username = ? OR email = ? OR employee_code = ?', [$username, $email, $code])) {
            flash('danger', 'Tên đăng nhập, email hoặc mã nhân viên đã tồn tại.');
        } else {
            q('INSERT INTO users (employee_code, username, email, password, full_name, role, must_change_pw) VALUES (?,?,?,?,?,?,1)',
              [$code, $username, $email, password_hash($_POST['password'], PASSWORD_DEFAULT), input('full_name') ?: $username, $role]);
            log_activity('user_create', "Tạo tài khoản $username ($code) — " . role_label($role));
            flash('success', "Đã tạo tài khoản $username (mã $code, " . role_label($role) . ').');
        }
        $back();
    }

    $id = input_int('user_id');
    $u = q_one('SELECT id, username, role, status FROM users WHERE id = ?', [$id]);
    if (!$u) flash('danger', 'Không tìm thấy tài khoản.');
    elseif ($id === $me) flash('danger', 'Không thể tự thay đổi vai trò/trạng thái của chính mình.');
    elseif ($action === 'role' && in_array(input('role'), USER_ROLES, true)) {
        set_user_role($u, input('role')) ? flash('success', 'Đã đổi vai trò.') : flash('warning', 'Không đổi được (không thay đổi, hoặc đây là quản trị viên cuối cùng).');
    } elseif ($action === 'status' && in_array(input('status'), ['active', 'blocked', 'resigned'], true)) {
        set_user_status($u, input('status')) ? flash('success', 'Đã cập nhật trạng thái.') : flash('warning', 'Không đổi được (không thay đổi, hoặc đây là quản trị viên cuối cùng).');
    } elseif ($action === 'reset') {
        $tmp = reset_user_password($u);
        flash('success', 'Đã đặt lại mật khẩu của ' . $u['username'] . '. Mật khẩu tạm (chỉ hiện 1 lần): ' . $tmp);
    }
    $back();
}

/* ---------- Danh sách ---------- */
$kw = input('q');
$roleF = in_array(input('role'), USER_ROLES, true) ? input('role') : '';
$stF = in_array(input('status'), ['active', 'blocked', 'resigned'], true) ? input('status') : '';
$depF = input_int('dep');
[$where, $params] = employee_filter_sql(['q' => $kw, 'role' => $roleF, 'status' => $stF, 'dep' => $depF]);
$total = (int) q_val("SELECT COUNT(*) FROM users u WHERE $where", $params);
[$off, $pages, $page] = paginate($total, USER_PER_PAGE, input_int('page', 1));
$users = q_all("SELECT u.*, d.name AS dep_name, p.name AS pos_name FROM users u
    LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id
    WHERE $where ORDER BY u.employee_code, u.id LIMIT " . USER_PER_PAGE . " OFFSET $off", $params);
$roleCounts = array_column(q_all('SELECT role, COUNT(*) AS n FROM users GROUP BY role'), 'n', 'role');
$deps = q_all('SELECT id, name FROM departments ORDER BY name');
$qs = fn($extra = []) => http_build_query(array_filter(array_merge(['q' => $kw, 'role' => $roleF, 'status' => $stF, 'dep' => $depF], $extra), fn($v) => $v !== '' && $v !== 0 && $v !== null));
$hidden = '<input type="hidden" name="q" value="' . e($kw) . '"><input type="hidden" name="filter_role" value="' . e($roleF) . '"><input type="hidden" name="filter_status" value="' . e($stF) . '"><input type="hidden" name="filter_dep" value="' . $depF . '"><input type="hidden" name="page" value="' . $page . '">';

$pageTitle = 'Quản lý tài khoản';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <h3 class="mb-0"><i class="bi bi-person-gear text-primary"></i> Quản lý tài khoản <small class="text-muted fs-6">(<?= $total ?>)</small></h3>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-success btn-sm" href="<?= url('employees/import.php') ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Nhập / xuất Excel</a>
        <a class="btn btn-outline-success btn-sm" href="<?= url('employees/import.php?action=export&' . $qs()) ?>"><i class="bi bi-download"></i> Xuất danh sách lọc</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= url('admin/logs.php') ?>"><i class="bi bi-clock-history"></i> Nhật ký hoạt động</a>
    </div>
</div>
<div class="d-flex flex-wrap gap-1 mb-2 small">
    <?php foreach (['' => 'Tất cả'] + array_combine(USER_ROLES, array_map('role_label', USER_ROLES)) as $rk => $rl): ?>
        <a class="badge rounded-pill text-decoration-none <?= $roleF === $rk ? 'bg-primary' : 'bg-light text-dark border' ?>" href="?<?= $qs(['role' => $rk, 'page' => null]) ?>"><?= $rl ?> <?= $rk === '' ? array_sum($roleCounts) : (int) ($roleCounts[$rk] ?? 0) ?></a>
    <?php endforeach; ?>
</div>
<form class="row g-2 mb-3" method="get">
    <div class="col-md-3"><input name="q" class="form-control" placeholder="Tìm tên, mã NV, username, email" value="<?= e($kw) ?>"></div>
    <div class="col-md-2"><select name="role" class="form-select"><option value="">Mọi vai trò</option><?php foreach (USER_ROLES as $r): ?><option value="<?= $r ?>" <?= $roleF === $r ? 'selected' : '' ?>><?= role_label($r) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><select name="dep" class="form-select"><option value="">Mọi phòng ban</option><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>" <?= $depF == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select name="status" class="form-select"><option value="">Mọi trạng thái</option><?php foreach (['active', 'blocked', 'resigned'] as $s): ?><option value="<?= $s ?>" <?= $stF === $s ? 'selected' : '' ?>><?= user_status_label($s)[0] ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Lọc</button></div>
    <div class="col-md-1"><a class="btn btn-outline-secondary w-100" href="<?= url('admin/users.php') ?>" title="Xóa bộ lọc">Xóa</a></div>
</form>

<form method="post" id="bulkForm"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><?= $hidden ?>
<div class="card shadow-sm mb-2"><div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
    <span class="small text-muted">Đã chọn <strong id="selCount">0</strong> tài khoản:</span>
    <select name="bulk_op" id="bulkOp" class="form-select form-select-sm w-auto">
        <option value="">— Thao tác hàng loạt —</option>
        <optgroup label="Đổi vai trò"><?php foreach (USER_ROLES as $r): ?><option value="role:<?= $r ?>">Đổi thành <?= role_label($r) ?></option><?php endforeach; ?></optgroup>
        <optgroup label="Trạng thái"><option value="lock">Khóa tài khoản</option><option value="unlock">Mở khóa</option></optgroup>
        <optgroup label="Mật khẩu"><option value="reset">Reset về mật khẩu mặc định</option></optgroup>
    </select>
    <button class="btn btn-sm btn-primary" id="bulkGo" disabled>Áp dụng</button>
    <span class="small text-muted ms-auto">Mẹo: tick ô tiêu đề để chọn cả trang.</span>
</div></div>

<div class="card shadow-sm"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
    <thead><tr><th style="width:32px"><input type="checkbox" class="form-check-input" id="chkAll"></th><th>Mã NV</th><th>Họ tên</th><th>Phòng ban / Chức vụ</th><th>Vai trò</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $self = $u['id'] == current_user_id(); [$sl, $sc] = user_status_label($u['status']); ?>
        <tr class="<?= $u['status'] !== 'active' ? 'table-secondary' : '' ?>">
            <td><?php if (!$self): ?><input type="checkbox" class="form-check-input rowchk" name="ids[]" value="<?= $u['id'] ?>"><?php endif; ?></td>
            <td><code><?= e($u['employee_code']) ?></code></td>
            <td><strong><?= e($u['full_name']) ?></strong><br><small class="text-muted"><?= e($u['username']) ?> · <?= e($u['email']) ?></small></td>
            <td><?= e($u['dep_name'] ?? '—') ?><br><small class="text-muted"><?= e($u['pos_name'] ?? '—') ?></small></td>
            <td>
                <select class="form-select form-select-sm w-auto js-row" data-user="<?= $u['id'] ?>" data-action="role" data-name="role" <?= $self ? 'disabled' : '' ?>>
                    <?php foreach (USER_ROLES as $r): ?><option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= role_label($r) ?></option><?php endforeach; ?>
                </select>
            </td>
            <td>
                <select class="form-select form-select-sm w-auto js-row" data-user="<?= $u['id'] ?>" data-action="status" data-name="status" <?= $self ? 'disabled' : '' ?>>
                    <?php foreach (['active', 'blocked', 'resigned'] as $s): ?><option value="<?= $s ?>" <?= $u['status'] === $s ? 'selected' : '' ?>><?= user_status_label($s)[0] ?></option><?php endforeach; ?>
                </select>
            </td>
            <td class="text-end text-nowrap">
                <?php if (!$self): ?><button type="button" class="btn btn-sm btn-outline-secondary js-row" data-user="<?= $u['id'] ?>" data-action="reset" data-confirm="Reset mật khẩu của <?= e($u['username']) ?> về mặc định?" title="Reset mật khẩu"><i class="bi bi-key"></i> Reset MK</button><?php endif; ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= url('employees/form.php?id=' . $u['id']) ?>" title="Sửa hồ sơ"><i class="bi bi-pencil"></i></a>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="7" class="text-center text-muted py-4">Không có tài khoản nào.</td></tr><?php endif; ?>
    </tbody>
</table>
</div></div>
</form>

<?php if ($pages > 1): ?><nav class="mt-3"><ul class="pagination pagination-sm flex-wrap">
    <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a></li><?php endfor; ?>
</ul></nav><?php endif; ?>

<!-- Form ẩn dùng cho thao tác từng dòng (không lồng form trong form) -->
<form method="post" id="rowForm" class="d-none"><?= csrf_field() ?><?= $hidden ?>
    <input type="hidden" name="action" id="rowAction"><input type="hidden" name="user_id" id="rowUser"><input type="hidden" name="role" id="rowRole"><input type="hidden" name="status" id="rowStatus"></form>

<div class="card shadow-sm mt-3"><div class="card-body">
    <h5>Tạo 1 tài khoản <small class="text-muted fs-6">— nhiều người: dùng <a href="<?= url('employees/import.php') ?>">Nhập Excel</a></small></h5>
    <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="col-md-2"><input name="employee_code" class="form-control" placeholder="Mã NV (tự sinh)" maxlength="20"></div>
        <div class="col-md-2"><input name="full_name" class="form-control" placeholder="Họ tên"></div>
        <div class="col-md-2"><input name="username" class="form-control" placeholder="Username" required></div>
        <div class="col-md-2"><input type="email" name="email" class="form-control" placeholder="Email" required></div>
        <div class="col-md-2"><input type="password" name="password" class="form-control" placeholder="Mật khẩu" required minlength="8"></div>
        <div class="col-md-1"><select name="role" class="form-select"><?php foreach (array_reverse(USER_ROLES) as $r): ?><option value="<?= $r ?>"><?= role_label($r) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-1"><button class="btn btn-primary w-100">Tạo</button></div>
    </form>
</div></div>

<script>
(function () {
    const rowForm = document.getElementById('rowForm');
    document.querySelectorAll('.js-row').forEach(el => {
        const prev = el.value;
        const fire = () => {
            if (el.dataset.action === 'reset') { if (!confirm(el.dataset.confirm)) return; }
            else if (!confirm('Đổi ' + (el.dataset.action === 'role' ? 'vai trò' : 'trạng thái') + ' tài khoản này?')) { el.value = prev; return; }
            document.getElementById('rowAction').value = el.dataset.action;
            document.getElementById('rowUser').value = el.dataset.user;
            if (el.dataset.name) document.getElementById(el.dataset.name === 'role' ? 'rowRole' : 'rowStatus').value = el.value;
            rowForm.submit();
        };
        el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'click', fire);
    });
    const chkAll = document.getElementById('chkAll'), rows = () => [...document.querySelectorAll('.rowchk')];
    const sync = () => { const n = rows().filter(c => c.checked).length; document.getElementById('selCount').textContent = n; document.getElementById('bulkGo').disabled = !n || !document.getElementById('bulkOp').value; };
    chkAll.addEventListener('change', () => { rows().forEach(c => c.checked = chkAll.checked); sync(); });
    document.addEventListener('change', e => { if (e.target.classList.contains('rowchk') || e.target.id === 'bulkOp') sync(); });
    document.getElementById('bulkForm').addEventListener('submit', e => {
        const op = document.getElementById('bulkOp'); const n = rows().filter(c => c.checked).length;
        if (!confirm('Áp dụng "' + op.options[op.selectedIndex].text + '" cho ' + n + ' tài khoản?')) e.preventDefault();
    });
})();
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
