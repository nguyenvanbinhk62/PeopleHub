<?php
/** THÊM / SỬA HỒ SƠ NHÂN VIÊN */
require_once __DIR__ . '/../includes/init.php';
require_permission('employee.manage');
require_once BASE_PATH . '/includes/employee_io.php';

// HR chỉ được thêm/sửa khi công tắc hệ thống cho phép (admin luôn được)
if (!can_edit_employee_info()) {
    deny('Tài khoản Nhân sự hiện không được phép thêm/sửa thông tin nhân viên. Liên hệ Quản trị viên để bật quyền trong Cài đặt hệ thống.');
}

ensure_employee_extra_columns();

$id = input_int('id');
$emp = $id ? q_one('SELECT * FROM users WHERE id = ?', [$id]) : null;
if ($id && !$emp) deny('Không tìm thấy nhân viên.');
// Nhân sự không được sửa tài khoản Quản trị hoặc Nhân sự
if ($emp && in_array($emp['role'], ['admin', 'hr'], true) && !is_admin()) {
    deny('Chỉ Quản trị viên được sửa tài khoản có quyền Quản trị / Nhân sự.');
}

if (is_post()) {
    $code = mb_substr(input('employee_code'), 0, 20);
    $username = mb_substr(input('username'), 0, 50);
    $email = mb_substr(input('email'), 0, 120);
    $name = mb_substr(input('full_name'), 0, 120);
    $dep = input_int('department_id') ?: null;
    $pos = input_int('position_id') ?: null;
    $mgr = input_int('manager_id') ?: null;
    $birth = valid_date(input('birth_date'));
    $hire = valid_date(input('hire_date'));
    $phone = mb_substr(input('phone'), 0, 30) ?: null;

    // Admin: mọi role. HR: chỉ student / employee / teacher — KHÔNG gán hr, admin
    $allowedRoles = is_admin()
        ? ['admin', 'hr', 'teacher', 'employee', 'student']
        : ['teacher', 'employee', 'student'];
    $roleIn = input('role');
    $err = null;
    if (in_array($roleIn, $allowedRoles, true)) {
        $role = $roleIn;
    } else {
        $role = $emp['role'] ?? EMPLOYEE_IMPORT_DEFAULT_ROLE;
        if (!is_admin() && in_array($roleIn, ['admin', 'hr'], true)) {
            $err = 'Nhân sự không được gán quyền Quản trị hoặc Nhân sự.';
        }
    }

    $gender = employee_parse_gender(input('gender')) ?: null;
    $marital = employee_parse_marital(input('marital_status')) ?: null;
    $idNumber = mb_substr(input('id_number'), 0, 20) ?: null;
    $idIssueDate = valid_date(input('id_issue_date'));
    $idIssuePlace = mb_substr(input('id_issue_place'), 0, 150) ?: null;
    $addrCur = mb_substr(input('address_current'), 0, 255) ?: null;
    $addrPer = mb_substr(input('address_permanent'), 0, 255) ?: null;
    $nationality = mb_substr(input('nationality'), 0, 60) ?: null;
    $ethnicity = mb_substr(input('ethnicity'), 0, 60) ?: null;
    $tax = mb_substr(input('tax_code'), 0, 20) ?: null;
    $bhxh = mb_substr(input('social_insurance_no'), 0, 30) ?: null;
    $bankAcc = mb_substr(input('bank_account'), 0, 40) ?: null;
    $bankName = mb_substr(input('bank_name'), 0, 120) ?: null;
    $emName = mb_substr(input('emergency_name'), 0, 120) ?: null;
    $emPhone = mb_substr(input('emergency_phone'), 0, 30) ?: null;
    $edu = mb_substr(input('education_level'), 0, 80) ?: null;
    $contractType = mb_substr(input('contract_type'), 0, 60) ?: null;
    $contractStart = valid_date(input('contract_start'));
    $contractEnd = valid_date(input('contract_end'));
    $resignDate = valid_date(input('resign_date'));
    $note = mb_substr(input('note'), 0, 2000) ?: null;

    if (!$err && ($code === '' || $username === '' || $name === '')) $err = 'Nhập đủ Mã NV, Tên đăng nhập và Họ tên.';
    elseif (!$err && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Email không hợp lệ.';
    elseif (!$err && q_val('SELECT 1 FROM users WHERE (employee_code = ? OR username = ? OR email = ?) AND id <> ?', [$code, $username, $email, $id])) $err = 'Mã NV, tên đăng nhập hoặc email đã tồn tại.';
    elseif (!$err && $id && $mgr === $id) $err = 'Nhân viên không thể là quản lý của chính mình.';
    if (!$err && $id && $mgr) {
        $p = $mgr;
        for ($i = 0; $p && $i < 20; $i++) {
            if ($p === $id) { $err = 'Quản lý đã chọn đang là cấp dưới của nhân viên này (vòng lặp).'; break; }
            $p = (int) q_val('SELECT manager_id FROM users WHERE id = ?', [$p]) ?: null;
        }
    }

    // Tạo mới: mật khẩu nhập tay phải đạt chính sách; để trống = hệ thống tự tạo mật khẩu tạm ngẫu nhiên
    $pwIn = $id ? '' : (string) ($_POST['password'] ?? '');
    if (!$err && $pwIn !== '') $err = password_policy_error($pwIn, $username);

    $fields = [
        'employee_code' => $code, 'username' => $username, 'email' => $email, 'full_name' => $name, 'role' => $role,
        'department_id' => $dep, 'position_id' => $pos, 'manager_id' => $mgr, 'phone' => $phone,
        'birth_date' => $birth, 'hire_date' => $hire,
        'gender' => $gender, 'id_number' => $idNumber, 'id_issue_date' => $idIssueDate, 'id_issue_place' => $idIssuePlace,
        'address_current' => $addrCur, 'address_permanent' => $addrPer,
        'nationality' => $nationality, 'ethnicity' => $ethnicity, 'marital_status' => $marital,
        'tax_code' => $tax, 'social_insurance_no' => $bhxh, 'bank_account' => $bankAcc, 'bank_name' => $bankName,
        'emergency_name' => $emName, 'emergency_phone' => $emPhone, 'education_level' => $edu,
        'contract_type' => $contractType, 'contract_start' => $contractStart, 'contract_end' => $contractEnd,
        'resign_date' => $resignDate, 'note' => $note,
    ];

    if ($err) {
        flash('danger', $err);
        $emp = array_merge($emp ?? [], $fields);
    } elseif ($id) {
        $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($fields)));
        q("UPDATE users SET $sets WHERE id = ?", array_merge(array_values($fields), [$id]));
        log_activity('employee_update', "Sửa hồ sơ $username (#$id)");
        flash('success', 'Đã lưu hồ sơ.');
        redirect('employees/index.php');
    } else {
        $pw = $pwIn !== '' ? $pwIn : generate_temp_password();
        $fields['password'] = password_hash($pw, PASSWORD_DEFAULT);
        $fields['must_change_pw'] = 1;
        $cols = array_keys($fields);
        q('INSERT INTO users (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($fields));
        log_activity('employee_create', "Tạo nhân viên $username ($code)");
        flash('success', "Đã tạo nhân viên." . ($pwIn === '' ? " Mật khẩu tạm (chỉ hiện 1 lần): $pw" : ' Mật khẩu ban đầu: (như bạn nhập)') . ' — nhân viên bắt buộc đổi mật khẩu khi đăng nhập lần đầu.');
        redirect('employees/index.php');
    }
}

