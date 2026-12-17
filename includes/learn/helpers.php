<?php
/**
 * HÀM DÙNG CHUNG CỦA MODULE HỌC TẬP (E-Learning)
 *
 * File này bổ sung các hàm mà code học tập gọi nhưng trước đây chưa được định nghĩa
 * (nguyên nhân lỗi "Call to undefined function upcoming_events()" ...). Được nạp từ includes/init.php.
 *
 *  - Lỗi / phân quyền : deny()
 *  - Người học        : is_learner(), is_enrolled(), add_to_course_chat()
 *  - Đối tượng học    : audience_*()  (danh sách nhân viên được xem khóa học / bài thi)
 *  - Bài thi          : quiz_max_attempts(), quiz_attempts_done(), update_quiz_total()
 *  - Khóa học         : update_course_progress(), youtube_embed(), clean_html(), upload_file()
 *  - Lịch học         : LIVE_PLATFORMS, detect_platform(), live_join_url(), upcoming_events(), event_html()
 */

const LIVE_PLATFORMS = [
    'meet'     => ['Google Meet', 'bi-camera-video-fill', 'success'],
    'zoom'     => ['Zoom', 'bi-camera-video-fill', 'primary'],
    'teams'    => ['Microsoft Teams', 'bi-microsoft-teams', 'indigo'],
    'internal' => ['Phòng họp nội bộ (Chat lớp)', 'bi-building', 'info'],
    'other'    => ['Khác', 'bi-link-45deg', 'secondary'],
];

/* ------------------------------------------------------------------ */
/*  LỖI / TỪ CHỐI TRUY CẬP                                             */
/* ------------------------------------------------------------------ */

/**
 * Dừng trang và hiện thông báo lỗi (AJAX thì trả JSON).
 * Thông báo bắt đầu bằng "Không tìm thấy" -> mã 404, còn lại 403.
 */
function deny(string $message = 'Bạn không có quyền truy cập trang này.', ?int $code = null): void
{
    $code ??= stripos($message, 'Không tìm thấy') === 0 ? 404 : 403;
    if (function_exists('is_ajax') && is_ajax()) {
        json_response(['ok' => false, 'error' => $message], $code);
    }
    http_response_code($code);
    $pageTitle = $code === 404 ? 'Không tìm thấy' : 'Không có quyền truy cập';
    $back = is_logged_in() ? url('dashboard.php') : url('auth/login.php');
    require BASE_PATH . '/includes/header.php';
    echo '<div class="row justify-content-center"><div class="col-lg-6"><div class="card shadow-sm"><div class="card-body text-center p-5">'
       . '<div class="display-4 text-' . ($code === 404 ? 'secondary' : 'danger') . '"><i class="bi ' . ($code === 404 ? 'bi-search' : 'bi-shield-lock') . '"></i></div>'
       . '<h4 class="mt-3">' . e($pageTitle) . '</h4><p class="text-muted">' . e($message) . '</p>'
       . '<a class="btn btn-primary" href="javascript:history.back()">&larr; Quay lại</a> '
       . '<a class="btn btn-outline-secondary" href="' . e($back) . '">Về trang chủ</a>'
       . '</div></div></div></div>';
    require BASE_PATH . '/includes/footer.php';
    exit;
}

/* ------------------------------------------------------------------ */
/*  NGƯỜI HỌC & GHI DANH                                               */
/* ------------------------------------------------------------------ */

/** Người dùng có phải "người học" thuần (nhân viên / học viên) — khác giảng viên, nhân sự, quản trị */
function is_learner(): bool
{
    return has_role('student', 'employee');
}

/** Người dùng (mặc định: người đang đăng nhập) đã được thêm vào khóa học chưa */
function is_enrolled(int $courseId, ?int $userId = null): bool
{
    $userId ??= current_user_id();
    if ($userId <= 0 || $courseId <= 0) return false;
    return (bool) q_val('SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ?', [$userId, $courseId]);
}

