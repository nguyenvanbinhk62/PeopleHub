<?php
/**
 * XÁC THỰC & PHÂN QUYỀN — HRM + E-Learning tích hợp
 *
 * Vai trò: admin | hr | teacher | employee | student
 * - admin: toàn quyền
 * - hr: quản lý nhân sự
 * - teacher: giảng viên (quản lý khóa học của mình)
 * - employee: nhân viên (có thể học + làm đơn từ)
 * - student: học viên thuần (tương thích eLearning cũ)
 */

const PERMISSIONS = [
    'admin' => ['*'],
    'hr' => [
        'employee.manage', 'org.manage', 'shift.manage', 'schedule.manage',
        'attendance.manage', 'request.view_all', 'report.view', 'leave.manage',
        'schedule.manual_add',
        // eLearning
        'course.create', 'course.manage', 'quiz.manage', 'quiz.grade',
        'survey.manage', 'survey.stats', 'survey.create', 'forum.post', 'forum.pin', 'chat.use',
        'course.enroll', 'course.learn', 'quiz.take', 'survey.answer', 'dashboard.student',
    ],
    'teacher' => [
        'dashboard.teacher',
        'course.create', 'course.manage',
        'quiz.manage', 'quiz.grade',
        'survey.manage', 'survey.stats', 'survey.create',
        'forum.post', 'forum.pin',
        'chat.use',
        // HRM cơ bản
        'attendance.self',
        // Giảng viên cũng là nhân viên nên có thể được thêm vào khóa học của người khác
        'course.enroll', 'course.learn', 'quiz.take', 'survey.answer', 'dashboard.student',
    ],
    'employee' => [
        'survey.create',
        'chat.use',
        'course.enroll', 'course.learn',
        'quiz.take',
        'survey.answer',
        'forum.post',
        'dashboard.student',
    ],
    'student' => [
        'survey.create',
        'dashboard.student',
        'course.enroll', 'course.learn',
        'quiz.take',
        'survey.answer',
        'forum.post',
        'chat.use',
    ],
];

/* ---------- Trạng thái đăng nhập ---------- */

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

/** Thông tin user hiện tại (cache trong 1 request) */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = is_logged_in() ? q_one(
            'SELECT u.*, p.name AS position_name, d.name AS department_name
             FROM users u
             LEFT JOIN positions p ON p.id = u.position_id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.id = ?', [current_user_id()]) : null;
        if ($user) {
            unset($user['password'], $user['reset_token'], $user['reset_expires']);
        }
    }
    return $user;
}

function user_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

function has_role(string ...$roles): bool
{
    return in_array(user_role(), $roles, true);
}

function is_admin(): bool
{
    return user_role() === 'admin';
}

/** Kiểm tra quyền theo bảng PERMISSIONS */
function can(string $permission): bool
{
    $perms = PERMISSIONS[user_role()] ?? [];
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}

/* ---------- Đăng nhập / đăng xuất ---------- */

/** Đã vượt giới hạn đăng nhập sai chưa? Đếm theo tên đăng nhập và theo IP trong 15 phút (lưu ở CSDL nên đổi cookie/phiên không né được) */
function login_is_throttled(string $login): bool
{
    try {
        $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
        $u  = mb_substr($login, 0, 60);
        $base = "SELECT COUNT(*) FROM activity_logs WHERE action = 'login_fail' AND created_at > NOW() - INTERVAL 15 MINUTE";
        if ((int) q_val("$base AND username = ? AND ip = ?", [$u, $ip]) >= LOGIN_MAX_FAILS_USER) return true;
        if ((int) q_val("$base AND username = ?", [$u]) >= LOGIN_MAX_FAILS_USER_GLOBAL) return true;
        return (int) q_val("$base AND ip = ?", [$ip]) >= LOGIN_MAX_FAILS_IP;
    } catch (Throwable $e) {
        return false;      // lỗi bảng log không được làm sập đăng nhập
    }
}

