<?php
/**
 * Các hàm dùng chung
 */

/* ---------- Xuất dữ liệu an toàn (chống XSS) ---------- */

/** Escape mọi dữ liệu người dùng trước khi in ra HTML */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* ---------- URL & điều hướng ---------- */

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    // Nhận đường dẫn tương đối ("learn/courses/index.php"), đường dẫn đã có BASE_URL (url(...)) và URL đầy đủ CÙNG MÁY CHỦ.
    // URL trỏ sang tên miền khác bị từ chối (chống Open Redirect) -> về trang chủ.
    if (preg_match('#^(https?:)?//#i', $path)) {
        $host = parse_url(preg_replace('#^//#', 'http://', $path), PHP_URL_HOST);
        $self = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST);
        if (!$host || !$self || strcasecmp($host, $self) !== 0) {
            $path = url('dashboard.php');
        }
    } elseif (!(BASE_URL !== '' && strpos($path, BASE_URL . '/') === 0)) {
        $path = url($path);
    }
    $path = str_replace(["\r", "\n"], '', $path);          // chống HTTP header injection
    header('Location: ' . $path);
    exit;
}

/**
 * Chỉ chấp nhận đường dẫn nội bộ của ứng dụng (bắt đầu bằng "/" + BASE_URL, không phải "//host", không có ký tự điều khiển).
 * Dùng cho mọi redirect lấy từ dữ liệu người dùng / DB (sau đăng nhập, link thông báo...). Trả null nếu không hợp lệ.
 */
function safe_internal_path(?string $p): ?string
{
    $p = (string) $p;
    if ($p === '' || preg_match('~[\x00-\x1F\x7F\\\\]~', $p)) return null;
    if (!preg_match('~^/(?!/)~', $p)) return null;
    if (BASE_URL !== '' && $p !== BASE_URL && strpos($p, BASE_URL . '/') !== 0 && strpos($p, BASE_URL . '?') !== 0) return null;
    return $p;
}

/** Đang chạy qua HTTPS? (chỉ tin X-Forwarded-Proto khi TRUST_PROXY_HTTPS = true) */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') return true;
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) return true;
    return TRUST_PROXY_HTTPS && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Địa chỉ gốc công khai (https://host). Ưu tiên APP_URL; nếu không có thì chỉ nhận Host hợp lệ (chống Host header injection) */
function app_origin(): string
{
    if (APP_URL !== '') return rtrim(APP_URL, '/');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) $host = 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/** Lấy tham số int từ GET/POST */
function input_int(string $key, int $default = 0): int
{
    return isset($_REQUEST[$key]) ? (int) $_REQUEST[$key] : $default;
}

function input(string $key, string $default = ''): string
{
    return isset($_REQUEST[$key]) && !is_array($_REQUEST[$key]) ? trim((string) $_REQUEST[$key]) : $default;
}

/** Ngày hợp lệ dạng Y-m-d hoặc null */
function valid_date(?string $s): ?string
{
    $d = $s ? DateTime::createFromFormat('Y-m-d', $s) : false;
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

/** Giờ hợp lệ H:i -> H:i:00 hoặc null */
function valid_time(?string $s): ?string
{
    if ($s && preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $s, $m)) {
        return $m[1] . ':' . $m[2] . ':00';
    }
    return null;
}

function fmt_date(?string $d): string
{
    return $d ? date('d/m/Y', strtotime($d)) : '—';
}

function fmt_dt(?string $d): string
{
    return $d ? date('d/m/Y H:i', strtotime($d)) : '—';
}

function fmt_time(?string $t): string
{
    return $t ? substr($t, 0, 5) : '—';
}

/* ---------- Thông báo flash ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function render_flash(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $html .= '<div class="alert alert-' . e($f['type']) . ' alert-dismissible fade show">'
               . e($f['message'])
               . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/* ---------- Mật khẩu ---------- */

/** Kiểm tra độ mạnh mật khẩu mới. @return string|null thông báo lỗi, null nếu đạt */
function password_policy_error(string $pw, ?string $username = null): ?string
{
    if (mb_strlen($pw) < PASSWORD_MIN_LENGTH) return 'Mật khẩu tối thiểu ' . PASSWORD_MIN_LENGTH . ' ký tự.';
    if (strlen($pw) > 128) return 'Mật khẩu tối đa 128 ký tự.';
    if ($pw === DEFAULT_PASSWORD) return 'Không dùng mật khẩu mặc định (' . DEFAULT_PASSWORD . ').';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Mật khẩu phải có cả chữ và số.';
    if ($username !== null && $username !== '' && stripos($pw, $username) !== false) return 'Mật khẩu không được chứa tên đăng nhập.';
    $weak = ['12345678', '123456789', 'password', 'password1', 'qwerty123', 'abc12345', 'admin123', 'matkhau123', 'peoplehub1'];
    if (in_array(strtolower($pw), $weak, true)) return 'Mật khẩu quá dễ đoán.';
    return null;
}

/** Mật khẩu tạm ngẫu nhiên (bỏ ký tự dễ nhầm 0/O, 1/l/I). Luôn có cả chữ và số. */
function generate_temp_password(int $len = 10): string
{
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz';
    $digits  = '23456789';
    $all     = $letters . $digits;
    $chars   = [$letters[random_int(0, strlen($letters) - 1)], $digits[random_int(0, strlen($digits) - 1)]];
    while (count($chars) < $len) $chars[] = $all[random_int(0, strlen($all) - 1)];
    for ($i = count($chars) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]]; }
    return implode('', $chars);
}