/** Đảm bảo phòng chat của khóa học tồn tại và người dùng là thành viên */
function add_to_course_chat(int $courseId, int $userId): void
{
    $roomId = q_val("SELECT id FROM chat_rooms WHERE course_id = ? AND type = 'course'", [$courseId]);
    if (!$roomId) {
        $c = q_one('SELECT title, teacher_id FROM courses WHERE id = ?', [$courseId]);
        if (!$c) return;
        q("INSERT IGNORE INTO chat_rooms (name, type, course_id, created_by) VALUES (?, 'course', ?, ?)",
          [mb_substr('Lớp: ' . $c['title'], 0, 150), $courseId, (int) $c['teacher_id']]);
        $roomId = q_val("SELECT id FROM chat_rooms WHERE course_id = ? AND type = 'course'", [$courseId]);
        if (!$roomId) return;
        q('INSERT IGNORE INTO chat_members (room_id, user_id) VALUES (?, ?)', [$roomId, (int) $c['teacher_id']]);
    }
    q('INSERT IGNORE INTO chat_members (room_id, user_id) VALUES (?, ?)', [$roomId, $userId]);
}

/* ------------------------------------------------------------------ */
/*  ĐỐI TƯỢNG HỌC: DANH SÁCH NHÂN VIÊN ĐƯỢC XEM KHÓA HỌC / BÀI THI      */
/* ------------------------------------------------------------------ */
/*
 *  - Khóa học: người học chỉ thấy khóa mình có trong danh sách (bảng enrollments).
 *  - Bài thi : mặc định mọi người trong khóa đều thấy. Khi giảng viên import danh sách riêng cho bài thi
 *              (bảng quiz_audience) thì CHỈ những người trong danh sách đó thấy và làm được bài.
 */

/** Bài thi có danh sách đối tượng riêng không */
function quiz_has_audience(int $quizId): bool
{
    return (bool) q_val('SELECT 1 FROM quiz_audience WHERE quiz_id = ? LIMIT 1', [$quizId]);
}

/** Người dùng có được thấy / làm bài thi này không (đã tính cả quyền quản lý khóa học) */
function quiz_visible_to(array $quiz, ?int $userId = null): bool
{
    $userId ??= current_user_id();
    $course = q_one('SELECT id, teacher_id FROM courses WHERE id = ?', [(int) $quiz['course_id']]);
    if (!$course) return false;
    if ($userId === current_user_id() && can_manage_course($course)) return true;
    if (!is_enrolled((int) $course['id'], $userId)) return false;
    if (!quiz_has_audience((int) $quiz['id'])) return true;
    return (bool) q_val('SELECT 1 FROM quiz_audience WHERE quiz_id = ? AND user_id = ?', [(int) $quiz['id'], $userId]);
}

/** Điều kiện SQL lọc bài thi mà người dùng được thấy. $alias = bí danh bảng quizzes. Trả về [sql, params] */
function quiz_audience_sql(string $alias, int $userId): array
{
    return ["(NOT EXISTS (SELECT 1 FROM quiz_audience qa_x WHERE qa_x.quiz_id = $alias.id)
             OR EXISTS (SELECT 1 FROM quiz_audience qa_y WHERE qa_y.quiz_id = $alias.id AND qa_y.user_id = ?))", [$userId]];
}

/* ------------------------------------------------------------------ */
/*  BÀI THI                                                            */
/* ------------------------------------------------------------------ */

/** Số lần được làm bài (mặc định 1 = chỉ làm 1 lần) */
function quiz_max_attempts(array $quiz): int
{
    return max(1, (int) ($quiz['max_attempts'] ?? 1));
}

/** Số lượt đã nộp của người dùng (không tính lượt đang làm dở) */
function quiz_attempts_done(int $quizId, ?int $userId = null): int
{
    $userId ??= current_user_id();
    return (int) q_val("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = ? AND user_id = ? AND status <> 'in_progress'", [$quizId, $userId]);
}

