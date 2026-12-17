<?php
/**
 * THÀNH TÍCH & NHẮC NHỞ
 *  - Điểm (XP), huy hiệu, chuỗi ngày học (streak), bảng xếp hạng
 *  - Chứng chỉ hoàn thành khóa học (mã xác thực)
 *  - Nhắc nhở tự động: hạn nộp bài, lớp trực tuyến sắp diễn ra, sắp mất chuỗi ngày học
 * Muốn đổi cách tính điểm / thêm huy hiệu: sửa 2 hằng số ngay bên dưới.
 */

const POINTS = [
    'lesson'   => 10,    // mỗi bài học hoàn thành
    'daily'    => 5,     // thưởng học trong ngày (1 lần / ngày)
    'quiz_max' => 50,    // bài kiểm tra: điểm thưởng = 50 × (điểm đạt / tổng điểm)
    'course'   => 100,   // hoàn thành cả khóa học
];

/** mã huy hiệu => [tên, mô tả, biểu tượng, màu] */
const BADGES = [
    'first_lesson'  => ['Bước chân đầu tiên', 'Hoàn thành bài học đầu tiên',        'bi-flag-fill',       '#20c997'],
    'lessons_10'    => ['Chăm chỉ',           'Hoàn thành 10 bài học',              'bi-journal-check',   '#0d6efd'],
    'lessons_50'    => ['Học giả',            'Hoàn thành 50 bài học',              'bi-book-half',       '#6f42c1'],
    'first_quiz'    => ['Thử sức',            'Làm bài kiểm tra đầu tiên',          'bi-pencil-square',   '#fd7e14'],
    'perfect_quiz'  => ['Điểm tuyệt đối',     'Đạt điểm tối đa một bài kiểm tra',   'bi-bullseye',        '#dc3545'],
    'first_course'  => ['Về đích',            'Hoàn thành khóa học đầu tiên',       'bi-trophy-fill',     '#ffc107'],
    'courses_3'     => ['Chinh phục',         'Hoàn thành 3 khóa học',              'bi-mortarboard-fill','#198754'],
    'streak_3'      => ['Khởi động',          'Học 3 ngày liên tiếp',               'bi-fire',            '#fd7e14'],
    'streak_7'      => ['Bền bỉ',             'Học 7 ngày liên tiếp',               'bi-lightning-fill',  '#e83e8c'],
    'streak_30'     => ['Kiên trì',           'Học 30 ngày liên tiếp',              'bi-gem',             '#0dcaf0'],
    'points_500'    => ['Chuyên gia',         'Đạt 500 điểm tích lũy',              'bi-stars',           '#6610f2'],
];

/* ============================ ĐIỂM ============================ */

/** Cộng điểm — mỗi (user, lý do, mốc) chỉ cộng 1 lần. Trả true nếu vừa cộng mới. */
function award_points(int $uid, int $pts, string $reason, int $ref = 0): bool
{
    if ($pts <= 0) return false;
    return q('INSERT IGNORE INTO point_log (user_id, points, reason, ref_id) VALUES (?,?,?,?)', [$uid, $pts, $reason, $ref])->rowCount() > 0;
}

function total_points(int $uid): int
{
    return (int) q_val('SELECT COALESCE(SUM(points),0) FROM point_log WHERE user_id = ?', [$uid]);
}

/* ======================= CHUỖI NGÀY HỌC ======================= */

/** Ghi nhận hôm nay có học (xem bài / hoàn thành bài / làm quiz) */
function record_study(int $uid): void
{
    $today = date('Y-m-d');
    if (q('INSERT IGNORE INTO study_days (user_id, study_date) VALUES (?, ?)', [$uid, $today])->rowCount() > 0) {
        award_points($uid, POINTS['daily'], 'daily', (int) date('Ymd'));
    }
}

/** ['current' => chuỗi hiện tại, 'best' => dài nhất, 'today' => hôm nay đã học chưa] */
function streak_info(int $uid): array
{
    $days = array_column(q_all('SELECT study_date FROM study_days WHERE user_id = ? ORDER BY study_date DESC LIMIT 800', [$uid]), 'study_date');
    $set = array_flip($days);
    $today = date('Y-m-d');
    $d = isset($set[$today]) ? $today : (isset($set[date('Y-m-d', strtotime('-1 day'))]) ? date('Y-m-d', strtotime('-1 day')) : null);
    $cur = 0;
    while ($d && isset($set[$d])) { $cur++; $d = date('Y-m-d', strtotime($d . ' -1 day')); }
    $best = 0; $run = 0; $prev = null;
    foreach (array_reverse($days) as $x) {
        $run = ($prev && (int) round((strtotime($x) - strtotime($prev)) / 86400) === 1) ? $run + 1 : 1;
        $best = max($best, $run); $prev = $x;
    }
    return ['current' => $cur, 'best' => max($best, $cur), 'today' => isset($set[$today])];
}