/** Dấu vân tay của mật khẩu hiện tại — lưu trong phiên để đổi/reset mật khẩu sẽ làm mất hiệu lực các phiên đang mở */
function password_sig(string $hash): string
{
    return substr(hash('sha256', $hash), 0, 32);
}

/* ---------- Xuất CSV an toàn (chống CSV / Formula Injection) ---------- */

/** Ô bắt đầu bằng = + - @ tab CR có thể bị Excel hiểu là công thức -> thêm dấu ' phía trước */
function csv_safe($v): string
{
    $v = (string) ($v ?? '');
    return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/** Gọi tự động trong init.php cho mọi POST. AJAX gửi token qua header X-CSRF-Token */
function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals(csrf_token(), (string) $token)) {
        http_response_code(419);
        if (is_ajax()) {
            json_response(['ok' => false, 'error' => 'CSRF token không hợp lệ. Hãy tải lại trang.'], 419);
        }
        exit('Phiên làm việc đã hết hạn (CSRF). <a href="javascript:history.back()">Quay lại</a> và thử lại.');
    }
}

/* ---------- JSON / AJAX ---------- */

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- Ảnh đại diện ---------- */

/**
 * Lưu ảnh đại diện: kiểm tra đó là ảnh thật (getimagesize), tối đa 2MB, cắt vuông 256x256 và ghi lại bằng GD.
 * @return string|null URL ảnh, hoặc null nếu không chọn file
 * @throws RuntimeException khi file không hợp lệ
 */
function save_avatar(string $field = 'avatar'): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Lỗi upload ảnh (mã ' . $f['error'] . ').');
    if ($f['size'] > 2 * 1024 * 1024) throw new RuntimeException('Ảnh đại diện tối đa 2MB.');
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('File không phải ảnh hợp lệ (chấp nhận JPG, PNG, GIF, WEBP).');

    $dir = UPLOAD_DIR . '/avatars';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $base = date('Ymd_His') . '_' . bin2hex(random_bytes(6));

    if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
        $src = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
        if ($src) {
            $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
            $dst = imagecreatetruecolor(256, 256);
            $png = $info[2] !== IMAGETYPE_JPEG;
            if ($png) { imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); }
            imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 256, 256, $side, $side);
            $name = $base . ($png ? '.png' : '.jpg');
            $ok = $png ? imagepng($dst, "$dir/$name", 6) : imagejpeg($dst, "$dir/$name", 88);
            imagedestroy($src); imagedestroy($dst);
            if (!$ok) throw new RuntimeException('Không lưu được ảnh.');
            return UPLOAD_URL . '/avatars/' . $name;
        }
    }
    $name = $base . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Không lưu được ảnh.');
    return UPLOAD_URL . '/avatars/' . $name;
}

