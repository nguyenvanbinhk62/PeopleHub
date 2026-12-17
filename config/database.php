<?php
/**
 * Kết nối MySQL bằng PDO (singleton).
 * XAMPP mặc định: user "root", mật khẩu rỗng.
 */

// Giá trị mặc định chỉ dành cho XAMPP trên máy dev. KHI TRIỂN KHAI THẬT:
//  - tạo user MySQL riêng (không dùng root), chỉ cấp quyền trên CSDL peoplehub;
//  - đặt DB_USER / DB_PASS trong config/config.local.php (hoặc biến môi trường PEOPLEHUB_DB_*).
if (!defined('DB_HOST')) define('DB_HOST', getenv('PEOPLEHUB_DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', getenv('PEOPLEHUB_DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('PEOPLEHUB_DB_NAME') ?: 'peoplehub');
if (!defined('DB_USER')) define('DB_USER', getenv('PEOPLEHUB_DB_USER') ?: 'root');
if (!defined('DB_PASS')) define('DB_PASS', getenv('PEOPLEHUB_DB_PASS') !== false ? getenv('PEOPLEHUB_DB_PASS') : '');

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,   // prepared statement thật -> chống SQL Injection
            ]);
            $pdo->exec("SET time_zone = '+07:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            error_log('[PeopleHub] DB connect error: ' . $e->getMessage());
            exit(APP_DEBUG ? 'Lỗi kết nối CSDL: ' . $e->getMessage() : 'Lỗi kết nối cơ sở dữ liệu.');
        }
    }
    return $pdo;
}

/* ---------- Helper truy vấn ngắn gọn ---------- */

/** Chạy câu lệnh có tham số, trả về PDOStatement */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Lấy 1 dòng */
function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row ?: null;
}

/** Lấy nhiều dòng */
function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** Lấy 1 giá trị */
function q_val(string $sql, array $params = [])
{
    return q($sql, $params)->fetchColumn();
}