/** Cập nhật tổng điểm của bài thi = tổng điểm các câu hỏi */
function update_quiz_total(int $quizId): void
{
    q('UPDATE quizzes SET total_score = (SELECT COALESCE(SUM(score), 0) FROM questions WHERE quiz_id = ?) WHERE id = ?', [$quizId, $quizId]);
}

/* ------------------------------------------------------------------ */
/*  KHÓA HỌC & BÀI HỌC                                                 */
/* ------------------------------------------------------------------ */

/** Tính lại % tiến độ của 1 người trong 1 khóa; trả về % mới */
function update_course_progress(int $userId, int $courseId): int
{
    $total = (int) q_val('SELECT COUNT(*) FROM lessons WHERE course_id = ?', [$courseId]);
    $done  = (int) q_val('SELECT COUNT(*) FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id
                          WHERE lp.user_id = ? AND l.course_id = ? AND lp.is_completed = 1', [$userId, $courseId]);
    $pct = $total > 0 ? (int) min(100, round($done * 100 / $total)) : 0;
    q('UPDATE enrollments SET progress = ? WHERE user_id = ? AND course_id = ?', [$pct, $userId, $courseId]);
    return $pct;
}

/** Link YouTube (watch / youtu.be / shorts / embed) -> link nhúng; không phải YouTube -> null */
function youtube_embed(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return 'https://www.youtube.com/embed/' . $m[1];
    }
    return null;
}

/** Lọc HTML nội dung bài học (chống XSS): chỉ giữ thẻ & thuộc tính an toàn */
function clean_html(?string $html): string
{
    $html = (string) $html;
    if (trim($html) === '') return '';
    static $allowedTags = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'ul', 'ol', 'li', 'a', 'img', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'blockquote', 'pre', 'code', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'span', 'div', 'hr', 'sub', 'sup', 'figure', 'figcaption'];
    static $allowedAttrs = ['href', 'src', 'alt', 'title', 'colspan', 'rowspan', 'width', 'height'];

    if (!class_exists('DOMDocument')) return nl2br(e(strip_tags($html)));
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors(); libxml_use_internal_errors($prev);

    $walk = function (DOMNode $node) use (&$walk, $allowedTags, $allowedAttrs, $doc): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (!in_array($tag, $allowedTags, true)) {
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'link', 'meta', 'svg', 'math'], true)) {
                        $node->removeChild($child);                         // bỏ hẳn cả nội dung
                    } else {
                        $walk($child);                                       // thẻ lạ: giữ nội dung, bỏ thẻ
                        while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                        $node->removeChild($child);
                    }
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name); $val = trim($attr->value);
                    if (!in_array($name, $allowedAttrs, true)) { $child->removeAttribute($attr->name); continue; }
                    if (in_array($name, ['href', 'src'], true) && !preg_match('~^(https?:|mailto:|/|#|data:image/(png|jpe?g|gif|webp);base64,)~i', preg_replace('/[\x00-\x20]+/', '', $val))) {
                        $child->removeAttribute($attr->name);
                    }
                }
                if ($tag === 'a') { $child->setAttribute('rel', 'noopener noreferrer'); $child->setAttribute('target', '_blank'); }
                if ($tag === 'img') $child->setAttribute('class', 'img-fluid');
                $walk($child);
            } elseif ($child instanceof DOMComment) {
                $node->removeChild($child);
            }
        }
    };
    $root = $doc->getElementById('__root') ?? $doc->documentElement;
    if (!$root) return '';
    $walk($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return $out;
}

/**
 * Kiểm tra nội dung file có khớp phần mở rộng không (finfo đọc "magic bytes", không tin tên file / Content-Type do client gửi).
 * Ảnh / PDF / video: kiểm tra chặt. File Office (zip, docx...): chỉ chấp nhận họ MIME zip/OLE vì finfo hay nhận dạng khác nhau tùy phiên bản.
 */