/** Xóa file ảnh đại diện cũ (chỉ xóa file nằm trong thư mục avatars của hệ thống) */
function delete_avatar_file(?string $url): void
{
    if (!$url || strpos($url, UPLOAD_URL . '/avatars/') !== 0) return;
    $path = UPLOAD_DIR . '/avatars/' . basename($url);
    if (is_file($path)) @unlink($path);
}

/* ---------- Tiện ích hiển thị ---------- */

function time_ago(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return 'vừa xong';
    if ($diff < 3600)   return floor($diff / 60) . ' phút trước';
    if ($diff < 86400)  return floor($diff / 3600) . ' giờ trước';
    if ($diff < 604800) return floor($diff / 86400) . ' ngày trước';
    return date('d/m/Y', strtotime($datetime));
}

function avatar_url(?array $user): string
{
    if (!empty($user['avatar'])) {
        return e($user['avatar']);
    }
    $name = urlencode($user['full_name'] ?? 'U');
    return "https://ui-avatars.com/api/?name={$name}&background=random&size=64";
}

function role_label(string $role): string
{
    return ['admin' => 'Quản trị', 'hr' => 'Nhân sự', 'teacher' => 'Giảng viên', 'employee' => 'Nhân viên', 'student' => 'Học viên'][$role] ?? $role;
}

function user_status_label(string $s): array
{
    return ['active' => ['Đang làm việc', 'success'], 'blocked' => ['Bị khóa', 'secondary'], 'resigned' => ['Đã nghỉ việc', 'dark']][$s] ?? [$s, 'secondary'];
}

/** Badge trạng thái ĐƠN */
function request_status_badge(string $status): string
{
    $m = ['PENDING' => ['Đang chờ duyệt', 'warning text-dark'], 'APPROVED' => ['Đã duyệt', 'success'],
          'REJECTED' => ['Từ chối', 'danger'], 'CANCELLED' => ['Đã hủy', 'secondary']][$status] ?? [$status, 'secondary'];
    return '<span class="badge bg-' . $m[1] . '">' . e($m[0]) . '</span>';
}

/** Phân trang đơn giản: trả [offset, pages, page] */
function paginate(int $total, int $per, int $page): array
{
    $pages = max(1, (int) ceil($total / $per));
    $page = min(max(1, $page), $pages);
    return [($page - 1) * $per, $pages, $page];
}

/** Tính số giờ giữa 2 mốc giờ (qua đêm nếu kết thúc <= bắt đầu) */
function hours_between(string $start, string $end): float
{
    $s = strtotime("1970-01-01 $start"); $e = strtotime("1970-01-01 $end");
    if ($e <= $s) $e += 86400;
    return round(($e - $s) / 3600, 2);
}

