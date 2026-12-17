<?php
/**
 * DDL dùng cho TỰ NÂNG CẤP CSDL cũ (gọi từ includes/init.php). Cài mới: chỉ cần import database/elearning.sql.
 * Mọi câu đều "IF NOT EXISTS" nên chạy lại nhiều lần vẫn an toàn.
 */
function schema_ddl_v5(): array
{
    return array_filter(array_map('trim', explode(';', <<<'SQL'
CREATE TABLE IF NOT EXISTS certificates (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id   INT UNSIGNED NOT NULL,
    course_id INT UNSIGNED NOT NULL,
    code      VARCHAR(20)  NOT NULL,
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cert_user_course (user_id, course_id),
    UNIQUE KEY uq_cert_code (code),
    CONSTRAINT fk_cert_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
    CONSTRAINT fk_cert_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS live_sessions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id   INT UNSIGNED NOT NULL,
    title       VARCHAR(200) NOT NULL,
    description TEXT NULL,
    platform    VARCHAR(10)  NOT NULL DEFAULT 'meet',     -- zoom | meet | internal | other
    join_url    VARCHAR(500) NULL,
    start_at    DATETIME NOT NULL,
    end_at      DATETIME NOT NULL,
    created_by  INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_live_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    INDEX idx_live_start (start_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS study_days (
    user_id    INT UNSIGNED NOT NULL,
    study_date DATE NOT NULL,
    PRIMARY KEY (user_id, study_date),
    CONSTRAINT fk_sd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS point_log (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    points     INT NOT NULL,
    reason     VARCHAR(20) NOT NULL,                      -- lesson | quiz | course | daily
    ref_id     INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_point (user_id, reason, ref_id),        -- mỗi sự kiện chỉ cộng điểm 1 lần
    INDEX idx_point_time (created_at),
    CONSTRAINT fk_pl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_badges (
    user_id    INT UNSIGNED NOT NULL,
    badge_code VARCHAR(30)  NOT NULL,
    earned_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, badge_code),
    CONSTRAINT fk_ub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
SQL)));
}

function schema_ddl_v6(): array
{
    return array_filter(array_map('trim', explode(';', <<<'SQL'
CREATE TABLE IF NOT EXISTS activity_logs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    username    VARCHAR(60)  NULL,
    action      VARCHAR(30)  NOT NULL,
    description VARCHAR(500) NULL,
    ip          VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    file_path   VARCHAR(255) NULL,
    file_name   VARCHAR(255) NULL,
    INDEX idx_log_user (user_id, created_at),
    INDEX idx_log_action (action),
    INDEX idx_log_time (created_at),
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL)));
}

/** v9: số lần làm bài mặc định = 1; lớp trực tuyến có cờ gửi email */
function schema_ddl_v9(): array
{
    return [
        'ALTER TABLE quizzes MODIFY max_attempts INT NOT NULL DEFAULT 1',
    ];
}

function schema_ddl_v8(): array
{
    return ['CREATE TABLE IF NOT EXISTS settings (k VARCHAR(50) NOT NULL PRIMARY KEY, v VARCHAR(255) NOT NULL DEFAULT \'\') ENGINE=InnoDB'];
}

/* ------------------------------------------------------------------ */
/*  v10: danh sách học viên theo bài thi + chống trùng thông báo       */
/* ------------------------------------------------------------------ */

function schema_ddl_v10(): array
{
    return array_filter(array_map('trim', explode(';', <<<'SQL'
CREATE TABLE IF NOT EXISTS quiz_audience (
    quiz_id    INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    added_by   INT UNSIGNED NULL,
    added_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (quiz_id, user_id),
    INDEX idx_qaud_user (user_id),
    CONSTRAINT fk_qaud_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    CONSTRAINT fk_qaud_user FOREIGN KEY (user_id) REFERENCES users(id)   ON DELETE CASCADE
) ENGINE=InnoDB
SQL)));
}

/** v11: khảo sát do mọi người dùng tạo — đối tượng theo bộ phận / toàn công ty, nháp & phát hành */
function schema_ddl_v11(): array
{
    return array_filter(array_map('trim', explode(';', <<<'SQL'
CREATE TABLE IF NOT EXISTS survey_departments (
    survey_id     INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (survey_id, department_id),
    INDEX idx_sd_dept (department_id),
    CONSTRAINT fk_sd_survey FOREIGN KEY (survey_id)     REFERENCES surveys(id)     ON DELETE CASCADE,
    CONSTRAINT fk_sd_dept   FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
) ENGINE=InnoDB
SQL)));
}

function schema_has_column(string $table, string $column): bool
{
    return (bool) q_val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
}

function schema_has_index(string $table, string $index): bool
{
    return (bool) q_val('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1', [$table, $index]);
}

const SCHEMA_VERSION = 12;

/**
 * Tự nâng cấp CSDL cũ lên phiên bản mới nhất (chạy 1 lần, ghi lại settings.schema_version).
 * Mọi lệnh đều kiểm tra "đã có chưa" nên chạy lại nhiều lần vẫn an toàn. Cài mới bằng database/peoplehub.sql thì không cần.
 */
function schema_migrate(): void
{
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        foreach (schema_ddl_v8() as $sql) q($sql);                       // bảng settings
        if ((int) q_val("SELECT v FROM settings WHERE k = 'schema_version'") >= SCHEMA_VERSION) return;

        foreach ([...schema_ddl_v5(), ...schema_ddl_v6(), ...schema_ddl_v9(), ...schema_ddl_v10(), ...schema_ddl_v11()] as $sql) q($sql);
        if (!schema_has_column('surveys', 'scope')) {
            q("ALTER TABLE surveys ADD COLUMN scope VARCHAR(10) NOT NULL DEFAULT 'all' AFTER course_id");          // all | dept (khi không gắn khóa học)
        }
        if (!schema_has_column('surveys', 'is_published')) {
            q('ALTER TABLE surveys ADD COLUMN is_published TINYINT(1) NOT NULL DEFAULT 1 AFTER is_anonymous');      // khảo sát cũ = đã phát hành
        }
        if (!schema_has_column('surveys', 'notified_at')) {
            q('ALTER TABLE surveys ADD COLUMN notified_at DATETIME NULL AFTER is_published');
        }
        if (!schema_has_column('live_sessions', 'send_email')) {
            q('ALTER TABLE live_sessions ADD COLUMN send_email TINYINT(1) NOT NULL DEFAULT 0 AFTER end_at');
        }
        if (!schema_has_column('notifications', 'dedupe_key')) {
            q('ALTER TABLE notifications ADD COLUMN dedupe_key VARCHAR(60) NULL');
        }
        if (!schema_has_index('notifications', 'uq_notif_dedupe')) {
            q('ALTER TABLE notifications ADD UNIQUE KEY uq_notif_dedupe (user_id, dedupe_key)');
        }
        if (!schema_has_index('activity_logs', 'idx_log_login')) {
            q('ALTER TABLE activity_logs ADD INDEX idx_log_login (action, created_at, username, ip)');   // truy vấn chống dò mật khẩu
        }
        set_setting('schema_version', (string) SCHEMA_VERSION);
    } catch (Throwable $e) {
        if (defined('APP_DEBUG') && APP_DEBUG) error_log('schema_migrate: ' . $e->getMessage());
    }
}
