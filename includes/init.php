<?php
/**
 * File khởi động — MỌI trang đều require file này ở dòng đầu tiên:
 *     require_once __DIR__ . '/../includes/init.php';
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

/* ---------- Header bảo mật (gửi cho MỌI trang) ---------- */
// Lưu ý: giao diện hiện còn dùng script/handler inline nên CSP phải giữ 'unsafe-inline'. Muốn siết hơn: chuyển inline JS ra file .js + dùng nonce.
if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "font-src 'self' data: https://cdn.jsdelivr.net; "
        . "img-src 'self' data: blob: https:; "
        . "media-src 'self' blob: https:; "
        . "frame-src https://www.youtube.com https://www.youtube-nocookie.com; "
        . "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (is_https_early()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    // Trang có dữ liệu cá nhân: không cho trình duyệt / proxy lưu cache
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
}

function is_https_early(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
        || (TRUST_PROXY_HTTPS && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');      // từ chối session ID do client tự đặt (chống session fixation)
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_name('PEOPLEHUBSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (BASE_URL === '' ? '/' : BASE_URL . '/'),
        'secure'   => is_https_early(),            // cookie chỉ gửi qua HTTPS khi site chạy HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/approval.php';
require_once __DIR__ . '/schedule.php';
require_once __DIR__ . '/flow_preview.php';

// eLearning helpers (nếu có)
if (file_exists(__DIR__ . '/learn/helpers.php')) {
    require_once __DIR__ . '/learn/helpers.php';
}
if (file_exists(__DIR__ . '/learn/gamify.php')) {
    require_once __DIR__ . '/learn/gamify.php';
}
if (file_exists(__DIR__ . '/learn/settings.php')) {
    require_once __DIR__ . '/learn/settings.php';
}
if (file_exists(__DIR__ . '/learn/schema.php')) {
    require_once __DIR__ . '/learn/schema.php';
}

// Tự nâng cấp CSDL cũ (thêm bảng/cột mới nếu thiếu) — chỉ chạy 1 lần cho mỗi phiên bản
if (function_exists('schema_migrate')) {
    schema_migrate();
}

/* ---------- Kiểm tra phiên ở MỖI request ----------
 *  - Tài khoản bị khóa / nghỉ việc / bị xóa  -> đăng xuất ngay (trước đây vẫn dùng được tới khi hết phiên)
 *  - Quyền (role) luôn lấy lại từ CSDL        -> đổi vai trò có hiệu lực ngay
 *  - Đổi / reset mật khẩu                     -> các phiên đang mở khác bị đăng xuất
 *  - Quá thời gian không thao tác              -> đăng xuất
 *  - Mật khẩu mặc định (must_change_pw)        -> bắt buộc đổi trước khi dùng các chức năng khác
 */
if (is_logged_in()) {
    $__script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $__isApi  = is_ajax() || strpos($__script, '/api/') !== false;
    $__fail   = null;

    $__row = q_one('SELECT id, role, status, password, must_change_pw, full_name, username FROM users WHERE id = ?', [current_user_id()]);
    if (!$__row || $__row['status'] !== 'active') {
        $__fail = 'Tài khoản đã bị khóa hoặc không còn tồn tại.';
    } elseif (!isset($_SESSION['pw_sig']) || !hash_equals((string) $_SESSION['pw_sig'], password_sig($__row['password']))) {
        $__fail = 'Mật khẩu đã thay đổi — vui lòng đăng nhập lại.';
    } elseif (!empty($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > SESSION_IDLE_MINUTES * 60) {
        $__fail = 'Phiên đăng nhập đã hết hạn do không hoạt động. Vui lòng đăng nhập lại.';
    }

    if ($__fail !== null) {
        logout();
        if ($__isApi) json_response(['ok' => false, 'error' => 'Phiên đăng nhập không còn hiệu lực.', 'login' => true], 401);
        session_start();
        flash('warning', $__fail);
        redirect('auth/login.php');
    }

    $_SESSION['role'] = $__row['role'];                         // đồng bộ quyền từ CSDL
    $_SESSION['name'] = $__row['full_name'];
    if (!$__isApi) $_SESSION['last_activity'] = time();          // request nền (chat/thông báo) không kéo dài phiên

    // Bắt buộc đổi mật khẩu mặc định: chỉ cho vào trang hồ sơ (tab đổi mật khẩu), đăng xuất và chính trang đăng nhập
    if (!empty($__row['must_change_pw'])) {
        $__allowed = ['/profile.php', '/auth/logout.php'];
        $__ok = false;
        foreach ($__allowed as $__a) { if (substr($__script, -strlen($__a)) === $__a) { $__ok = true; break; } }
        if (!$__ok) {
            if ($__isApi) json_response(['ok' => false, 'error' => 'Bạn cần đổi mật khẩu mặc định trước khi tiếp tục.'], 403);
            flash('warning', 'Vui lòng đổi mật khẩu mặc định trước khi sử dụng hệ thống.');
            redirect('profile.php?tab=password');
        }
    }
    unset($__script, $__isApi, $__fail, $__row, $__allowed, $__ok, $__a);
}

// Kiểm tra CSRF tự động cho mọi request POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

// Cập nhật "lần cuối online" (tối đa 1 lần/phút)
if (is_logged_in() && (empty($_SESSION['last_seen_update']) || time() - $_SESSION['last_seen_update'] > 60)) {
    q('UPDATE users SET last_seen = NOW() WHERE id = ?', [current_user_id()]);
    $_SESSION['last_seen_update'] = time();
}
