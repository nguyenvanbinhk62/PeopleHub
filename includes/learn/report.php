<?php
/**
 * BÁO CÁO & THỐNG KÊ — lớp dữ liệu dùng chung cho Dashboard, xuất Excel và xuất PDF.
 *
 *   report_data($courseId, $from, $to)  ->  mảng dữ liệu đã tính sẵn (KPI, bảng, dữ liệu biểu đồ)
 *
 * Phân quyền dữ liệu (tầng "sở hữu"):
 *   - Admin    : thấy mọi khóa học + thống kê người dùng / nhật ký đăng nhập toàn hệ thống
 *   - Giảng viên: chỉ thấy khóa học do mình phụ trách
 */

const REPORT_MAX_ROWS = 5000;

/** Danh sách khóa học mà user hiện tại được xem báo cáo */
function report_courses(): array
{
    if (has_role('admin')) {
        return q_all('SELECT id, title FROM courses ORDER BY title');
    }
    return q_all('SELECT id, title FROM courses WHERE teacher_id = ? ORDER BY title', [current_user_id()]);
}

/** Chuẩn hóa ngày Y-m-d từ input; sai định dạng -> null */
function report_date(?string $s): ?string
{
    $s = trim((string) $s);
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

function report_status_label(int $progress): string
{
    if ($progress >= 100) return 'Hoàn thành';
    if ($progress > 0)    return 'Đang học';
    return 'Chưa bắt đầu';
}

/** Chia mảng giá trị vào các khoảng [min,max] -> mảng số lượng */
function report_bucket(array $values, array $ranges): array
{
    $out = array_fill(0, count($ranges), 0);
    foreach ($values as $v) {
        foreach ($ranges as $i => [$lo, $hi]) {
            if ($v >= $lo && $v <= $hi) { $out[$i]++; break; }
        }
    }
    return $out;
}

/** Chuỗi N ngày gần nhất -> [labels, values] từ map 'Y-m-d' => n */
function report_series(array $map, int $days = 30): array
{
    $labels = $values = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i day"));
        $labels[] = date('d/m', strtotime($d));
        $values[] = (int) ($map[$d] ?? 0);
    }
    return [$labels, $values];
}

/**
 * @param int         $courseId 0 = tất cả khóa học trong phạm vi quyền
 * @param string|null $from     lọc theo ngày ghi danh (Y-m-d)
 * @param string|null $to
 */
