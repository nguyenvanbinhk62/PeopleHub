<?php
/**
 * CÀI ĐẶT HỆ THỐNG (do quản trị viên bật/tắt tại admin/settings.php), lưu trong bảng `settings`.
 *   setting_on('allow_register')     -> bool
 * Thêm cài đặt mới: khai báo trong SETTINGS_DEF (nhãn, mô tả, mặc định) — trang cài đặt tự hiện thêm.
 */
const SETTINGS_DEF = [
    'allow_register'    => ['Cho phép tự đăng ký tài khoản', 'Bật: khách thấy nút "Đăng ký" và tự tạo tài khoản học viên. Tắt: chỉ quản trị viên / giảng viên tạo tài khoản (thêm tay hoặc import).', 0],
    'allow_self_enroll' => ['Cho phép học viên tự ghi danh khóa học', 'Bật: học viên thấy toàn bộ khóa học đã xuất bản và tự bấm "Ghi danh". Tắt: học viên chỉ thấy các khóa mình được thêm vào.', 0],
];

function settings_all(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach (q_all('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v']; } catch (Throwable $e) { /* bảng chưa có -> dùng mặc định */ }
    }
    return $cache;
}

function setting(string $key, ?string $default = null): ?string
{
    $all = settings_all();
    if (!array_key_exists($key, $all) && array_key_exists('el_' . $key, $all)) $key = 'el_' . $key;   // trang Cài đặt hệ thống lưu khóa có tiền tố el_
    return array_key_exists($key, $all) ? $all[$key] : ($default ?? (isset(SETTINGS_DEF[$key]) ? (string) SETTINGS_DEF[$key][2] : null));
}

function setting_on(string $key): bool
{
    return setting($key) === '1';
}

function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
}

/**
 * Người học (nhân viên / học viên) bị giới hạn: chỉ thấy khóa học mình có trong danh sách được thêm vào
 * (khi quản trị chưa bật "cho phép tự ghi danh"). Admin / nhân sự / giảng viên không bị giới hạn ở khâu xem danh sách.
 */
function student_restricted(): bool
{
    return has_role('student', 'employee') && !setting_on('allow_self_enroll');
}
