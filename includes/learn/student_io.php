<?php
/**
 * IMPORT / EXPORT DANH SÁCH HỌC VIÊN — dùng DANH SÁCH NHÂN VIÊN có sẵn (bảng users)
 *
 * Học tập không tạo tài khoản mới: file import chỉ cần "Mã nhân viên" (có thể kèm Tên đăng nhập / Email).
 * Hệ thống đối chiếu với danh sách nhân viên; ai khớp thì được thêm vào danh sách và sẽ NHÌN THẤY:
 *   - phạm vi KHÓA HỌC : khóa học đó (bảng enrollments)
 *   - phạm vi BÀI THI  : bài thi đó (bảng quiz_audience; chỉ những người trong danh sách mới thấy & làm được bài).
 *                        Người được thêm vào bài thi sẽ tự được ghi danh vào khóa học chứa bài thi đó.
 *
 *   student_template_xlsx()                  -> XlsxWriter: file mẫu + danh sách nhân viên để tra mã
 *   student_parse_rows($rows)                -> [records, error]
 *   audience_import_run($course, $quiz, $r)  -> kết quả từng dòng + tổng hợp
 *   audience_export_xlsx($course, $quiz)     -> [XlsxWriter, số người]
 */
require_once __DIR__ . '/xlsx.php';
require_once __DIR__ . '/xlsx_reader.php';

const STUDENT_IMPORT_MAX_ROWS = 2000;
const STUDENT_IMPORT_MAX_BYTES = 5 * 1024 * 1024;

/** Bỏ dấu tiếng Việt + chữ thường + chỉ giữ chữ/số: "Mã nhân viên (*)" -> "manhanvien" */
function sio_norm(string $s): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (['a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ', 'o' => 'òóọỏõôồốộổỗơờớợởỡ',
                  'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ'] as $base => $chars) {
            foreach (mb_str_split($chars) as $ch) $map[$ch] = $base;
        }
    }
    $s = mb_strtolower($s, 'UTF-8');
    $s = preg_replace('/\(.*?\)/u', '', $s);                 // bỏ phần ghi chú trong ngoặc
    $s = strtr($s, $map);
    return preg_replace('/[^a-z0-9]/', '', $s);
}

/** Các tên cột chấp nhận được (đã chuẩn hóa bằng sio_norm) */
function sio_aliases(): array
{
    return [
        'code'     => ['manhanvien', 'manv', 'msnv', 'mscn', 'mnv', 'employeecode', 'employeeid', 'empcode', 'code', 'ma', 'mahocvien'],
        'name'     => ['hovaten', 'hoten', 'hotenhocvien', 'tenhocvien', 'hovatenhocvien', 'tennhanvien', 'hotennhanvien', 'fullname', 'name', 'ten'],
        'username' => ['tendangnhap', 'taikhoan', 'username', 'user', 'tentaikhoan', 'tendn'],
        'email'    => ['email', 'mail', 'thudientu', 'diachiemail'],
    ];
}

/* ------------------------------------------------------------------ */
/*  FILE MẪU                                                           */
/* ------------------------------------------------------------------ */