function report_data(int $courseId = 0, ?string $from = null, ?string $to = null): array
{
    $isAdmin = has_role('admin');
    $allowed = report_courses();
    $allowedIds = array_map('intval', array_column($allowed, 'id'));
    if ($courseId && !in_array($courseId, $allowedIds, true)) {
        deny('Bạn không có quyền xem báo cáo của khóa học này.');
    }

    // Điều kiện phạm vi khóa học (alias bảng courses = c)
    $scope = $isAdmin ? '1=1' : 'c.teacher_id = ?';
    $scopeP = $isAdmin ? [] : [current_user_id()];
    if ($courseId) { $scope .= ' AND c.id = ?'; $scopeP[] = $courseId; }

    $from = report_date($from);
    $to   = report_date($to);
    $enrollCond = '';  $enrollP = [];
    if ($from) { $enrollCond .= ' AND e.enrolled_at >= ?'; $enrollP[] = $from . ' 00:00:00'; }
    if ($to)   { $enrollCond .= ' AND e.enrolled_at < ?';  $enrollP[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'; }
    $attCond = '';  $attP = [];
    if ($from) { $attCond .= ' AND qa.started_at >= ?'; $attP[] = $from . ' 00:00:00'; }
    if ($to)   { $attCond .= ' AND qa.started_at < ?';  $attP[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'; }

    /* ---------- Học viên (mỗi dòng = 1 lượt ghi danh) ---------- */
    $students = q_all(
        "SELECT u.id AS uid, u.full_name, u.username, u.email, c.id AS cid, c.title AS course, e.enrolled_at, e.progress,
                (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons_total,
                (SELECT COUNT(*) FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id
                  WHERE lp.user_id = u.id AND l.course_id = c.id AND lp.is_completed = 1) AS lessons_done,
                (SELECT COUNT(*) FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id
                  WHERE qa.user_id = u.id AND q.course_id = c.id AND qa.status <> 'in_progress') AS attempts,
                (SELECT ROUND(AVG(qa.score / NULLIF(q.total_score, 0) * 100), 1) FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id
                  WHERE qa.user_id = u.id AND q.course_id = c.id AND qa.status = 'graded') AS avg_pct,
                (SELECT MAX(lp.completed_at) FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id
                  WHERE lp.user_id = u.id AND l.course_id = c.id) AS last_lesson,
                (SELECT MAX(qa.finished_at) FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id
                  WHERE qa.user_id = u.id AND q.course_id = c.id) AS last_quiz
         FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id
         WHERE $scope $enrollCond ORDER BY c.title, u.full_name LIMIT " . REPORT_MAX_ROWS,
        array_merge($scopeP, $enrollP)
    );
    foreach ($students as &$s) {
        $s['progress'] = (int) $s['progress'];
        $s['last_activity'] = max((string) $s['last_lesson'], (string) $s['last_quiz']) ?: null;
        $s['status'] = report_status_label($s['progress']);
    }
    unset($s);

    /* ---------- Khóa học (tổng hợp từ dữ liệu học viên) ---------- */
    $courses = q_all(
        "SELECT c.id, c.title, c.status, c.created_at, t.full_name AS teacher_name,
                (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons,
                (SELECT COUNT(*) FROM quizzes z WHERE z.course_id = c.id) AS quizzes
         FROM courses c JOIN users t ON t.id = c.teacher_id WHERE $scope ORDER BY c.title", $scopeP
    );
    $byCourse = [];
    foreach ($students as $s) $byCourse[$s['cid']][] = $s;
    foreach ($courses as &$c) {
        $rows = $byCourse[$c['id']] ?? [];
        $n = count($rows);
        $c['students']   = $n;
        $c['avg_progress'] = $n ? round(array_sum(array_column($rows, 'progress')) / $n, 1) : 0;
        $c['completed']  = count(array_filter($rows, fn($r) => $r['progress'] >= 100));
        $c['completion_rate'] = $n ? round($c['completed'] * 100 / $n, 1) : 0;
        $scores = array_filter(array_column($rows, 'avg_pct'), fn($v) => $v !== null);
        $c['avg_score_pct'] = $scores ? round(array_sum($scores) / count($scores), 1) : null;
    }
    unset($c);

    /* ---------- Bài kiểm tra ---------- */
    $quizzes = q_all(
        "SELECT q.id, q.title, c.title AS course, q.total_score,
                COUNT(CASE WHEN qa.status <> 'in_progress' THEN 1 END) AS attempts,
                COUNT(DISTINCT CASE WHEN qa.status <> 'in_progress' THEN qa.user_id END) AS takers,
                COALESCE(SUM(qa.status = 'submitted'), 0) AS pending,
                ROUND(AVG(CASE WHEN qa.status = 'graded' THEN qa.score END), 2) AS avg_score,
                MAX(CASE WHEN qa.status = 'graded' THEN qa.score END) AS max_score,
                MIN(CASE WHEN qa.status = 'graded' THEN qa.score END) AS min_score
         FROM quizzes q JOIN courses c ON c.id = q.course_id
         LEFT JOIN quiz_attempts qa ON qa.quiz_id = q.id $attCond
         WHERE $scope GROUP BY q.id, q.title, c.title, q.total_score ORDER BY c.title, q.title",
        array_merge($attP, $scopeP)
    );
    foreach ($quizzes as &$z) {
        $tot = (float) $z['total_score'];
        $z['avg_pct'] = ($tot > 0 && $z['avg_score'] !== null) ? round($z['avg_score'] * 100 / $tot, 1) : null;
    }
    unset($z);

    $pcts = array_map('floatval', array_column(q_all(
        "SELECT qa.score / q.total_score * 100 AS pct FROM quiz_attempts qa
         JOIN quizzes q ON q.id = qa.quiz_id JOIN courses c ON c.id = q.course_id
         WHERE qa.status = 'graded' AND q.total_score > 0 AND $scope $attCond LIMIT 20000",
        array_merge($scopeP, $attP)
    ), 'pct'));

    /* ---------- Xu hướng 30 ngày ---------- */
    $enrollMap = array_column(q_all(
        "SELECT DATE(e.enrolled_at) AS d, COUNT(*) AS n FROM enrollments e JOIN courses c ON c.id = e.course_id
         WHERE $scope AND e.enrolled_at >= CURDATE() - INTERVAL 29 DAY GROUP BY DATE(e.enrolled_at)", $scopeP), 'n', 'd');
    $lessonMap = array_column(q_all(
        "SELECT DATE(lp.completed_at) AS d, COUNT(*) AS n FROM lesson_progress lp
         JOIN lessons l ON l.id = lp.lesson_id JOIN courses c ON c.id = l.course_id
         WHERE lp.is_completed = 1 AND $scope AND lp.completed_at >= CURDATE() - INTERVAL 29 DAY GROUP BY DATE(lp.completed_at)", $scopeP), 'n', 'd');
    [$trendLabels, $enrollTrend] = report_series($enrollMap);
    [, $lessonTrend] = report_series($lessonMap);

    /* ---------- KPI ---------- */
    $n = count($students);
    $done = count(array_filter($students, fn($r) => $r['progress'] >= 100));
    $started = count(array_filter($students, fn($r) => $r['progress'] > 0 && $r['progress'] < 100));
    $scoreVals = array_filter(array_column($students, 'avg_pct'), fn($v) => $v !== null);
    $kpi = [
        'courses'     => count($courses),
        'students'    => count(array_unique(array_column($students, 'uid'))),
        'enrollments' => $n,
        'avg_progress'=> $n ? round(array_sum(array_column($students, 'progress')) / $n, 1) : 0,
        'completed'   => $done,
        'completion_rate' => $n ? round($done * 100 / $n, 1) : 0,
        'attempts'    => array_sum(array_map(fn($z) => (int) $z['attempts'], $quizzes)),
        'avg_score_pct' => $scoreVals ? round(array_sum($scoreVals) / count($scoreVals), 1) : null,
        'pending_grade' => array_sum(array_map(fn($z) => (int) $z['pending'], $quizzes)),
    ];

    $data = [
        'generated_at' => date('d/m/Y H:i'),
        'generated_by' => $_SESSION['name'] ?? '',
        'role'         => user_role(),
        'is_admin'     => $isAdmin,
        'courseId'     => $courseId,
        'scope_label'  => $courseId ? (string) (array_column($allowed, 'title', 'id')[$courseId] ?? '') : ($isAdmin ? 'Tất cả khóa học' : 'Tất cả khóa học của tôi'),
        'from' => $from, 'to' => $to,
        'period_label' => ($from || $to) ? 'Ghi danh ' . ($from ? 'từ ' . date('d/m/Y', strtotime($from)) : '') . ($from && $to ? ' ' : '') . ($to ? 'đến ' . date('d/m/Y', strtotime($to)) : '') : 'Toàn bộ thời gian',
        'kpi' => $kpi,
        'status_counts' => ['Hoàn thành' => $done, 'Đang học' => $started, 'Chưa bắt đầu' => $n - $done - $started],
        'progress_labels' => ['0%', '1–25%', '26–50%', '51–75%', '76–99%', '100%'],
        'progress_buckets' => report_bucket(array_column($students, 'progress'), [[0, 0], [1, 25], [26, 50], [51, 75], [76, 99], [100, 100]]),
        'score_labels' => ['0–20', '20–40', '40–60', '60–80', '80–100'],
        'score_buckets' => report_bucket($pcts, [[0, 19.999], [20, 39.999], [40, 59.999], [60, 79.999], [80, 100]]),
        'trend_labels' => $trendLabels, 'enroll_trend' => $enrollTrend, 'lesson_trend' => $lessonTrend,
        'courses' => $courses, 'students' => $students, 'quizzes' => $quizzes,
        'truncated' => count($students) >= REPORT_MAX_ROWS,
    ];

    /* ---------- Phần riêng của quản trị viên (toàn hệ thống) ---------- */
    if ($isAdmin && !$courseId) {
        $data['roles'] = q_all('SELECT role, COUNT(*) AS n FROM users GROUP BY role');
        $data['users'] = q_all('SELECT id, username, full_name, email, role, status, created_at, last_seen FROM users ORDER BY id LIMIT ' . REPORT_MAX_ROWS);
        $data['teachers'] = q_all(
            "SELECT t.id, t.full_name, t.email,
                    COUNT(DISTINCT c.id) AS courses, COUNT(e.id) AS students, ROUND(AVG(e.progress), 1) AS avg_progress
             FROM users t LEFT JOIN courses c ON c.teacher_id = t.id LEFT JOIN enrollments e ON e.course_id = c.id
             WHERE t.role IN ('teacher', 'admin') GROUP BY t.id, t.full_name, t.email HAVING courses > 0 ORDER BY students DESC");
        try {
            $loginMap = array_column(q_all(
                "SELECT DATE(created_at) AS d, COUNT(*) AS n FROM activity_logs WHERE action = 'login' AND created_at >= CURDATE() - INTERVAL 29 DAY GROUP BY DATE(created_at)"), 'n', 'd');
            [, $data['login_trend']] = report_series($loginMap);
        } catch (Throwable $e) { $data['login_trend'] = array_fill(0, 30, 0); }
    }
    return $data;
}

/**
 * Dựng workbook Excel từ dữ liệu báo cáo (mỗi mục = 1 sheet).
 */
function report_build_xlsx(array $d): XlsxWriter
{
    $x = new XlsxWriter();
    $k = $d['kpi'];
    $notes = ['Phạm vi: ' . $d['scope_label'], 'Thời gian: ' . $d['period_label'], 'Xuất bởi: ' . $d['generated_by'] . ' (' . role_label($d['role']) . ') lúc ' . $d['generated_at']];

    // 1. Tổng quan
    $total = max(1, count($d['students']));
    $dist = [];
    foreach ($d['progress_labels'] as $i => $lb) $dist[] = [$lb, $d['progress_buckets'][$i], round($d['progress_buckets'][$i] * 100 / $total, 1)];
    $x->addSheet('Tổng quan', ['Khoảng tiến độ', 'Số lượt ghi danh', 'Tỷ lệ (%)'], $dist, [
        'title' => 'BÁO CÁO & THỐNG KÊ HỌC TẬP', 'notes' => $notes, 'widths' => [34, 20, 16],
        'formats' => ['text', 'int', 'dec'],
        'kv' => [
            ['Số khóa học', $k['courses']], ['Số học viên', $k['students']], ['Lượt ghi danh', $k['enrollments']],
            ['Tiến độ trung bình (%)', (float) $k['avg_progress']], ['Số lượt hoàn thành khóa', $k['completed']],
            ['Tỷ lệ hoàn thành (%)', (float) $k['completion_rate']], ['Bài kiểm tra đã nộp', $k['attempts']],
            ['Điểm TB (% tổng điểm)', $k['avg_score_pct'] === null ? 'Chưa có' : (float) $k['avg_score_pct']],
            ['Bài tự luận chờ chấm', $k['pending_grade']],
        ],
    ]);

    // 2. Khóa học
    $rows = array_map(fn($c) => [$c['title'], $c['teacher_name'], $c['status'] === 'published' ? 'Đã xuất bản' : 'Nháp', (int) $c['lessons'], (int) $c['quizzes'],
        (int) $c['students'], (float) $c['avg_progress'], (int) $c['completed'], (float) $c['completion_rate'], $c['avg_score_pct'] === null ? null : (float) $c['avg_score_pct']], $d['courses']);
    $x->addSheet('Khóa học', ['Khóa học', 'Giảng viên', 'Trạng thái', 'Số bài học', 'Số bài KT', 'Học viên', 'Tiến độ TB (%)', 'Hoàn thành', 'Tỷ lệ HT (%)', 'Điểm TB (%)'], $rows, [
        'title' => 'THỐNG KÊ THEO KHÓA HỌC', 'notes' => $notes, 'widths' => [38, 24],
        'formats' => ['text', 'text', 'text', 'int', 'int', 'int', 'dec', 'int', 'dec', 'dec'],
    ]);

    // 3. Học viên
    $rows = array_map(fn($s) => [$s['full_name'], $s['username'], $s['email'], $s['course'], date('d/m/Y', strtotime($s['enrolled_at'])), (int) $s['progress'],
        (int) $s['lessons_done'] . '/' . (int) $s['lessons_total'], (int) $s['attempts'], $s['avg_pct'] === null ? null : (float) $s['avg_pct'], $s['status'],
        $s['last_activity'] ? date('d/m/Y H:i', strtotime($s['last_activity'])) : ''], $d['students']);
    $x->addSheet('Học viên', ['Họ tên', 'Tên đăng nhập', 'Email', 'Khóa học', 'Ngày ghi danh', 'Tiến độ (%)', 'Bài học xong', 'Lượt làm bài KT', 'Điểm TB (%)', 'Trạng thái', 'Hoạt động gần nhất'], $rows, [
        'title' => 'CHI TIẾT HỌC VIÊN', 'notes' => $notes, 'widths' => [26, 16, 30, 34],
        'formats' => ['text', 'text', 'text', 'text', 'text', 'pct', 'text', 'int', 'dec', 'text', 'text'],
    ]);

    // 4. Bài kiểm tra
    $rows = array_map(fn($z) => [$z['title'], $z['course'], (float) $z['total_score'], (int) $z['attempts'], (int) $z['takers'], (int) $z['pending'],
        $z['avg_score'] === null ? null : (float) $z['avg_score'], $z['max_score'] === null ? null : (float) $z['max_score'], $z['min_score'] === null ? null : (float) $z['min_score'],
        $z['avg_pct'] === null ? null : (float) $z['avg_pct']], $d['quizzes']);
    $x->addSheet('Bài kiểm tra', ['Bài kiểm tra', 'Khóa học', 'Tổng điểm', 'Lượt nộp', 'Số HV làm', 'Chờ chấm', 'Điểm TB', 'Cao nhất', 'Thấp nhất', 'Điểm TB (%)'], $rows, [
        'title' => 'THỐNG KÊ BÀI KIỂM TRA', 'notes' => $notes, 'widths' => [34, 34],
        'formats' => ['text', 'text', 'dec', 'int', 'int', 'int', 'dec', 'dec', 'dec', 'dec'],
    ]);

    // 5-6. Quản trị: giảng viên + người dùng
    if (isset($d['teachers'])) {
        $rows = array_map(fn($t) => [$t['full_name'], $t['email'], (int) $t['courses'], (int) $t['students'], $t['avg_progress'] === null ? null : (float) $t['avg_progress']], $d['teachers']);
        $x->addSheet('Giảng viên', ['Giảng viên', 'Email', 'Số khóa học', 'Lượt ghi danh', 'Tiến độ TB (%)'], $rows, [
            'title' => 'THỐNG KÊ GIẢNG VIÊN', 'notes' => $notes, 'widths' => [28, 32], 'formats' => ['text', 'text', 'int', 'int', 'dec']]);
        $rows = array_map(fn($u) => [$u['id'], $u['username'], $u['full_name'], $u['email'], role_label($u['role']), $u['status'] === 'active' ? 'Hoạt động' : 'Bị khóa',
            date('d/m/Y H:i', strtotime($u['created_at'])), $u['last_seen'] ? date('d/m/Y H:i', strtotime($u['last_seen'])) : ''], $d['users']);
        $x->addSheet('Người dùng', ['ID', 'Tên đăng nhập', 'Họ tên', 'Email', 'Vai trò', 'Trạng thái', 'Ngày tạo', 'Online gần nhất'], $rows, [
            'title' => 'DANH SÁCH NGƯỜI DÙNG', 'notes' => $notes, 'widths' => [8, 18, 26, 32], 'formats' => ['int', 'text', 'text', 'text', 'text', 'text', 'text', 'text']]);
    }
    return $x;
}