function upload_mime_ok(string $tmp, string $ext): bool
{
    if (!function_exists('finfo_open')) return true;                    // thiếu ext fileinfo: bỏ qua (vẫn còn kiểm tra đuôi + getimagesize)
    $fi = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $fi ? (string) finfo_file($fi, $tmp) : '';
    if ($fi) finfo_close($fi);
    $zip = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'];
    $ole = ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2', 'application/octet-stream'];
    $map = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'mp4' => ['video/mp4', 'video/quicktime', 'video/x-m4v'], 'webm' => ['video/webm', 'application/octet-stream'],
        'zip' => $zip, 'docx' => $zip, 'xlsx' => $zip, 'pptx' => $zip,
        'doc' => $ole, 'xls' => $ole, 'ppt' => $ole,
    ];
    return isset($map[$ext]) && in_array($mime, $map[$ext], true);
}

/**
 * Lưu file tải lên vào assets/uploads/<thư mục con>/ và trả về URL; không có file -> null.
 * Ném RuntimeException (thông báo tiếng Việt) khi file không hợp lệ.
 */
function upload_file(string $field, string $subdir, ?array $allowedExt = null): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $msg = in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'File quá lớn (giới hạn máy chủ: ' . ini_get('upload_max_filesize') . ').' : 'Tải file lên thất bại (mã lỗi ' . (int) $f['error'] . ').';
        throw new RuntimeException($msg);
    }
    if ($f['size'] > MAX_UPLOAD_SIZE) throw new RuntimeException('File quá lớn (tối đa ' . (MAX_UPLOAD_SIZE / 1048576) . 'MB).');
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    $allowed = $allowedExt ?? ALLOWED_UPLOAD_EXT;
    if ($ext === '' || !in_array($ext, $allowed, true)) throw new RuntimeException('Định dạng file không được phép (cho phép: ' . implode(', ', $allowed) . ').');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('File tải lên không hợp lệ.');
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && @getimagesize($f['tmp_name']) === false) {
        throw new RuntimeException('File không phải ảnh hợp lệ.');
    }
    if (!upload_mime_ok($f['tmp_name'], $ext)) {
        throw new RuntimeException('Nội dung file không khớp với định dạng .' . $ext . '.');
    }
    $subdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir) ?: 'misc';
    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Không tạo được thư mục lưu file.');
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Không lưu được file tải lên.');
    return UPLOAD_URL . '/' . $subdir . '/' . $name;
}

/* ------------------------------------------------------------------ */
/*  LỚP TRỰC TUYẾN & LỊCH HỌC                                          */
/* ------------------------------------------------------------------ */

/** Đoán nền tảng họp từ đường link */
function detect_platform(string $link): string
{
    if (preg_match('~meet\.google\.com~i', $link)) return 'meet';
    if (preg_match('~(zoom\.us|zoomgov\.com)~i', $link)) return 'zoom';
    if (preg_match('~(teams\.microsoft\.com|teams\.live\.com)~i', $link)) return 'teams';
    return 'other';
}

/** Link tham gia lớp trực tuyến (phòng nội bộ -> Chat lớp của khóa học) */
function live_join_url(array $l): ?string
{
    if (($l['platform'] ?? '') === 'internal') return url('learn/chat/index.php?course_id=' . (int) $l['course_id']);
    $u = trim((string) ($l['join_url'] ?? ''));
    return $u !== '' ? $u : null;
}

/**
 * Các sự kiện trong khoảng [$from, $to] (timestamp) mà người dùng hiện tại thấy được:
 *   - 'live'   : buổi học trực tuyến                       (start = giờ bắt đầu, end = giờ kết thúc)
 *   - 'quiz'   : hạn nộp bài thi                            (start = end = hạn nộp; done = đã làm)
 *   - 'survey' : hạn đóng khảo sát                          (start = end = hạn đóng; done = đã trả lời)
 * Admin thấy tất cả; giảng viên thấy khóa mình dạy; người học thấy khóa mình được thêm vào.
 * @return array<int, array{kind:string,id:int,title:string,course:string,course_id:?int,start:int,end:int,platform:string,join:?string,desc:string,done:bool}>
 */