/** Chạy $fn trong 1 transaction (nếu đang ở trong transaction thì dùng luôn) */
function with_tx(callable $fn)
{
    $own = !db()->inTransaction();
    if ($own) db()->beginTransaction();
    try {
        $r = $fn();
        if ($own) db()->commit();
        return $r;
    } catch (Throwable $e) {
        if ($own && db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/* ---------- Thông báo ---------- */

/**
 * Tạo thông báo. $type: info | request | approve | reject | notify | live | reminder | forum | course
 * $dedupeKey (tùy chọn): cùng (người nhận, khóa) chỉ tạo 1 lần — dùng cho nhắc nhở tự động để không bị gửi lặp.
 */
function notify(int $userId, string $title, ?string $link = null, string $type = 'info', ?string $dedupeKey = null): void
{
    if ($dedupeKey !== null) {
        q('INSERT IGNORE INTO notifications (user_id, title, link, type, dedupe_key) VALUES (?, ?, ?, ?, ?)',
          [$userId, mb_substr($title, 0, 255), $link, $type, mb_substr($dedupeKey, 0, 60)]);
        return;
    }
    q('INSERT INTO notifications (user_id, title, link, type) VALUES (?, ?, ?, ?)', [$userId, mb_substr($title, 0, 255), $link, $type]);
}

/** Biểu tượng + màu cho từng loại thông báo */
function notif_meta(string $type): array
{
    return [
        'request' => ['bi-inbox-fill', 'text-primary'],
        'approve' => ['bi-check-circle-fill', 'text-success'],
        'reject'  => ['bi-x-circle-fill', 'text-danger'],
        'notify'  => ['bi-megaphone-fill', 'text-info'],
        'live'     => ['bi-camera-video-fill', 'text-success'],
        'reminder' => ['bi-alarm-fill', 'text-warning'],
        'forum'    => ['bi-chat-left-text-fill', 'text-primary'],
        'course'   => ['bi-journal-bookmark-fill', 'text-primary'],
    ][$type] ?? ['bi-bell-fill', 'text-secondary'];
}

/* ---------- Quỹ phép năm (phép năm + độc hại + làm đủ công theo ca) ---------- */

/**
 * Kiểm tra nhân viên có "làm đủ công" trong 1 tháng theo lịch chia ca/đăng ký ca hay không.
 * Đủ công = mọi ngày có lịch làm việc đều có chấm công (check_in) hoặc được nghỉ phép năm/phép khác đã duyệt.
 */
function leave_is_full_month(int $userId, int $year, int $month): bool
{
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to   = date('Y-m-t', strtotime($from));
    $scheduled = q_all('SELECT work_date FROM work_schedules WHERE user_id = ? AND work_date BETWEEN ? AND ?', [$userId, $from, $to]);
    if (!$scheduled) {
        return false; // không có lịch thì không tính đủ công
    }
    $dates = array_column($scheduled, 'work_date');
    // Ngày có chấm công
    $attended = [];
    foreach (q_all('SELECT work_date FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ? AND check_in IS NOT NULL', [$userId, $from, $to]) as $r) {
        $attended[$r['work_date']] = true;
    }
    // Ngày được nghỉ phép đã duyệt (bất kỳ loại nào)
    $onLeave = [];
    foreach (q_all("SELECT from_date, to_date FROM leave_requests WHERE user_id = ? AND status = 'APPROVED' AND from_date <= ? AND to_date >= ?", [$userId, $to, $from]) as $r) {
        for ($t = strtotime($r['from_date']); $t <= strtotime($r['to_date']); $t += 86400) {
            $d = date('Y-m-d', $t);
            if ($d >= $from && $d <= $to) {
                $onLeave[$d] = true;
            }
        }
    }
    foreach ($dates as $d) {
        if (empty($attended[$d]) && empty($onLeave[$d])) {
            return false;
        }
    }
    return true;
}

/**
 * Số tháng làm đủ công trong năm (chỉ tính các tháng đã qua hoặc tháng hiện tại nếu đã hết tháng).
 * Mỗi tháng đủ công = +1 ngày phép năm.
 */
function leave_full_months_count(int $userId, int $year): int
{
    $nowY = (int) date('Y');
    $nowM = (int) date('n');
    $maxM = ($year < $nowY) ? 12 : (($year === $nowY) ? max(0, $nowM - 1) : 0); // tháng đã kết thúc
    if ($maxM <= 0) {
        return 0;
    }
    $n = 0;
    for ($m = 1; $m <= $maxM; $m++) {
        if (leave_is_full_month($userId, $year, $m)) {
            $n++;
        }
    }
    return $n;
}

/** Tổng số ngày phép năm tối đa được cộng dồn (phép của năm + phép dư chuyển sang) */
const LEAVE_ANNUAL_MAX_ACCUMULATED = 36.0;
/** Số năm tối đa truy ngược để tính phép dư (tránh truy vấn quá nhiều) */
const LEAVE_CARRY_LOOKBACK_YEARS = 10;

function leave_annual_type(?array $leaveType = null): ?array
{
    if ($leaveType !== null) {
        return $leaveType;
    }
    return q_one("SELECT * FROM leave_types WHERE name = 'Phép năm' AND is_active = 1 LIMIT 1")
        ?: (q_one('SELECT * FROM leave_types WHERE id = 1') ?: null);
}

/**
 * Phép năm phát sinh riêng trong 1 năm (chưa gồm phép dư năm trước):
 *   base (từ leave_types.quota_days của "Phép năm")
 * + extra_leave_days của bộ phận (độc hại)
 * + số tháng làm đủ công theo lịch ca trong năm
 */
function leave_annual_year_quota(int $userId, int $year, array $leaveType): float
{
    $base = (float) $leaveType['quota_days'];
    if ($base <= 0) {
        return 0.0; // không giới hạn hoặc không phải phép năm
    }
    $extra = (float) q_val('SELECT COALESCE(d.extra_leave_days, 0) FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?', [$userId]);
    $months = leave_full_months_count($userId, $year);
    return $base + $extra + $months;
}

/**
 * Chi tiết quỹ phép năm của 1 nhân viên trong 1 năm:
 *   own   = phép phát sinh trong năm
 *   carry = phép năm trước chưa dùng chuyển sang
 *   total = min(own + carry, 36)
 * Phép dư năm trước = quỹ (total) năm trước - số ngày phép năm đã được duyệt trong năm trước.
 * Chỉ tính các năm từ năm vào làm (hire_date, nếu trống thì created_at).
 */
function leave_annual_breakdown(int $userId, int $year, ?array $leaveType = null): array
{
    static $cache = [];
    $empty = ['own' => 0.0, 'carry' => 0.0, 'total' => 0.0];
    $leaveType = leave_annual_type($leaveType);
    if (!$leaveType || (float) $leaveType['quota_days'] <= 0) {
        return $empty;
    }
    $key = $userId . ':' . $year . ':' . $leaveType['id'];
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $startYear = (int) q_val('SELECT YEAR(COALESCE(hire_date, created_at)) FROM users WHERE id = ?', [$userId]);
    if ($startYear <= 0) {
        $startYear = $year;
    }
    if ($year < $startYear) {
        return $cache[$key] = $empty;
    }
    $startYear = max($startYear, $year - LEAVE_CARRY_LOOKBACK_YEARS);

    // Ngày phép năm đã được duyệt theo từng năm
    $usedByYear = [];
    foreach (q_all("SELECT YEAR(from_date) AS y, SUM(days) AS d FROM leave_requests
            WHERE user_id = ? AND leave_type_id = ? AND status = 'APPROVED' AND YEAR(from_date) BETWEEN ? AND ?
            GROUP BY YEAR(from_date)", [$userId, $leaveType['id'], $startYear, $year - 1]) as $r) {
        $usedByYear[(int) $r['y']] = (float) $r['d'];
    }

    $carry = 0.0;
    $result = $empty;
    for ($y = $startYear; $y <= $year; $y++) {
        $own = leave_annual_year_quota($userId, $y, $leaveType);
        $total = min($own + $carry, LEAVE_ANNUAL_MAX_ACCUMULATED);
        $result = ['own' => $own, 'carry' => $carry, 'total' => $total];
        $cache[$userId . ':' . $y . ':' . $leaveType['id']] = $result;
        // Phép dư chuyển sang năm sau
        $carry = max(0.0, $total - ($usedByYear[$y] ?? 0.0));
    }
    return $result;
}

/**
 * Quỹ phép năm hiệu lực của 1 nhân viên trong 1 năm
 * = phép phát sinh trong năm + phép dư năm trước (cộng dồn tối đa 36 ngày).
 */
function leave_annual_quota(int $userId, int $year, ?array $leaveType = null): float
{
    return leave_annual_breakdown($userId, $year, $leaveType)['total'];
}
