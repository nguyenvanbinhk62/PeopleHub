<?php
/**
 * NHẬP / XUẤT DANH SÁCH NHÂN VIÊN (Excel) — CHỈ Nhân sự & Quản trị.
 * Nhân viên mới => quyền Học viên (student), tự đồng bộ vào Quản trị > Quản lý tài khoản (cùng bảng users).
 */
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once BASE_PATH . '/includes/employee_io.php';
if (!can_import_employees()) deny('Chỉ Nhân sự hoặc Quản trị viên mới được nhập/xuất danh sách nhân viên.');

/* ---------- Tải file mẫu / xuất danh sách ---------- */
$action = input('action');
if ($action === 'template' || $action === 'export') {
    if ($action === 'template') {
        $x = employee_template_xlsx(); $name = 'mau-nhap-nhan-vien.xlsx';
    } else {
        [$x, $n] = employee_export_xlsx(['q' => input('q'), 'dep' => input_int('dep'), 'pos' => input_int('pos'), 'status' => input('status'), 'role' => input('role')]);
        $name = 'danh-sach-nhan-vien-' . date('Ymd') . '.xlsx';
        log_activity('export', "Xuất danh sách nhân viên ($n người)");
    }
    $x->output($name);
    exit;
}

/* ---------- Nhập: xem trước -> xác nhận ---------- */
$plan = null; $result = null;
if (is_post()) {
    if ($action === 'preview') {
        $f = $_FILES['file'] ?? null;
        unset($_SESSION['emp_import']);
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) flash('danger', 'Chọn file Excel (.xlsx) để nhập (lỗi upload mã ' . ($f['error'] ?? '?') . ').');
        elseif ($f['size'] > EMPLOYEE_IMPORT_MAX_BYTES) flash('danger', 'File tối đa 5MB.');
        elseif (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) flash('danger', 'Chỉ nhận file .xlsx hoặc .csv.');
        else {
            try {
                [$records, $perr] = employee_parse_rows(read_spreadsheet($f['tmp_name'], pathinfo($f['name'], PATHINFO_EXTENSION)));
                $plan = $perr ? ['items' => [], 'errors' => [$perr], 'stats' => ['create' => 0, 'update' => 0, 'unchanged' => 0, 'errors' => 1, 'rows' => 0]] : employee_build_plan($records);
            } catch (RuntimeException $ex) {
                $plan = ['items' => [], 'errors' => [$ex->getMessage()], 'stats' => ['create' => 0, 'update' => 0, 'unchanged' => 0, 'errors' => 1, 'rows' => 0]];
            }
            $token = bin2hex(random_bytes(16));
            $_SESSION['emp_import'] = ['token' => $token, 'items' => $plan['items'], 'user' => current_user_id(), 'at' => time(), 'file' => mb_substr($f['name'], 0, 80)];
        }
    } elseif ($action === 'apply') {
        $s = $_SESSION['emp_import'] ?? null;
        unset($_SESSION['emp_import']);
        if (!$s || !hash_equals($s['token'], input('token')) || $s['user'] !== current_user_id() || time() - $s['at'] > 1800) {
            flash('danger', 'Dữ liệu xem trước đã hết hạn. Hãy tải file lên lại.');
            redirect('employees/import.php');
        }
        $res = with_tx(fn() => employee_apply_plan($s['items']));
        log_activity('employee_import', "Nhập danh sách nhân viên từ {$s['file']}: +{$res['created']} mới, {$res['updated']} cập nhật");
        $result = $res;
    }
}

$deps = q_all('SELECT id, name FROM departments ORDER BY name'); $poss = q_all('SELECT id, name FROM positions ORDER BY level DESC');
$sess = $_SESSION['emp_import'] ?? null;

$pageTitle = 'Nhập / xuất danh sách nhân viên';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-file-earmark-spreadsheet text-primary"></i> Nhập / xuất danh sách nhân viên</h3>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?= url('employees/index.php') ?>"><i class="bi bi-people"></i> Hồ sơ nhân viên</a>
        <?php if (is_admin()): ?><a class="btn btn-outline-secondary btn-sm" href="<?= url('admin/users.php') ?>"><i class="bi bi-person-gear"></i> Quản lý tài khoản</a><?php endif; ?>
    </div>