function upcoming_events(int $from, int $to): array
{
    $uid = current_user_id();
    $f = date('Y-m-d H:i:s', $from); $t = date('Y-m-d H:i:s', $to);
    $admin = has_role('admin');
    $mineCourse = $admin ? '1 = 1' : '(c.teacher_id = ? OR c.id IN (SELECT course_id FROM enrollments WHERE user_id = ?))';
    $cp = $admin ? [] : [$uid, $uid];
    $events = [];

    foreach (q_all("SELECT l.*, c.title AS course_title FROM live_sessions l JOIN courses c ON c.id = l.course_id
                    WHERE l.end_at >= ? AND l.start_at <= ? AND $mineCourse ORDER BY l.start_at", array_merge([$f, $t], $cp)) as $l) {
        $events[] = ['kind' => 'live', 'id' => (int) $l['id'], 'title' => $l['title'], 'course' => $l['course_title'], 'course_id' => (int) $l['course_id'],
                     'start' => strtotime($l['start_at']), 'end' => strtotime($l['end_at']), 'platform' => $l['platform'],
                     'join' => live_join_url($l), 'desc' => (string) $l['description'], 'done' => strtotime($l['end_at']) < time()];
    }

    [$audSql, $audP] = quiz_audience_sql('q', $uid);
    $quizSql = "SELECT q.id, q.title, q.due_at, q.course_id, c.title AS course_title,
                       EXISTS (SELECT 1 FROM quiz_attempts a WHERE a.quiz_id = q.id AND a.user_id = ? AND a.status <> 'in_progress') AS done
                FROM quizzes q JOIN courses c ON c.id = q.course_id
                WHERE q.due_at BETWEEN ? AND ? AND $mineCourse" . ($admin ? '' : " AND (c.teacher_id = ? OR $audSql)");
    $qp = array_merge([$uid, $f, $t], $cp, $admin ? [] : array_merge([$uid], $audP));
    foreach (q_all($quizSql, $qp) as $r) {
        $ts = strtotime($r['due_at']);
        $events[] = ['kind' => 'quiz', 'id' => (int) $r['id'], 'title' => $r['title'], 'course' => $r['course_title'], 'course_id' => (int) $r['course_id'],
                     'start' => $ts, 'end' => $ts, 'platform' => '', 'join' => null, 'desc' => '', 'done' => (bool) $r['done']];
    }

    [$svVisSql, $svVisP] = $admin ? ['1=1', []] : survey_visible_sql($uid, 's', 'c');
    $surveySql = "SELECT s.id, s.title, s.end_date, s.course_id, c.title AS course_title,
                         EXISTS (SELECT 1 FROM survey_responses r WHERE r.survey_id = s.id AND r.user_id = ?) AS done
                  FROM surveys s LEFT JOIN courses c ON c.id = s.course_id
                  WHERE s.end_date BETWEEN ? AND ?" . ($admin ? ' AND s.is_published = 1' : ' AND ' . $svVisSql . ' AND (s.is_published = 1 OR s.created_by = ?)');
    $sp = array_merge([$uid, $f, $t], $admin ? [] : array_merge($svVisP, [$uid]));
    foreach (q_all($surveySql, $sp) as $r) {
        $ts = strtotime($r['end_date']);
        $events[] = ['kind' => 'survey', 'id' => (int) $r['id'], 'title' => $r['title'], 'course' => (string) $r['course_title'], 'course_id' => $r['course_id'] ? (int) $r['course_id'] : null,
                     'start' => $ts, 'end' => $ts, 'platform' => '', 'join' => null, 'desc' => '', 'done' => (bool) $r['done']];
    }

    usort($events, fn($a, $b) => $a['start'] <=> $b['start']);
    return $events;
}

/** Một dòng sự kiện (list-group-item) dùng ở lịch học, trang "Học của tôi" và trang khóa học */
function event_html(array $e): string
{
    $kind = $e['kind'] ?? 'live';
    $now = time();
    $meta = [
        'live'   => ['bi-camera-video-fill', 'success', 'Lớp trực tuyến'],
        'quiz'   => ['bi-alarm-fill', 'danger', 'Hạn nộp bài thi'],
        'survey' => ['bi-clipboard-data-fill', 'warning', 'Khảo sát đóng'],
    ][$kind] ?? ['bi-calendar-event', 'secondary', ''];

    $when = $kind === 'live'
        ? date('H:i d/m/Y', $e['start']) . ' – ' . date('H:i', $e['end'])
        : date('H:i d/m/Y', $e['start']);

    // Liên kết tiêu đề
    $isManager = has_role('admin', 'hr', 'teacher');
    if ($kind === 'quiz') {
        $href = ($isManager || !$e['course_id']) ? url('learn/courses/view.php?id=' . (int) $e['course_id']) : url('learn/quiz/take.php?id=' . (int) $e['id']);
    } elseif ($kind === 'survey') {
        $href = url('learn/survey/take.php?id=' . (int) $e['id']);
    } else {
        $href = $e['course_id'] ? url('learn/courses/view.php?id=' . (int) $e['course_id']) : url('learn/schedule.php');
    }

    $badges = '';
    if ($kind === 'live') {
        if ($e['done'] ?? ($e['end'] < $now)) $badges .= ' <span class="badge bg-secondary">Đã kết thúc</span>';
        elseif ($e['start'] <= $now && $e['end'] >= $now) $badges .= ' <span class="badge bg-danger">Đang diễn ra</span>';
        $p = LIVE_PLATFORMS[$e['platform'] ?? ''] ?? null;
        if ($p) $badges .= ' <span class="badge bg-' . ($p[2] === 'indigo' ? 'primary' : e($p[2])) . '-subtle text-' . ($p[2] === 'indigo' ? 'primary' : e($p[2])) . '-emphasis">' . e($p[0]) . '</span>';
    } else {
        if (!empty($e['done'])) $badges .= ' <span class="badge bg-success">Đã hoàn thành</span>';
        elseif ($e['start'] < $now) $badges .= ' <span class="badge bg-danger">Quá hạn</span>';
    }

    $join = '';
    if ($kind === 'live' && !empty($e['join']) && $e['end'] >= $now) {
        $join = '<a class="btn btn-sm btn-success ms-2 text-nowrap" target="_blank" rel="noopener" href="' . e($e['join']) . '"><i class="bi bi-box-arrow-up-right"></i> Tham gia</a>';
    }

    $course = !empty($e['course']) ? '<div class="small text-muted"><i class="bi bi-journal-bookmark"></i> ' . e($e['course']) . '</div>' : '';
    $desc = !empty($e['desc']) ? '<div class="small text-muted fst-italic">' . e(mb_strimwidth($e['desc'], 0, 120, '…')) . '</div>' : '';

    return '<div class="list-group-item d-flex justify-content-between align-items-start gap-2">'
         . '<div><div><i class="bi ' . $meta[0] . ' text-' . $meta[1] . '"></i> <a class="fw-semibold text-decoration-none" href="' . e($href) . '">' . e($e['title']) . '</a>' . $badges . '</div>'
         . '<div class="small text-muted">' . e($meta[2]) . ' · ' . $when . '</div>' . $course . $desc . '</div>'
         . $join . '</div>';
}

/* ------------------------------------------------------------------ */
/*  KHẢO SÁT: đối tượng (toàn công ty / theo bộ phận / theo khóa học)  */
/* ------------------------------------------------------------------ */

function survey_user_dept(int $uid): int
{
    return (int) q_val('SELECT COALESCE(department_id, 0) FROM users WHERE id = ?', [$uid]);
}

/**
 * Điều kiện SQL: khảo sát mà người $uid LÀ ĐỐI TƯỢNG được làm (đã phát hành + đúng khóa / bộ phận / toàn công ty).
 * @return array [sql, params]
 */
function survey_answerable_sql(int $uid, string $a = 's'): array
{
    $sql = "($a.is_published = 1 AND (
              ($a.course_id IS NULL AND ($a.scope = 'all' OR ($a.scope = 'dept' AND EXISTS (SELECT 1 FROM survey_departments sd WHERE sd.survey_id = $a.id AND sd.department_id = ?))))
              OR $a.course_id IN (SELECT course_id FROM enrollments WHERE user_id = ?)))";
    return [$sql, [survey_user_dept($uid), $uid]];
}

