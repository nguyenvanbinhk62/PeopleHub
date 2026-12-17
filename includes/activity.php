<?php
/**
 * NHẬT KÝ HOẠT ĐỘNG (activity log)
 *   log_activity('employee_create', 'Tạo nhân viên NV011');
 * Thêm loại hành động mới: chỉ cần thêm vào LOG_ACTIONS (nhãn, màu badge).
 */

const LOG_ACTIONS = [
    'login'            => ['Đăng nhập', 'success'],
    'login_fail'       => ['Đăng nhập sai', 'danger'],
    'login_blocked'    => ['Đăng nhập bị chặn', 'danger'],
    'logout'           => ['Đăng xuất', 'secondary'],
    'password_change'  => ['Đổi mật khẩu', 'warning'],
    'password_reset'   => ['Reset mật khẩu', 'warning'],
    'profile_update'   => ['Cập nhật hồ sơ', 'primary'],
    'employee_create'  => ['Tạo nhân viên', 'info'],
    'employee_update'  => ['Sửa nhân viên', 'primary'],
    'employee_status'  => ['Đổi trạng thái NV', 'warning'],
    'org_change'       => ['Đổi cơ cấu tổ chức', 'primary'],
    'shift_change'     => ['Đổi danh mục ca', 'primary'],
    'schedule_change'  => ['Phân ca / lịch làm', 'primary'],
    'schedule_import'  => ['Nhập lịch làm việc', 'info'],
    'schedule_perm'    => ['Phân quyền lịch làm việc', 'warning'],
    'workflow_create'  => ['Tạo quy trình duyệt', 'info'],
    'workflow_update'  => ['Sửa quy trình duyệt', 'primary'],
    'workflow_delete'  => ['Xóa quy trình duyệt', 'danger'],
    'request_create'   => ['Tạo đơn', 'info'],
    'request_cancel'   => ['Hủy đơn', 'secondary'],
    'request_approve'  => ['Duyệt đơn', 'success'],
    'request_reject'   => ['Từ chối đơn', 'danger'],
    'attendance'       => ['Chấm công', 'success'],
    'export'           => ['Xuất dữ liệu', 'success'],
];

function log_action_label(string $action): array
{
    return LOG_ACTIONS[$action] ?? [$action, 'secondary'];
}

/**
 * Ghi 1 dòng nhật ký. Không bao giờ làm hỏng trang nếu ghi lỗi.
 * $userId = null -> lấy user đang đăng nhập.
 */
function log_activity(string $action, string $description = '', ?int $userId = null, ?string $username = null): void
{
    try {
        $userId = $userId ?? (current_user_id() ?: null);
        if ($username === null && $userId) {
            $username = $_SESSION['username'] ?? null;
        }
        q('INSERT INTO activity_logs (user_id, username, action, description, ip, user_agent) VALUES (?,?,?,?,?,?)', [
            $userId,
            $username !== null ? mb_substr($username, 0, 60) : null,
            mb_substr($action, 0, 30),
            mb_substr($description, 0, 500),
            substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45),     // chỉ tin REMOTE_ADDR, không tin X-Forwarded-For
            mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        ]);
    } catch (Throwable $e) { /* bảng chưa tồn tại / lỗi DB -> bỏ qua */ }
}

/** Rút gọn User-Agent thành "Chrome · Windows" cho dễ đọc */
function ua_short(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') return '—';
    $browser = 'Khác';
    foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $k => $v) {
        if (stripos($ua, $k) !== false) { $browser = $v; break; }
    }
    $os = 'Khác';
    foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $k => $v) {
        if (stripos($ua, $k) !== false) { $os = $v; break; }
    }
    return "$browser · $os";
}