function student_template_xlsx(): XlsxWriter
{
    $x = new XlsxWriter();
    $blank = array_fill(0, 200, ['', '']);                  // 200 dòng trống có viền, định dạng Text (giữ số 0 đầu của mã NV)
    $x->addSheet('Danh sách học viên', ['Mã nhân viên (*)', 'Họ và tên (tham khảo)'], $blank, [
        'title'   => 'DANH SÁCH HỌC VIÊN CẦN NHẬP',
        'notes'   => ['Điền MÃ NHÂN VIÊN của từng người từ dòng ngay dưới tiêu đề (tối đa ' . STUDENT_IMPORT_MAX_ROWS . ' người mỗi lần).',
                      'Xem sheet "Danh sách nhân viên" để tra mã. Không đổi tên / thứ tự dòng tiêu đề.'],
        'widths'  => [24, 34],
    ]);
    $x->addSheet('Hướng dẫn', ['Nội dung', 'Quy tắc'], [
        ['Mã nhân viên', 'BẮT BUỘC. Đúng mã trong hồ sơ nhân viên (không phân biệt hoa/thường). Cũng nhận file có cột "Tên đăng nhập" hoặc "Email" thay cho mã.'],
        ['Họ và tên', 'Chỉ để bạn đối chiếu, hệ thống không dùng để tìm người.'],
        ['Người trong danh sách', 'Là nhân viên đang hoạt động trong hệ thống. Họ đăng nhập bằng tài khoản nhân viên sẵn có — KHÔNG tạo tài khoản mới.'],
        ['Mã không tìm thấy', 'Dòng đó bị bỏ qua và được liệt kê sau khi nhập; các dòng hợp lệ vẫn được nhập.'],
        ['Đã có trong danh sách', 'Được bỏ qua, không báo lỗi.'],
        ['Import cho KHÓA HỌC', 'Người trong danh sách sẽ nhìn thấy khóa học đó và mọi bài thi chưa giới hạn riêng.'],
        ['Import cho BÀI THI', 'Chỉ người trong danh sách mới nhìn thấy và làm được bài thi đó (tự được thêm vào khóa học chứa bài thi).'],
    ], ['widths' => [28, 110]]);

    $emps = q_all("SELECT u.employee_code, u.full_name, d.name AS dep, p.name AS pos, u.username
                   FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id
                   WHERE u.status = 'active' ORDER BY d.name, u.full_name");
    $x->addSheet('Danh sách nhân viên', ['Mã nhân viên', 'Họ và tên', 'Phòng ban', 'Chức vụ', 'Tên đăng nhập'],
        array_map(fn($u) => [$u['employee_code'], $u['full_name'], (string) $u['dep'], (string) $u['pos'], $u['username']], $emps), [
        'title'   => 'DANH SÁCH NHÂN VIÊN ĐANG HOẠT ĐỘNG (để tra mã)',
        'notes'   => ['Sao chép các dòng cần thiết sang sheet "Danh sách học viên".'],
        'formats' => ['text', 'text', 'text', 'text', 'text'],
        'widths'  => [16, 30, 26, 24, 18],
    ]);
    return $x;
}

/* ------------------------------------------------------------------ */
/*  ĐỌC FILE -> DANH SÁCH BẢN GHI                                      */
/* ------------------------------------------------------------------ */

/**
 * @param array $rows dòng thô từ read_spreadsheet()
 * @return array [records, error]  mỗi record: ['line' => số dòng trong file, 'code', 'name', 'username', 'email']
 */
function student_parse_rows(array $rows): array
{
    $aliases = sio_aliases();
    $map = null; $headLine = -1;
    foreach (array_slice($rows, 0, 15, true) as $i => $r) {          // dòng tiêu đề nằm trong 15 dòng đầu (cho phép có dòng tiêu đề lớn phía trên)
        $found = [];
        foreach ($r as $c => $cell) {
            $n = sio_norm((string) $cell);
            if ($n === '') continue;
            foreach ($aliases as $field => $list) if (!isset($found[$field]) && in_array($n, $list, true)) $found[$field] = $c;
        }
        if (isset($found['code']) || isset($found['username']) || isset($found['email'])) { $map = $found; $headLine = $i; break; }
    }
    if ($map === null) {
        return [[], 'Không tìm thấy dòng tiêu đề. File cần có cột "Mã nhân viên" (hoặc "Tên đăng nhập" / "Email") — hãy dùng file mẫu bằng nút "Tải file mẫu".'];
    }
    $records = [];
    foreach ($rows as $i => $r) {
        if ($i <= $headLine) continue;
        $get = fn($f) => isset($map[$f]) ? trim((string) ($r[$map[$f]] ?? '')) : '';
        $rec = ['line' => $i + 1, 'code' => $get('code'), 'name' => $get('name'), 'username' => $get('username'), 'email' => $get('email')];
        if ($rec['code'] === '' && $rec['name'] === '' && $rec['username'] === '' && $rec['email'] === '') continue;   // dòng trống
        $records[] = $rec;
    }
    if (!$records) return [[], 'File không có dòng dữ liệu nào (chỉ có dòng tiêu đề).'];
    if (count($records) > STUDENT_IMPORT_MAX_ROWS) return [[], 'File có ' . count($records) . ' dòng, vượt giới hạn ' . STUDENT_IMPORT_MAX_ROWS . ' mỗi lần. Hãy chia nhỏ file.'];
    return [$records, null];
}

/* ------------------------------------------------------------------ */
/*  ĐỐI CHIẾU VỚI DANH SÁCH NHÂN VIÊN                                  */
/* ------------------------------------------------------------------ */

/** Tìm nhân viên theo mã / tên đăng nhập / email. @return array [user|null, lỗi|null] */
function audience_find_user(array $r): array
{
    $found = []; $tried = false;
    $sel = 'SELECT id, employee_code, username, email, full_name, status FROM users WHERE ';
    if ($r['code'] !== '') {
        $tried = true;
        $u = q_one($sel . 'employee_code = ?', [$r['code']]);
        if (!$u) return [null, 'Không tìm thấy nhân viên có mã "' . $r['code'] . '" trong danh sách nhân viên.'];
        $found[(int) $u['id']] = $u;
    }
    if ($r['username'] !== '') {
        $tried = true;
        $u = q_one($sel . 'username = ?', [$r['username']]);
        if (!$u) return [null, 'Không tìm thấy tài khoản "' . $r['username'] . '".'];
        $found[(int) $u['id']] = $u;
    }
    if ($r['email'] !== '') {
        $tried = true;
        $u = q_one($sel . 'email = ?', [$r['email']]);
        if (!$u) return [null, 'Không tìm thấy nhân viên có email "' . $r['email'] . '".'];
        $found[(int) $u['id']] = $u;
    }
    if (!$tried) return [null, 'Dòng không có mã nhân viên.'];
    if (count($found) > 1) return [null, 'Mã / tên đăng nhập / email trên cùng dòng thuộc các nhân viên khác nhau.'];
    $u = reset($found);
    if ($u['status'] !== 'active') return [null, 'Nhân viên ' . $u['full_name'] . ' (' . $u['employee_code'] . ') không còn hoạt động (đã khóa / nghỉ việc).'];
    return [$u, null];
}

/** Ghi danh 1 người vào khóa + phòng chat của khóa */
function sio_enroll(int $courseId, int $userId): void
{
    q('INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)', [$userId, $courseId]);
    add_to_course_chat($courseId, $userId);
}

/**
 * Nhập danh sách vào 1 khóa học ($quiz = null) hoặc 1 bài thi ($quiz != null).
 * Từng dòng độc lập: dòng lỗi bị bỏ qua, các dòng còn lại vẫn nhập.
 * @return array ['added','exists','errors','also_enrolled' => int, 'rows' => [[line, code, name, status, message], ...]]
 */
function audience_import_run(array $course, ?array $quiz, array $records): array
{
    $cid = (int) $course['id'];
    $res = ['added' => 0, 'exists' => 0, 'errors' => 0, 'also_enrolled' => 0, 'rows' => []];
    $seen = [];
    $add = function (array $r, string $status, string $msg) use (&$res) {
        $res[$status === 'error' ? 'errors' : $status]++;
        $res['rows'][] = [$r['line'], $r['code'] !== '' ? $r['code'] : ($r['username'] ?: $r['email']), $r['name'], $status, $msg];
    };

    foreach ($records as $r) {
        try {
            [$u, $err] = audience_find_user($r);
            if ($err) { $add($r, 'error', $err); continue; }
            $uid = (int) $u['id'];
            if (isset($seen[$uid])) { $add($r, 'error', 'Trùng với dòng ' . $seen[$uid] . ' trong file.'); continue; }
            $seen[$uid] = $r['line'];
            $label = $u['full_name'] . ' (' . $u['employee_code'] . ')';

            if ($quiz === null) {
                if (is_enrolled($cid, $uid)) { $add($r, 'exists', $label . ' — đã có trong danh sách khóa học.'); continue; }
                sio_enroll($cid, $uid);
                notify($uid, 'Bạn đã được thêm vào khóa học "' . $course['title'] . '"', url('learn/courses/view.php?id=' . $cid), 'course', 'enr' . $cid);
                $add($r, 'added', $label . ' — đã thêm vào khóa học.');
                continue;
            }

            // Phạm vi bài thi: tự ghi danh vào khóa học chứa bài thi, rồi thêm vào danh sách bài thi
            $extra = '';
            if (!is_enrolled($cid, $uid)) {
                sio_enroll($cid, $uid);
                $res['also_enrolled']++;
                $extra = ' (đã tự thêm vào khóa học)';
                notify($uid, 'Bạn đã được thêm vào khóa học "' . $course['title'] . '"', url('learn/courses/view.php?id=' . $cid), 'course', 'enr' . $cid);
            }
            $ins = q('INSERT IGNORE INTO quiz_audience (quiz_id, user_id, added_by) VALUES (?, ?, ?)', [(int) $quiz['id'], $uid, current_user_id()]);
            if ($ins->rowCount() === 0) { $add($r, 'exists', $label . ' — đã có trong danh sách bài thi.'); continue; }
            notify($uid, 'Bạn được giao bài thi "' . $quiz['title'] . '" (' . $course['title'] . ')', url('learn/quiz/take.php?id=' . (int) $quiz['id']), 'course', 'qz' . (int) $quiz['id']);
            $add($r, 'added', $label . ' — đã thêm vào danh sách bài thi' . $extra . '.');
        } catch (Throwable $e) {
            $add($r, 'error', 'Lỗi hệ thống' . (APP_DEBUG ? ': ' . $e->getMessage() : '.'));
        }
    }
    return $res;
}

/* ------------------------------------------------------------------ */
/*  XUẤT                                                               */
/* ------------------------------------------------------------------ */

/** @return array [XlsxWriter, số người] */
function audience_export_xlsx(array $course, ?array $quiz = null): array
{
    $cid = (int) $course['id'];
    if ($quiz === null) {
        $list = q_all(
            "SELECT u.employee_code, u.full_name, u.username, d.name AS dep, p.name AS pos, u.status, e.enrolled_at, e.progress,
                    (SELECT ROUND(AVG(qa.score),2) FROM quiz_attempts qa JOIN quizzes qz ON qz.id = qa.quiz_id
                     WHERE qa.user_id = u.id AND qz.course_id = e.course_id AND qa.status = 'graded') AS avg_score
             FROM enrollments e JOIN users u ON u.id = e.user_id
             LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id
             WHERE e.course_id = ? ORDER BY u.full_name", [$cid]);
        $rows = [];
        foreach ($list as $i => $s) {
            $rows[] = [$i + 1, $s['employee_code'], $s['full_name'], $s['username'], (string) $s['dep'], (string) $s['pos'], date('d/m/Y', strtotime($s['enrolled_at'])),
                       (int) $s['progress'], $s['avg_score'] !== null ? (float) $s['avg_score'] : null, $s['status'] === 'active' ? 'Hoạt động' : 'Không hoạt động'];
        }
        $x = new XlsxWriter();
        $x->addSheet('Học viên', ['STT', 'Mã nhân viên', 'Họ và tên', 'Tên đăng nhập', 'Phòng ban', 'Chức vụ', 'Ngày thêm', 'Tiến độ (%)', 'Điểm quiz TB', 'Trạng thái'], $rows, [
            'title'   => 'DANH SÁCH HỌC VIÊN — ' . mb_strtoupper($course['title'], 'UTF-8'),
            'notes'   => ['Khóa học: ' . $course['title'] . ' (#' . $cid . ') · Xuất bởi ' . ($_SESSION['name'] ?? '') . ' lúc ' . date('d/m/Y H:i') . ' · ' . count($rows) . ' học viên'],
            'formats' => ['int', 'text', 'text', 'text', 'text', 'text', 'text', 'pct', 'dec', 'text'],
            'widths'  => [6, 16, 28, 18, 22, 22, 14, 12, 14, 16],
        ]);
        return [$x, count($rows)];
    }

    $qid = (int) $quiz['id'];
    $list = q_all(
        "SELECT u.employee_code, u.full_name, u.username, d.name AS dep, p.name AS pos, a.added_at,
                (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = a.quiz_id AND qa.user_id = u.id AND qa.status <> 'in_progress') AS attempts,
                (SELECT MAX(qa.score) FROM quiz_attempts qa WHERE qa.quiz_id = a.quiz_id AND qa.user_id = u.id AND qa.status = 'graded') AS best
         FROM quiz_audience a JOIN users u ON u.id = a.user_id
         LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id
         WHERE a.quiz_id = ? ORDER BY u.full_name", [$qid]);
    $rows = [];
    foreach ($list as $i => $s) {
        $rows[] = [$i + 1, $s['employee_code'], $s['full_name'], $s['username'], (string) $s['dep'], (string) $s['pos'], date('d/m/Y', strtotime($s['added_at'])),
                   (int) $s['attempts'], $s['best'] !== null ? (float) $s['best'] : null];
    }
    $x = new XlsxWriter();
    $x->addSheet('Học viên', ['STT', 'Mã nhân viên', 'Họ và tên', 'Tên đăng nhập', 'Phòng ban', 'Chức vụ', 'Ngày thêm', 'Số lượt đã làm', 'Điểm cao nhất'], $rows, [
        'title'   => 'DANH SÁCH LÀM BÀI THI — ' . mb_strtoupper($quiz['title'], 'UTF-8'),
        'notes'   => ['Bài thi: ' . $quiz['title'] . ' (#' . $qid . ') · Khóa học: ' . $course['title'] . ' · Xuất lúc ' . date('d/m/Y H:i') . ' · ' . count($rows) . ' người'],
        'formats' => ['int', 'text', 'text', 'text', 'text', 'text', 'text', 'int', 'dec'],
        'widths'  => [6, 16, 28, 18, 22, 22, 14, 14, 14],
    ]);
    return [$x, count($rows)];
}