</div>

<?php if ($result): ?>
<div class="alert alert-success">
    <strong><i class="bi bi-check-circle"></i> Đã nhập xong:</strong>
    <?= $result['created'] ?> nhân viên mới (quyền <strong>Học viên</strong>, mật khẩu tạm <code><?= e($result['temp_password'] ?? '') ?></code> — hãy chuyển riêng cho từng người, chỉ hiện 1 lần), <?= $result['updated'] ?> được cập nhật, <?= $result['unchanged'] ?> không đổi.
    <?php if ($result['errors']): ?><ul class="mb-0 mt-2"><?php foreach ($result['errors'] as $er): ?><li class="text-danger"><?= e($er) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <div class="mt-2"><a class="btn btn-sm btn-success" href="<?= url('employees/index.php') ?>">Xem danh sách nhân viên</a>
        <?php if (is_admin()): ?> <a class="btn btn-sm btn-outline-success" href="<?= url('admin/users.php?role=student') ?>">Xem trong Quản lý tài khoản</a><?php endif; ?></div>
</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card card-body shadow-sm mb-3">
            <h5><i class="bi bi-download"></i> Tải file mẫu</h5>
            <p class="small text-muted mb-2">File mẫu gồm sheet <strong>Nhân viên</strong> (điền dữ liệu), <strong>Hướng dẫn</strong> và <strong>Danh mục</strong> phòng ban / chức vụ.</p>
            <a class="btn btn-outline-primary align-self-start" href="<?= url('employees/import.php?action=template') ?>"><i class="bi bi-file-earmark-arrow-down"></i> Tải file mẫu nhập nhân viên</a>
        </div>
        <form method="get" class="card card-body shadow-sm mb-3"><input type="hidden" name="action" value="export">
            <h5><i class="bi bi-file-earmark-excel"></i> Xuất danh sách (Excel)</h5>
            <div class="row g-2 mb-2">
                <div class="col-6"><select name="dep" class="form-select form-select-sm"><option value="">Mọi phòng ban</option><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><select name="pos" class="form-select form-select-sm"><option value="">Mọi chức vụ</option><?php foreach ($poss as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><select name="status" class="form-select form-select-sm"><option value="">Mọi trạng thái</option><?php foreach (['active', 'blocked', 'resigned'] as $s): ?><option value="<?= $s ?>" <?= $s === 'active' ? 'selected' : '' ?>><?= user_status_label($s)[0] ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><select name="role" class="form-select form-select-sm"><option value="">Mọi quyền</option><?php foreach (['admin', 'hr', 'teacher', 'employee', 'student'] as $r): ?><option value="<?= $r ?>"><?= role_label($r) ?></option><?php endforeach; ?></select></div>
            </div>
            <button class="btn btn-success align-self-start"><i class="bi bi-file-earmark-excel"></i> Tải danh sách nhân viên</button>
            <div class="form-text">File xuất có cùng cột với file nhập: sửa trực tiếp rồi nhập lại để <strong>cập nhật hàng loạt</strong>.</div>
        </form>
        <div class="card card-body shadow-sm small">
            <h6>Quy tắc nhập</h6>
            <ul class="mb-0 ps-3">
                <li>Đối chiếu theo <strong>Mã nhân viên</strong>: mã mới → <strong>tạo mới</strong>; mã đã có → <strong>cập nhật</strong> (ô trống = giữ nguyên).</li>
                <li>Nhân viên mới mặc định chỉ có quyền <span class="badge bg-light text-dark border">Học viên</span>, mật khẩu tạm ngẫu nhiên (hiện sau khi nhập), phải đổi mật khẩu khi đăng nhập lần đầu.</li>
                <li>Tài khoản tự đồng bộ vào <strong>Quản trị &gt; Quản lý tài khoản</strong>. Nâng quyền (giảng viên, nhân sự...) làm tại đó — import không đổi quyền ai.</li>
                <li>Phòng ban / chức vụ ghi đúng tên trong sheet "Danh mục". Tối đa <?= EMPLOYEE_IMPORT_MAX_ROWS ?> dòng / lần.</li>
                <li>Có bước <strong>xem trước</strong>; dòng lỗi bị bỏ qua, dòng hợp lệ vẫn nhập.</li>
            </ul>
        </div>
    </div>

    <div class="col-lg-7">
        <form method="post" enctype="multipart/form-data" class="card card-body shadow-sm mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="preview">
            <h5><i class="bi bi-upload"></i> Nhập danh sách (Excel)</h5>
            <input type="file" name="file" accept=".xlsx,.csv" class="form-control mb-2" required>
            <button class="btn btn-primary align-self-start"><i class="bi bi-eye"></i> Kiểm tra &amp; xem trước</button>
            <div class="form-text">Chưa ghi gì vào hệ thống cho đến khi bạn bấm xác nhận ở bước sau.</div>
        </form>

        <?php if ($plan): $st = $plan['stats']; ?>
        <div class="card shadow-sm"><div class="card-body">
            <h5>Kết quả kiểm tra <small class="text-muted fs-6"><?= (int) $st['rows'] ?> dòng</small></h5>
            <p class="mb-2">
                <span class="badge bg-success">Thêm mới (Học viên): <?= $st['create'] ?></span>
                <span class="badge bg-primary">Cập nhật: <?= $st['update'] ?></span>
                <span class="badge bg-secondary">Không đổi: <?= $st['unchanged'] ?></span>
                <span class="badge bg-<?= $plan['errors'] ? 'danger' : 'light text-dark border' ?>">Lỗi/bỏ qua: <?= count($plan['errors']) ?></span>
            </p>
            <?php if ($plan['errors']): ?><div class="alert alert-danger small" style="max-height:220px;overflow:auto"><strong>Các dòng lỗi (sẽ KHÔNG được nhập):</strong><ul class="mb-0"><?php foreach (array_slice($plan['errors'], 0, 100) as $er): ?><li><?= e($er) ?></li><?php endforeach; ?><?php if (count($plan['errors']) > 100): ?><li>… và <?= count($plan['errors']) - 100 ?> lỗi khác.</li><?php endif; ?></ul></div><?php endif; ?>
            <?php $todo = $st['create'] + $st['update']; if ($todo): ?>
            <div class="table-responsive" style="max-height:340px;overflow:auto"><table class="table table-sm align-middle mb-2">
                <thead><tr><th>Dòng</th><th>Mã NV</th><th>Họ tên</th><th>Thao tác</th></tr></thead><tbody>
                <?php $shown = 0; foreach ($plan['items'] as $it): if ($it['action'] === 'unchanged') continue; if (++$shown > 200) break; ?>
                    <tr><td><?= $it['line'] ?></td><td><code><?= e($it['code']) ?></code></td><td><?= e($it['name']) ?></td>
                        <td class="small"><?php if ($it['action'] === 'create'): ?><span class="badge bg-success">Mới · Học viên</span>
                            <?php foreach ($it['notes'] as $n): ?><span class="text-muted">(<?= e($n) ?>)</span> <?php endforeach; ?>
                        <?php else: ?><span class="badge bg-primary">Cập nhật</span> <?php foreach ($it['diff'] as $lb => [$o, $n]): ?><span class="me-2"><?= e($lb) ?>: <s class="text-muted"><?= e($o) ?></s> → <strong><?= e($n) ?></strong></span><?php endforeach; ?><?php endif; ?></td></tr>
                <?php endforeach; ?>
                <?php if ($todo > 200): ?><tr><td colspan="4" class="text-muted">… và <?= $todo - 200 ?> dòng khác.</td></tr><?php endif; ?></tbody></table></div>
            <form method="post" onsubmit="return confirm('Nhập <?= $st['create'] ?> nhân viên mới và cập nhật <?= $st['update'] ?> nhân viên?')"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($sess['token'] ?? '') ?>">
                <button class="btn btn-success"><i class="bi bi-check2-circle"></i> Xác nhận nhập (<?= $st['create'] ?> mới, <?= $st['update'] ?> cập nhật)</button></form>
            <?php else: ?><div class="text-muted">Không có thay đổi hợp lệ nào để nhập.</div><?php endif; ?>
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
