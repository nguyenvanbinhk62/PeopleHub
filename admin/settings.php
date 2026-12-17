<?php
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pageTitle = 'Cài đặt hệ thống';

// Đảm bảo bảng settings tồn tại
try {
    q("CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(50) NOT NULL PRIMARY KEY,
        v VARCHAR(255) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

// Defaults
$defaults = [
    // HRM
    'hrm_enable_attendance'   => '1',
    'hrm_enable_leave'        => '1',
    'hrm_enable_overtime'     => '1',
    'hrm_enable_shift'        => '1',
    'hrm_enable_approval'     => '1',
    // Quyền của tài khoản Nhân sự (HR) đối với hồ sơ CNV
    'hrm_hr_can_edit_employee'=> '1',   // mặc định BẬT: HR được sửa hồ sơ + reset mật khẩu
    // eLearning
    'el_allow_register'       => '0',
    'el_allow_self_enroll'    => '0',
    'el_enable_quiz'          => '1',
    'el_enable_survey'        => '1',
    'el_enable_forum'         => '1',
    'el_enable_chat'          => '1',
    'el_enable_certificate'   => '1',
    'el_enable_live'          => '1',
    'el_enable_gamify'        => '1',
];

// Load current
$current = [];
$rows = q_all('SELECT k, v FROM settings');
foreach ($rows as $r) $current[$r['k']] = $r['v'];
foreach ($defaults as $k => $v) {
    if (!isset($current[$k])) {
        q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
        $current[$k] = $v;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($defaults as $k => $_) {
        $val = isset($_POST[$k]) ? '1' : '0';
        q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $val]);
        $current[$k] = $val;
    }
    flash('success', 'Đã lưu cài đặt hệ thống.');
    redirect(url('admin/settings.php'));
}

function setting_checked(string $k, array $cur): string {
    return (!empty($cur[$k]) && $cur[$k] !== '0') ? 'checked' : '';
}

require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-sliders"></i> Cài đặt hệ thống</h1>
</div>

<form method="post">
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- ===== HRM ===== -->
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-primary text-white">
                    <i class="bi bi-people-fill"></i> Module Nhân sự (HRM)
                </div>
                <div class="card-body">
                    <p class="text-muted small">Bật / tắt các chức năng thuộc phần quản lý nhân sự.</p>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="hrm_enable_attendance" id="hrm_att" <?= setting_checked('hrm_enable_attendance', $current) ?>>
                        <label class="form-check-label" for="hrm_att">Chấm công</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="hrm_enable_leave" id="hrm_leave" <?= setting_checked('hrm_enable_leave', $current) ?>>
                        <label class="form-check-label" for="hrm_leave">Nghỉ phép</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="hrm_enable_overtime" id="hrm_ot" <?= setting_checked('hrm_enable_overtime', $current) ?>>
                        <label class="form-check-label" for="hrm_ot">Tăng ca</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="hrm_enable_shift" id="hrm_shift" <?= setting_checked('hrm_enable_shift', $current) ?>>
                        <label class="form-check-label" for="hrm_shift">Đăng ký / đổi ca & lịch làm việc</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="hrm_enable_approval" id="hrm_appr" <?= setting_checked('hrm_enable_approval', $current) ?>>
                        <label class="form-check-label" for="hrm_appr">Quy trình phê duyệt</label>
                    </div>
                    <hr class="my-3">
                    <p class="text-muted small mb-2">Quyền của tài khoản <strong>Nhân sự (HR)</strong>:</p>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="hrm_hr_can_edit_employee" id="hrm_hr_edit" <?= setting_checked('hrm_hr_can_edit_employee', $current) ?>>
                        <label class="form-check-label" for="hrm_hr_edit">Nhân sự có quyền Reset / Sửa thông tin nhân viên</label>
                    </div>
                    <p class="text-muted small mb-0">Bật (mặc định): HR được thêm/sửa hồ sơ, đổi trạng thái trên danh sách và reset mật khẩu. Tắt: HR vẫn xem danh sách + nhập/xuất Excel (cập nhật nghỉ việc…), nhưng không sửa tay / không reset mật khẩu. Quản trị viên luôn có đủ quyền.</p>
                </div>
            </div>
        </div>

        <!-- ===== eLearning ===== -->
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-success text-white">
                    <i class="bi bi-mortarboard-fill"></i> Module Học tập (E-Learning)
                </div>
                <div class="card-body">
                    <p class="text-muted small">Bật / tắt các chức năng thuộc phần đào tạo nội bộ.</p>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_allow_register" id="el_reg" <?= setting_checked('el_allow_register', $current) ?>>
                        <label class="form-check-label" for="el_reg">Cho phép đăng ký tài khoản mới</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_allow_self_enroll" id="el_enroll" <?= setting_checked('el_allow_self_enroll', $current) ?>>
                        <label class="form-check-label" for="el_enroll">Học viên tự ghi danh khóa học</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_quiz" id="el_quiz" <?= setting_checked('el_enable_quiz', $current) ?>>
                        <label class="form-check-label" for="el_quiz">Quiz / Kiểm tra</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_survey" id="el_survey" <?= setting_checked('el_enable_survey', $current) ?>>
                        <label class="form-check-label" for="el_survey">Khảo sát</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_forum" id="el_forum" <?= setting_checked('el_enable_forum', $current) ?>>
                        <label class="form-check-label" for="el_forum">Diễn đàn</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_chat" id="el_chat" <?= setting_checked('el_enable_chat', $current) ?>>
                        <label class="form-check-label" for="el_chat">Chat (1-1 / nhóm / lớp)</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_certificate" id="el_cert" <?= setting_checked('el_enable_certificate', $current) ?>>
                        <label class="form-check-label" for="el_cert">Chứng chỉ</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_live" id="el_live" <?= setting_checked('el_enable_live', $current) ?>>
                        <label class="form-check-label" for="el_live">Lịch học trực tuyến</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="el_enable_gamify" id="el_game" <?= setting_checked('el_enable_gamify', $current) ?>>
                        <label class="form-check-label" for="el_game">Điểm thưởng & huy hiệu</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-save"></i> Lưu cài đặt</button>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
