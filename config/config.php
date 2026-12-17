<?php
/**
 * Cấu hình chung — PeopleHub — Nhân sự + Đào tạo
 * Sửa BASE_URL nếu bạn đặt thư mục khác tên "hrm_learning" trong htdocs.
 */

// Cấu hình riêng cho từng máy chủ (DB, APP_DEBUG, APP_URL...) — đặt trong config/config.local.php (KHÔNG commit lên Git).
// Xem config/config.local.php.example
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

define('APP_NAME', 'PeopleHub');
// BASE_URL tự nhận theo tên thư mục chứa dự án trong htdocs (vd. /peoplehub). Muốn cố định thì thay bằng chuỗi, vd. '/peoplehub'
$__docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? strtr(realpath($_SERVER['DOCUMENT_ROOT']) ?: '', chr(92), '/') : '';
$__base    = strtr(dirname(__DIR__), chr(92), '/');
define('BASE_URL', ($__docRoot !== '' && stripos($__base, $__docRoot) === 0) ? rtrim(substr($__base, strlen($__docRoot)), '/') : '/peoplehub');
define('BASE_PATH', dirname(__DIR__));                     // C:\xampp\htdocs\hrm_learning

// Upload
define('UPLOAD_DIR', BASE_PATH . '/assets/uploads');
define('UPLOAD_URL', BASE_URL . '/assets/uploads');
define('MAX_UPLOAD_SIZE', 50 * 1024 * 1024);               // 50MB
define('ALLOWED_UPLOAD_EXT', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'mp4', 'webm']);

// Mật khẩu mặc định khi tài khoản được RESET hoặc tạo mới không nhập mật khẩu
// (chỉ còn là giá trị dự phòng / để chặn người dùng đặt lại đúng mật khẩu này; reset & import đã dùng mật khẩu tạm NGẪU NHIÊN)
if (!defined('DEFAULT_PASSWORD')) define('DEFAULT_PASSWORD', '123456');

// Chat
define('CHAT_POLL_INTERVAL', 2000);                        // ms

// Môi trường: true khi phát triển (hiện lỗi), false khi chạy thật.
// MẶC ĐỊNH TẮT (an toàn). Bật trên máy dev bằng config.local.php:  define('APP_DEBUG', true);
if (!defined('APP_DEBUG')) define('APP_DEBUG', false);

// URL gốc công khai của hệ thống, ví dụ 'https://hr.congty.vn' (dùng khi tạo link xác thực chứng chỉ, email...).
// Nên đặt khi triển khai thật để không phụ thuộc header Host do client gửi.
if (!defined('APP_URL')) define('APP_URL', '');

// Chỉ tin header X-Forwarded-Proto khi hệ thống chạy sau reverse proxy / load balancer đáng tin cậy
if (!defined('TRUST_PROXY_HTTPS')) define('TRUST_PROXY_HTTPS', false);

// Phiên đăng nhập: tự đăng xuất sau N phút KHÔNG thao tác (không tính request nền như chat/thông báo)
if (!defined('SESSION_IDLE_MINUTES')) define('SESSION_IDLE_MINUTES', 120);

// Chống dò mật khẩu (đếm trong 15 phút, lưu ở CSDL):
//  - cùng tài khoản + cùng IP : tối đa 5 lần sai   (người dùng gõ nhầm chỉ khóa chính IP của mình)
//  - cùng tài khoản, mọi IP    : tối đa 20 lần sai  (chặn dò mật khẩu phân tán nhưng khó bị kẻ xấu "khóa hộ" tài khoản)
//  - cùng IP, mọi tài khoản    : tối đa 30 lần sai  (chặn dò nhiều tài khoản)
if (!defined('LOGIN_MAX_FAILS_USER'))        define('LOGIN_MAX_FAILS_USER', 5);
if (!defined('LOGIN_MAX_FAILS_USER_GLOBAL')) define('LOGIN_MAX_FAILS_USER_GLOBAL', 20);
if (!defined('LOGIN_MAX_FAILS_IP'))          define('LOGIN_MAX_FAILS_IP', 30);

// Mật khẩu tối thiểu
if (!defined('PASSWORD_MIN_LENGTH')) define('PASSWORD_MIN_LENGTH', 8);

date_default_timezone_set('Asia/Ho_Chi_Minh');

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');          // không lộ đường dẫn / câu SQL ra trình duyệt
    ini_set('log_errors', '1');              // lỗi vẫn được ghi vào error.log của PHP/Apache
    error_reporting(E_ALL);
}

// ===== CHỖ SỬA NHANH =====
define('APP_FOOTER', '© Copyright 2026 - PeopleHub');

// Ca làm / giới hạn tăng ca
define('OT_MAX_HOURS_PER_DAY', 4);
define('OT_MAX_HOURS_PER_MONTH', 40);

// Gọi thoại / video trong chat (WebRTC)
define('CALL_ICE_SERVERS', [
    ['urls' => 'stun:stun.l.google.com:19302'],
    ['urls' => 'stun:stun1.l.google.com:19302'],
]);