/** @return string|null  thông báo lỗi, hoặc null nếu thành công */
function attempt_login(string $login, string $password): ?string
{
    if (login_is_throttled($login)) {
        log_activity('login_blocked', 'Bị chặn tạm thời do đăng nhập sai quá nhiều lần', null, mb_substr($login, 0, 60));
        return 'Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút hoặc liên hệ quản trị viên.';
    }
    $login = mb_substr($login, 0, 120);
    $password = substr($password, 0, 1024);                       // tránh băm chuỗi quá dài (DoS)
    $user = q_one('SELECT * FROM users WHERE username = ? OR email = ?', [$login, $login]);
    // Luôn chạy password_verify (kể cả khi không có user) để thời gian phản hồi không lộ tài khoản có tồn tại hay không
    $hash = $user ? $user['password'] : '$2y$10$O1OUrSJu8juiM2i9JyZw.erfxH7hhkcx58OlSbgdGZbJNf0FtDGKO';
    $ok = password_verify($password, $hash);
    if (!$user || !$ok) {
        log_activity('login_fail', 'Sai mật khẩu / không tồn tại', $user ? (int) $user['id'] : null, mb_substr($login, 0, 60));
        return 'Sai tên đăng nhập hoặc mật khẩu.';
    }
    if ($user['status'] !== 'active') {
        log_activity('login_fail', 'Tài khoản không hoạt động (' . $user['status'] . ')', (int) $user['id'], $user['username']);
        return 'Tài khoản đã bị khóa. Liên hệ quản trị viên.';
    }
    session_regenerate_id(true);
    $_SESSION['user_id']       = (int) $user['id'];
    $_SESSION['role']          = $user['role'];
    $_SESSION['name']          = $user['full_name'];
    $_SESSION['username']      = $user['username'];
    $_SESSION['pw_sig']        = password_sig($user['password']);
    $_SESSION['last_activity'] = time();
    unset($_SESSION['csrf_token']);                               // token CSRF mới cho phiên mới
    log_activity('login', 'Đăng nhập thành công', (int) $user['id'], $user['username']);

    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $new = password_hash($password, PASSWORD_DEFAULT);
        q('UPDATE users SET password = ? WHERE id = ?', [$new, $user['id']]);
        $_SESSION['pw_sig'] = password_sig($new);
    }
    return null;
}

function logout(): void
{
    if (is_logged_in()) {
        log_activity('logout', 'Đăng xuất', current_user_id(), $_SESSION['username'] ?? '');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ---------- Kiểm tra truy cập ---------- */

function require_login(): void
{
    if (!is_logged_in()) {
        flash('warning', 'Vui lòng đăng nhập để tiếp tục.');
        redirect('auth/login.php');
    }
}

function require_role(string ...$roles): void
{
    require_login();
    if (!has_role(...$roles) && !is_admin()) {
        http_response_code(403);
        flash('danger', 'Bạn không có quyền truy cập trang này.');
        redirect('dashboard.php');
    }
}

function require_permission(string $permission): void
{
    require_login();
    if (!can($permission)) {
        http_response_code(403);
        flash('danger', 'Bạn không có quyền thực hiện thao tác này.');
        redirect('dashboard.php');
    }
}

/* ---------- eLearning: sở hữu dữ liệu ---------- */

function can_manage_course(array $course): bool
{
    if (is_admin() || (can('course.manage') && has_role('hr'))) return true;
    return (int)($course['teacher_id'] ?? 0) === current_user_id();
}

function can_access_course(array $course): bool
{
    if (can_manage_course($course)) return true;
    if (!can('course.learn') && !can('course.enroll')) return false;
    $enrolled = q_val('SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ?', [current_user_id(), $course['id']]);
    return (bool) $enrolled;
}

function course_or_deny(int $id, bool $manage = false): array
{
    $course = q_one('SELECT * FROM courses WHERE id = ?', [$id]);
    if (!$course) {
        flash('danger', 'Không tìm thấy khóa học.');
        redirect('learn/courses/index.php');
    }
    if ($manage && !can_manage_course($course)) {
        http_response_code(403);
        flash('danger', 'Bạn không có quyền quản lý khóa học này.');
        redirect('learn/courses/index.php');
    }
    // Người học chỉ vào được khóa học mình có trong danh sách (đã được thêm / import); người quản lý thì luôn vào được
    if (!$manage && !can_access_course($course)) {
        http_response_code(403);
        flash('danger', 'Bạn chưa được thêm vào khóa học này.');
        redirect('learn/courses/index.php');
    }
    return $course;
}