$nextCode = next_employee_code();
$deps = q_all('SELECT id, name FROM departments ORDER BY name');
$poss = q_all('SELECT id, name FROM positions ORDER BY level DESC');
$mgrs = q_all("SELECT u.id, u.full_name, u.employee_code, p.name AS pn FROM users u LEFT JOIN positions p ON p.id = u.position_id WHERE u.status = 'active' AND u.id <> ? ORDER BY u.full_name", [$id]);
$v = fn($k, $d = '') => e($emp[$k] ?? $d);

$pageTitle = $id ? 'Sửa nhân viên' : 'Thêm nhân viên';
require BASE_PATH . '/includes/header.php';
?>
<h3><?= $id ? 'Sửa hồ sơ nhân viên' : 'Thêm nhân viên' ?></h3>
<form method="post" class="card card-body shadow-sm"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">

    <h6 class="text-primary border-bottom pb-2 mb-3"><i class="bi bi-person-badge"></i> Thông tin tài khoản & công việc</h6>
    <div class="row g-3">
        <div class="col-md-3"><label class="form-label">Mã nhân viên *</label><input name="employee_code" class="form-control" required maxlength="20" value="<?= $v('employee_code', $nextCode) ?>"></div>
        <div class="col-md-5"><label class="form-label">Họ tên *</label><input name="full_name" class="form-control" required maxlength="120" value="<?= $v('full_name') ?>"></div>
        <div class="col-md-4"><label class="form-label">Điện thoại</label><input name="phone" class="form-control" maxlength="30" value="<?= $v('phone') ?>"></div>
        <div class="col-md-4"><label class="form-label">Tên đăng nhập *</label><input name="username" class="form-control" required maxlength="50" value="<?= $v('username') ?>"></div>
        <div class="col-md-4"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" required maxlength="120" value="<?= $v('email') ?>"></div>
        <?php if (!$id): ?><div class="col-md-4"><label class="form-label">Mật khẩu ban đầu</label><input type="password" name="password" class="form-control" minlength="8" placeholder="Để trống = hệ thống tạo mật khẩu tạm ngẫu nhiên"></div><?php endif; ?>
        <div class="col-md-4"><label class="form-label">Phòng ban</label><select name="department_id" class="form-select"><option value="">—</option><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>" <?= ($emp['department_id'] ?? 0) == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Chức vụ <small class="text-muted">(quyết định luồng duyệt)</small></label><select name="position_id" class="form-select"><option value="">—</option><?php foreach ($poss as $d): ?><option value="<?= $d['id'] ?>" <?= ($emp['position_id'] ?? 0) == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Quản lý trực tiếp</label>
            <select name="manager_id" class="form-select"><option value="">—</option><?php foreach ($mgrs as $m): ?><option value="<?= $m['id'] ?>" <?= ($emp['manager_id'] ?? 0) == $m['id'] ? 'selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['employee_code'] . ($m['pn'] ? ' · ' . $m['pn'] : '') . ')') ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Ngày vào làm</label><input type="date" name="hire_date" class="form-control" value="<?= $v('hire_date') ?>"></div>
        <div class="col-md-4"><label class="form-label">Ngày nghỉ việc</label><input type="date" name="resign_date" class="form-control" value="<?= $v('resign_date') ?>"></div>
        <?php
        // HR không được chọn Quản trị / Nhân sự
        $roleChoices = is_admin()
            ? ['student', 'employee', 'teacher', 'hr', 'admin']
            : ['student', 'employee', 'teacher'];
        ?>
        <div class="col-md-4"><label class="form-label">Quyền hệ thống</label>
            <select name="role" class="form-select">
                <?php foreach ($roleChoices as $r): ?>
                    <option value="<?= $r ?>" <?= ($emp['role'] ?? EMPLOYEE_IMPORT_DEFAULT_ROLE) === $r ? 'selected' : '' ?>><?= role_label($r) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!is_admin()): ?>
                <div class="form-text">Nhân sự chỉ được gán: Học viên / Nhân viên / Giảng viên. Import Excel luôn tạo quyền Học viên. Không gán được Quản trị hay Nhân sự.</div>
            <?php endif; ?>
        </div>
    </div>

    <h6 class="text-primary border-bottom pb-2 mb-3 mt-4"><i class="bi bi-card-heading"></i> Nhân thân & giấy tờ</h6>
    <div class="row g-3">
        <div class="col-md-3"><label class="form-label">Giới tính</label>
            <select name="gender" class="form-select">
                <option value="">—</option>
                <?php foreach (['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $gk => $gl): ?>
                    <option value="<?= $gk ?>" <?= ($emp['gender'] ?? '') === $gk ? 'selected' : '' ?>><?= $gl ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label">Ngày sinh</label><input type="date" name="birth_date" class="form-control" value="<?= $v('birth_date') ?>"></div>
        <div class="col-md-3"><label class="form-label">Tình trạng hôn nhân</label>
            <select name="marital_status" class="form-select">
                <option value="">—</option>
                <?php foreach (['single' => 'Độc thân', 'married' => 'Đã kết hôn', 'divorced' => 'Ly hôn', 'widowed' => 'Góa'] as $mk => $ml): ?>
                    <option value="<?= $mk ?>" <?= ($emp['marital_status'] ?? '') === $mk ? 'selected' : '' ?>><?= $ml ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label">Quốc tịch</label><input name="nationality" class="form-control" maxlength="60" value="<?= $v('nationality', 'Việt Nam') ?>"></div>
        <div class="col-md-3"><label class="form-label">Dân tộc</label><input name="ethnicity" class="form-control" maxlength="60" value="<?= $v('ethnicity') ?>"></div>
        <div class="col-md-3"><label class="form-label">CCCD / CMND</label><input name="id_number" class="form-control" maxlength="20" value="<?= $v('id_number') ?>"></div>
        <div class="col-md-3"><label class="form-label">Ngày cấp</label><input type="date" name="id_issue_date" class="form-control" value="<?= $v('id_issue_date') ?>"></div>
        <div class="col-md-3"><label class="form-label">Nơi cấp</label><input name="id_issue_place" class="form-control" maxlength="150" value="<?= $v('id_issue_place') ?>"></div>
        <div class="col-md-6"><label class="form-label">Địa chỉ cư trú</label><input name="address_current" class="form-control" maxlength="255" value="<?= $v('address_current') ?>"></div>
        <div class="col-md-6"><label class="form-label">Địa chỉ thường trú</label><input name="address_permanent" class="form-control" maxlength="255" value="<?= $v('address_permanent') ?>"></div>
        <div class="col-md-4"><label class="form-label">Trình độ học vấn</label><input name="education_level" class="form-control" maxlength="80" value="<?= $v('education_level') ?>" placeholder="VD: Đại học, Cao đẳng..."></div>
    </div>

    <h6 class="text-primary border-bottom pb-2 mb-3 mt-4"><i class="bi bi-bank"></i> Thuế · BHXH · Ngân hàng · Liên hệ khẩn</h6>
    <div class="row g-3">
        <div class="col-md-3"><label class="form-label">Mã số thuế</label><input name="tax_code" class="form-control" maxlength="20" value="<?= $v('tax_code') ?>"></div>
        <div class="col-md-3"><label class="form-label">Số sổ BHXH</label><input name="social_insurance_no" class="form-control" maxlength="30" value="<?= $v('social_insurance_no') ?>"></div>
        <div class="col-md-3"><label class="form-label">Số tài khoản NH</label><input name="bank_account" class="form-control" maxlength="40" value="<?= $v('bank_account') ?>"></div>
        <div class="col-md-3"><label class="form-label">Ngân hàng</label><input name="bank_name" class="form-control" maxlength="120" value="<?= $v('bank_name') ?>"></div>
        <div class="col-md-4"><label class="form-label">Người liên hệ khẩn</label><input name="emergency_name" class="form-control" maxlength="120" value="<?= $v('emergency_name') ?>"></div>
        <div class="col-md-4"><label class="form-label">SĐT liên hệ khẩn</label><input name="emergency_phone" class="form-control" maxlength="30" value="<?= $v('emergency_phone') ?>"></div>
        <div class="col-md-4"><label class="form-label">Loại hợp đồng</label><input name="contract_type" class="form-control" maxlength="60" value="<?= $v('contract_type') ?>" placeholder="VD: Không xác định thời hạn"></div>
        <div class="col-md-4"><label class="form-label">Ngày bắt đầu HĐ</label><input type="date" name="contract_start" class="form-control" value="<?= $v('contract_start') ?>"></div>
        <div class="col-md-4"><label class="form-label">Ngày kết thúc HĐ</label><input type="date" name="contract_end" class="form-control" value="<?= $v('contract_end') ?>"></div>
        <div class="col-12"><label class="form-label">Ghi chú HR</label><textarea name="note" class="form-control" rows="2" maxlength="2000"><?= $v('note') ?></textarea></div>
    </div>

    <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Lưu</button>
        <a class="btn btn-outline-secondary" href="<?= url('employees/index.php') ?>">Quay lại</a>
    </div>
</form>
<?php require BASE_PATH . '/includes/footer.php'; ?>