/** Khảo sát người dùng NHÌN THẤY trong danh sách: là đối tượng, hoặc là người tạo / giảng viên của khóa */
function survey_visible_sql(int $uid, string $a = 's', string $courseAlias = 'c'): array
{
    [$sql, $p] = survey_answerable_sql($uid, $a);
    return ["($sql OR $a.created_by = ? OR $courseAlias.teacher_id = ?)", array_merge($p, [$uid, $uid])];
}

function survey_can_answer(array $s, int $uid): bool
{
    [$sql, $p] = survey_answerable_sql($uid, 's');
    return (bool) q_val("SELECT 1 FROM surveys s WHERE s.id = ? AND $sql", array_merge([(int) $s['id']], $p));
}

/** Danh sách id người dùng đang hoạt động thuộc đối tượng của khảo sát (không gồm người tạo) */
function survey_audience_ids(array $s): array
{
    $sid = (int) $s['id'];
    if (!empty($s['course_id'])) $rows = q_all("SELECT u.id FROM enrollments e JOIN users u ON u.id = e.user_id WHERE e.course_id = ? AND u.status = 'active'", [(int) $s['course_id']]);
    elseif (($s['scope'] ?? 'all') === 'dept') $rows = q_all("SELECT u.id FROM users u WHERE u.status = 'active' AND u.department_id IN (SELECT department_id FROM survey_departments WHERE survey_id = ?)", [$sid]);
    else $rows = q_all("SELECT id FROM users WHERE status = 'active'");
    return array_values(array_diff(array_map('intval', array_column($rows, 'id')), [(int) $s['created_by']]));
}