/* ========================== HUY HIỆU ========================== */

function user_badge_codes(int $uid): array
{
    return array_column(q_all('SELECT badge_code, earned_at FROM user_badges WHERE user_id = ?', [$uid]), 'earned_at', 'badge_code');
}

/** Kiểm tra & trao các huy hiệu mới đạt; trả về danh sách mã vừa nhận */
function award_badges(int $uid): array
{
    $lessons = (int) q_val('SELECT COUNT(*) FROM lesson_progress WHERE user_id = ? AND is_completed = 1', [$uid]);
    $courses = (int) q_val('SELECT COUNT(*) FROM certificates WHERE user_id = ?', [$uid]);
    $quizzes = (int) q_val("SELECT COUNT(*) FROM quiz_attempts WHERE user_id = ? AND status <> 'in_progress'", [$uid]);
    $perfect = (int) q_val("SELECT COUNT(*) FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id
                            WHERE qa.user_id = ? AND qa.status = 'graded' AND q.total_score > 0 AND qa.score >= q.total_score", [$uid]);
    $best = streak_info($uid)['best'];
    $pts = total_points($uid);
    $ok = [
        'first_lesson' => $lessons >= 1, 'lessons_10' => $lessons >= 10, 'lessons_50' => $lessons >= 50,
        'first_quiz' => $quizzes >= 1, 'perfect_quiz' => $perfect >= 1,
        'first_course' => $courses >= 1, 'courses_3' => $courses >= 3,
        'streak_3' => $best >= 3, 'streak_7' => $best >= 7, 'streak_30' => $best >= 30,
        'points_500' => $pts >= 500,
    ];
    $new = [];
    foreach ($ok as $code => $reached) {
        if ($reached && q('INSERT IGNORE INTO user_badges (user_id, badge_code) VALUES (?, ?)', [$uid, $code])->rowCount() > 0) {
            $new[] = $code;
            notify($uid, 'Bạn vừa nhận huy hiệu «' . BADGES[$code][0] . '» — ' . BADGES[$code][1], url('learn/achievements.php'), 'badge', 'badge:' . $code);
        }
    }
    return $new;
}

/* ========================= CHỨNG CHỈ ========================== */

function get_certificate(int $uid, int $courseId): ?array
{
    return q_one('SELECT * FROM certificates WHERE user_id = ? AND course_id = ?', [$uid, $courseId]);
}

/** Cấp chứng chỉ (nếu chưa có). Mã dạng EL-A1B2C3-D4E5F6 */
function issue_certificate(int $uid, int $courseId): ?array
{
    if ($c = get_certificate($uid, $courseId)) return $c;
    for ($i = 0; $i < 5; $i++) {
        $code = 'EL-' . strtoupper(bin2hex(random_bytes(3))) . '-' . strtoupper(bin2hex(random_bytes(3)));
        q('INSERT IGNORE INTO certificates (user_id, course_id, code, issued_at) VALUES (?,?,?,?)', [$uid, $courseId, $code, date('Y-m-d H:i:s')]);
        if ($c = get_certificate($uid, $courseId)) return $c;
    }
    return null;
}

/** Học viên đã hoàn thành 100% bài học chưa? */
function course_completed(int $uid, int $courseId): bool
{
    $total = (int) q_val('SELECT COUNT(*) FROM lessons WHERE course_id = ?', [$courseId]);
    return $total > 0 && (int) q_val('SELECT progress FROM enrollments WHERE user_id = ? AND course_id = ?', [$uid, $courseId]) >= 100;
}

/** Nếu vừa hoàn thành khóa: cấp chứng chỉ + cộng điểm + thông báo. Trả true nếu là lần đầu hoàn thành. */
function check_course_completion(int $uid, int $courseId): bool
{
    if (!course_completed($uid, $courseId) || get_certificate($uid, $courseId)) return false;
    $cert = issue_certificate($uid, $courseId);
    if (!$cert) return false;
    $course = q_one('SELECT title, teacher_id FROM courses WHERE id = ?', [$courseId]);
    award_points($uid, POINTS['course'], 'course', $courseId);
    notify($uid, 'Chúc mừng! Bạn đã hoàn thành khóa học "' . $course['title'] . '" — chứng chỉ của bạn đã sẵn sàng (mã ' . $cert['code'] . ')',
           url('learn/certificate.php?id=' . $cert['id']), 'course', 'course-done:' . $courseId);
    $name = q_val('SELECT full_name FROM users WHERE id = ?', [$uid]);
    notify((int) $course['teacher_id'], $name . ' đã hoàn thành khóa học "' . $course['title'] . '"', url('learn/teacher/students.php?course_id=' . $courseId), 'course', 'course-done:' . $courseId . ':' . $uid);
    return true;
}

/* ======================== SỰ KIỆN HỌC TẬP ===================== */

/** Gọi sau khi học viên hoàn thành 1 bài học (đã cập nhật tiến độ) */
function on_lesson_completed(int $uid, int $lessonId, int $courseId): array
{
    record_study($uid);
    award_points($uid, POINTS['lesson'], 'lesson', $lessonId);
    $courseDone = check_course_completion($uid, $courseId);
    return ['course_done' => $courseDone, 'new_badges' => award_badges($uid), 'streak' => streak_info($uid)['current']];
}

/** Gọi khi một lượt làm bài đã có điểm cuối cùng (tự chấm xong hoặc GV chấm xong tự luận) */
function on_quiz_done(int $uid, int $attemptId): void
{
    $a = q_one("SELECT qa.score, qa.status, q.total_score FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.id = ? AND qa.user_id = ?", [$attemptId, $uid]);
    if (!$a || $a['status'] !== 'graded' || $a['score'] === null) return;
    record_study($uid);
    if ((float) $a['total_score'] > 0) {
        award_points($uid, (int) round(POINTS['quiz_max'] * min(1, (float) $a['score'] / (float) $a['total_score'])), 'quiz', $attemptId);
    }
    award_badges($uid);
}

/* ======================= BẢNG XẾP HẠNG ======================== */

function period_sql(string $period): string
{
    return [
        'week'  => 'AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)',
        'month' => "AND p.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
    ][$period] ?? '';
}

function leaderboard(string $period = 'all', int $limit = 20): array
{
    $rows = q_all("SELECT u.id, u.full_name, u.avatar, SUM(p.points) AS pts,
                          (SELECT COUNT(*) FROM user_badges b WHERE b.user_id = u.id) AS badges
                   FROM point_log p JOIN users u ON u.id = p.user_id
                   WHERE u.role IN ('student','employee') AND u.status = 'active' " . period_sql($period) . "
                   GROUP BY u.id, u.full_name, u.avatar ORDER BY pts DESC, u.id LIMIT " . (int) $limit);
    foreach ($rows as $i => &$r) { $r['rank'] = $i + 1; $r['pts'] = (int) $r['pts']; $r['streak'] = streak_info((int) $r['id'])['current']; }
    return $rows;
}

/** Hạng của 1 người (null nếu chưa có điểm trong kỳ) */
function my_rank(int $uid, string $period = 'all'): ?array
{
    $pts = (int) q_val('SELECT COALESCE(SUM(p.points),0) FROM point_log p WHERE p.user_id = ? ' . period_sql($period), [$uid]);
    if ($pts <= 0) return null;
    $ahead = (int) q_val("SELECT COUNT(*) FROM (SELECT p.user_id FROM point_log p JOIN users u ON u.id = p.user_id
                          WHERE u.role IN ('student','employee') AND u.status = 'active' " . period_sql($period) . " GROUP BY p.user_id HAVING SUM(p.points) > ?) t", [$pts]);
    return ['rank' => $ahead + 1, 'pts' => $pts];
}

/* ========================= NHẮC NHỞ =========================== */

/**
 * Tạo nhắc nhở cho 1 người dùng. Không cần cron: được gọi khi người dùng đang online (tối đa 5 phút / lần).
 * Mỗi nhắc nhở có khóa chống trùng nên không bao giờ bị gửi lặp lại.
 */
function generate_reminders(int $uid, bool $force = false): void
{
    if (!$force && !empty($_SESSION['rem_at']) && time() - $_SESSION['rem_at'] < 300) return;
    $_SESSION['rem_at'] = time();
    $now = time(); $nowS = date('Y-m-d H:i:s', $now);
    $in = fn(int $sec) => date('Y-m-d H:i:s', $now + $sec);
    $left = function (int $ts) use ($now): string {
        $m = max(1, (int) ceil(($ts - $now) / 60));
        return $m < 60 ? "$m phút" : ($m < 1440 ? ceil($m / 60) . ' giờ' : ceil($m / 1440) . ' ngày');
    };
    $role = user_role();

    if (is_learner()) {
        // 1) Bài kiểm tra có hạn nộp mà chưa làm
        foreach (q_all("SELECT q.id, q.title, q.due_at, c.title AS ct FROM quizzes q JOIN courses c ON c.id = q.course_id
                        JOIN enrollments e ON e.course_id = q.course_id AND e.user_id = ?
                        WHERE q.due_at IS NOT NULL AND q.due_at BETWEEN ? AND ?
                          AND NOT EXISTS (SELECT 1 FROM quiz_attempts a WHERE a.quiz_id = q.id AND a.user_id = ? AND a.status <> 'in_progress')
                          AND (NOT EXISTS (SELECT 1 FROM quiz_audience x WHERE x.quiz_id = q.id) OR EXISTS (SELECT 1 FROM quiz_audience y WHERE y.quiz_id = q.id AND y.user_id = ?))",
                       [$uid, $nowS, $in(172800), $uid, $uid]) as $r) {
            $due = strtotime($r['due_at']); $h = ($due - $now) / 3600;
            $stage = $h <= 3 ? '3h' : ($h <= 24 ? '24h' : '48h');
            notify($uid, ($stage === '3h' ? 'Sắp hết hạn! ' : 'Nhắc nhở: ') . 'bài "' . $r['title'] . '" (' . $r['ct'] . ') hạn nộp ' . date('H:i d/m', $due) . ' — còn ' . $left($due),
                   url('learn/quiz/take.php?id=' . $r['id']), 'reminder', "quiz{$r['id']}:$stage");
        }
        // 2) Bài đã quá hạn mà chưa làm (trong 3 ngày gần đây)
        foreach (q_all("SELECT q.id, q.title, q.due_at, c.title AS ct FROM quizzes q JOIN courses c ON c.id = q.course_id
                        JOIN enrollments e ON e.course_id = q.course_id AND e.user_id = ?
                        WHERE q.due_at IS NOT NULL AND q.due_at BETWEEN ? AND ?
                          AND NOT EXISTS (SELECT 1 FROM quiz_attempts a WHERE a.quiz_id = q.id AND a.user_id = ? AND a.status <> 'in_progress')
                          AND (NOT EXISTS (SELECT 1 FROM quiz_audience x WHERE x.quiz_id = q.id) OR EXISTS (SELECT 1 FROM quiz_audience y WHERE y.quiz_id = q.id AND y.user_id = ?))",
                       [$uid, date('Y-m-d H:i:s', $now - 259200), $nowS, $uid, $uid]) as $r) {
            notify($uid, 'Đã quá hạn: bài "' . $r['title'] . '" (' . $r['ct'] . ') hết hạn lúc ' . date('H:i d/m', strtotime($r['due_at'])),
                   url('learn/schedule.php'), 'reminder', "quiz{$r['id']}:late");
        }
        // 3) Khảo sát sắp đóng mà chưa trả lời
        [$audSql, $audP] = survey_answerable_sql($uid, 's');
        foreach (q_all("SELECT s.id, s.title, s.end_date FROM surveys s
                        WHERE s.end_date BETWEEN ? AND ? AND $audSql
                          AND NOT EXISTS (SELECT 1 FROM survey_responses r WHERE r.survey_id = s.id AND r.user_id = ?)",
                       array_merge([$nowS, $in(86400)], $audP, [$uid])) as $r) {
            notify($uid, 'Nhắc nhở: khảo sát "' . $r['title'] . '" đóng lúc ' . date('H:i d/m', strtotime($r['end_date'])) . ' — còn ' . $left(strtotime($r['end_date'])),
                   url('learn/survey/take.php?id=' . $r['id']), 'reminder', "survey{$r['id']}:24h");
        }
        // 4) Sắp mất chuỗi ngày học
        $st = streak_info($uid);
        if ($st['current'] >= 2 && !$st['today'] && (int) date('G') >= 18) {
            notify($uid, '🔥 Chuỗi ' . $st['current'] . ' ngày học của bạn sắp bị ngắt! Học một bài hôm nay để giữ chuỗi.', url('learn/student/index.php'), 'reminder', 'streak:' . date('Ymd'));
        }
    }

    // 5) Lớp trực tuyến sắp diễn ra (học viên đã ghi danh + giảng viên của khóa)
    $mine = is_learner()
        ? 'c.id IN (SELECT course_id FROM enrollments WHERE user_id = ?)'
        : ($role === 'admin' ? '1 = ? ' : 'c.teacher_id = ?');
    foreach (q_all("SELECT l.id, l.title, l.start_at, c.title AS ct FROM live_sessions l JOIN courses c ON c.id = l.course_id
                    WHERE l.start_at BETWEEN ? AND ? AND $mine", [$nowS, $in(86400), $role === 'admin' ? 1 : $uid]) as $r) {
        $start = strtotime($r['start_at']);
        $stage = ($start - $now) <= 1800 ? '30m' : '24h';
        notify($uid, ($stage === '30m' ? 'Sắp bắt đầu: ' : 'Nhắc lịch: ') . 'lớp trực tuyến "' . $r['title'] . '" (' . $r['ct'] . ') lúc ' . date('H:i d/m', $start) . ' — còn ' . $left($start),
               url('learn/schedule.php?session=' . $r['id']), 'live', "live{$r['id']}:$stage");
    }
}