/** Nhãn đối tượng để hiển thị: [chữ, màu badge] */
function survey_scope_label(array $s): array
{
    if (!empty($s['course_title'])) return ['Khóa học: ' . $s['course_title'], 'info text-dark'];
    if (!empty($s['course_id'])) return ['Khóa học', 'info text-dark'];
    if (($s['scope'] ?? 'all') === 'dept') {
        $names = array_column(q_all('SELECT d.name FROM survey_departments sd JOIN departments d ON d.id = sd.department_id WHERE sd.survey_id = ? ORDER BY d.name', [(int) $s['id']]), 'name');
        $txt = count($names) > 3 ? implode(', ', array_slice($names, 0, 3)) . ' +' . (count($names) - 3) : implode(', ', $names);
        return ['Bộ phận: ' . ($txt ?: '—'), 'primary'];
    }
    return ['Toàn công ty', 'success'];
}

/** Bộ phận mà người dùng hiện tại được chọn làm đối tượng: admin/HR = tất cả; người khác = bộ phận của mình (kèm bộ phận con) */
function survey_allowed_departments(): array
{
    $all = q_all('SELECT id, name, parent_id FROM departments ORDER BY name');
    if (has_role('admin', 'hr')) return $all;
    $mine = survey_user_dept(current_user_id());
    if (!$mine) return [];
    $ids = dept_subtree_ids($mine);
    return array_values(array_filter($all, fn($d) => in_array((int) $d['id'], $ids, true)));
}
