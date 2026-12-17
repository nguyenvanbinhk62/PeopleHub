<?php
/**
 * IMPORT / EXPORT DANH SÁCH HỌC VIÊN — dùng danh sách NHÂN VIÊN có sẵn (khớp theo Mã nhân viên).
 *   learn/teacher/student_io.php                          -> chọn khóa học
 *   learn/teacher/student_io.php?course_id=5              -> import / export cho CẢ KHÓA HỌC #5
 *   learn/teacher/student_io.php?course_id=5&quiz_id=9    -> import / export cho RIÊNG BÀI THI #9 (chỉ người trong danh sách thấy & làm bài)
 *   learn/teacher/student_io.php?download=template        -> tải file mẫu
 *   learn/teacher/student_io.php?export=xlsx&course_id=5[&quiz_id=9]
 *   POST action=import | remove_user | clear_quiz
 * Giảng viên chỉ thao tác được trên khóa của mình; admin / nhân sự trên mọi khóa (course_or_deny).
 */
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');
require_once BASE_PATH . '/includes/learn/student_io.php';

@set_time_limit(300);

// ---- Tải file mẫu ----
if (input('download') === 'template') {
    student_template_xlsx()->output('mau-import-hoc-vien.xlsx');
}

// Danh sách khóa được phép thao tác
$isAll = has_role('admin', 'hr');
$courses = q_all('SELECT c.id, c.title, (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS n
                  FROM courses c ' . ($isAll ? '' : 'WHERE c.teacher_id = ? ') . 'ORDER BY c.title', $isAll ? [] : [current_user_id()]);

$cid = input_int('course_id');
$quiz = null;
if (input_int('quiz_id')) {                                   // chọn bài thi -> lấy luôn khóa học của bài thi
    $quiz = q_one('SELECT * FROM quizzes WHERE id = ?', [input_int('quiz_id')]);
    if (!$quiz) deny('Không tìm thấy bài thi.');
    if (!$cid) $cid = (int) $quiz['course_id'];
    if ((int) $quiz['course_id'] !== $cid) $quiz = null;
}
$course = $cid ? course_or_deny($cid, true) : null;           // có chọn khóa thì phải có quyền quản lý khóa đó
$quizzes = $course ? q_all('SELECT q.id, q.title, (SELECT COUNT(*) FROM quiz_audience a WHERE a.quiz_id = q.id) AS n FROM quizzes q WHERE q.course_id = ? ORDER BY q.id', [$cid]) : [];
$qid = $quiz ? (int) $quiz['id'] : 0;
$scopeLabel = $quiz ? 'bài thi “' . $quiz['title'] . '”' : 'khóa học “' . ($course['title'] ?? '') . '”';
$back = 'learn/teacher/student_io.php' . ($cid ? '?course_id=' . $cid . ($qid ? '&quiz_id=' . $qid : '') : '');

// ---- Xuất danh sách ----
if (input('export') === 'xlsx') {
    if (!$course) { flash('danger', 'Hãy chọn khóa học trước khi xuất danh sách.'); redirect('learn/teacher/student_io.php'); }
    [$x, $count] = audience_export_xlsx($course, $quiz);
    log_activity('student_export', 'Xuất danh sách học viên ' . ($quiz ? 'bài thi "' . mb_substr($quiz['title'], 0, 60) . '" (#' . $qid . ')' : 'khóa "' . mb_substr($course['title'], 0, 80) . '" (#' . $cid . ')') . ' — ' . $count . ' người');
    $x->output(($quiz ? 'hoc-vien-bai-thi-' . $qid : 'hoc-vien-khoa-' . $cid) . '-' . date('Ymd-His') . '.xlsx');
}

if (is_post() && $course) {
    $action = input('action');

    // ---- Bỏ 1 người khỏi danh sách bài thi / bỏ giới hạn ----
    if ($action === 'remove_user' && $quiz) {
        q('DELETE FROM quiz_audience WHERE quiz_id = ? AND user_id = ?', [$qid, input_int('user_id')]);
        flash('success', 'Đã bỏ khỏi danh sách bài thi.');
        redirect($back);
    }
    if ($action === 'clear_quiz' && $quiz) {
        q('DELETE FROM quiz_audience WHERE quiz_id = ?', [$qid]);
        log_activity('student_import', 'Bỏ giới hạn danh sách bài thi "' . mb_substr($quiz['title'], 0, 60) . '" (#' . $qid . ') — mọi học viên của khóa đều thấy bài thi');
        flash('success', 'Đã bỏ giới hạn: mọi học viên của khóa học đều thấy và làm được bài thi này.');
        redirect($back);
    }

    // ---- Nhập danh sách ----
    if ($action === 'import') {
        try {
            $f = $_FILES['file'] ?? null;
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Hãy chọn file Excel (.xlsx) cần nhập.');
            if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Lỗi upload file (mã ' . $f['error'] . ').');
            if ($f['size'] > STUDENT_IMPORT_MAX_BYTES) throw new RuntimeException('File quá lớn (tối đa ' . (STUDENT_IMPORT_MAX_BYTES / 1048576) . 'MB).');
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'csv'], true)) throw new RuntimeException('Chỉ nhận file .xlsx (hoặc .csv). Hãy tải file mẫu và điền vào.');

            [$records, $err] = student_parse_rows(read_spreadsheet($f['tmp_name'], $ext));
            if ($err) throw new RuntimeException($err);

            $res = audience_import_run($course, $quiz, $records);

            // Lưu file đã nhập để đính kèm vào nhật ký (thư mục bị chặn truy cập trực tiếp)
            $dir = UPLOAD_DIR . '/imports';
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            if (is_dir($dir) && !is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\nOptions -Indexes\n");
            $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $kept = is_dir($dir) && move_uploaded_file($f['tmp_name'], $dir . '/' . $stored);
            $origName = preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '_', basename($f['name']));

            log_activity('student_import',
                sprintf('Nhập danh sách học viên vào %s (khóa #%d) từ file %s — %d dòng: thêm mới %d, đã có %d, lỗi %d%s',
                    $quiz ? 'bài thi "' . mb_substr($quiz['title'], 0, 50) . '" (#' . $qid . ')' : 'khóa "' . mb_substr($course['title'], 0, 60) . '"', $cid,
                    mb_substr($origName, 0, 60), count($records), $res['added'], $res['exists'], $res['errors'], $res['also_enrolled'] ? ', tự thêm vào khóa ' . $res['also_enrolled'] : ''),
                null, null, $kept ? 'imports/' . $stored : null, $origName);

            $_SESSION['student_import_result'] = ['course_id' => $cid, 'quiz_id' => $qid, 'file' => $origName, 'total' => count($records)] + $res;
        } catch (Throwable $e) {
            flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Không xử lý được file: ' . (APP_DEBUG ? $e->getMessage() : 'lỗi hệ thống.'));
        }
        redirect($back);
    }
}

$result = null;
if (!empty($_SESSION['student_import_result'])) {
    if ((int) $_SESSION['student_import_result']['course_id'] === $cid && (int) $_SESSION['student_import_result']['quiz_id'] === $qid) $result = $_SESSION['student_import_result'];
    unset($_SESSION['student_import_result']);
}

// Danh sách hiện tại (tối đa 300 dòng hiển thị)
$members = [];
$memberTotal = 0;
if ($course) {
    if ($quiz) {
        $memberTotal = (int) q_val('SELECT COUNT(*) FROM quiz_audience WHERE quiz_id = ?', [$qid]);
        $members = q_all("SELECT u.id, u.employee_code, u.full_name, d.name AS dep, a.added_at FROM quiz_audience a JOIN users u ON u.id = a.user_id
                          LEFT JOIN departments d ON d.id = u.department_id WHERE a.quiz_id = ? ORDER BY u.full_name LIMIT 300", [$qid]);
    } else {
        $memberTotal = (int) q_val('SELECT COUNT(*) FROM enrollments WHERE course_id = ?', [$cid]);
        $members = q_all("SELECT u.id, u.employee_code, u.full_name, d.name AS dep, e.enrolled_at AS added_at FROM enrollments e JOIN users u ON u.id = e.user_id
                          LEFT JOIN departments d ON d.id = u.department_id WHERE e.course_id = ? ORDER BY u.full_name LIMIT 300", [$cid]);
    }
}

$pageTitle = 'Import danh sách học viên';
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url($quiz ? 'learn/teacher/questions.php?quiz_id=' . $qid : ($course ? 'learn/teacher/lessons.php?course_id=' . $cid : 'learn/teacher/index.php')) ?>">&larr; <?= $quiz ? e($quiz['title']) : ($course ? e($course['title']) : 'Khóa học của tôi') ?></a></nav>
<h3 class="mb-1"><i class="bi bi-people text-primary"></i> Import danh sách học viên</h3>
<p class="text-muted">Học viên là <strong>nhân viên có sẵn</strong> trong hệ thống — khớp theo <strong>Mã nhân viên</strong>. Ai có trong danh sách sẽ <strong>nhìn thấy</strong> khóa học / bài thi.</p>

<!-- Bước 1 + 2: chọn khóa học và phạm vi -->
<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end" id="scopeForm">
            <div class="col-md-5">
                <label class="form-label fw-semibold">Bước 1 — Chọn khóa học <span class="text-danger">*</span></label>
                <select name="course_id" class="form-select" required onchange="document.getElementById('quizSel') && (document.getElementById('quizSel').value=''); this.form.submit()">
                    <option value="">— Chọn khóa học —</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $cid === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?> (<?= (int) $c['n'] ?> học viên)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($course): ?>
            <div class="col-md-5">
                <label class="form-label fw-semibold">Bước 2 — Áp dụng cho</label>
                <select name="quiz_id" id="quizSel" class="form-select" onchange="this.form.submit()">
                    <option value="">Cả khóa học (xem khóa học + các bài thi chưa giới hạn riêng)</option>
                    <?php foreach ($quizzes as $z): ?>
                        <option value="<?= (int) $z['id'] ?>" <?= $qid === (int) $z['id'] ? 'selected' : '' ?>>Chỉ bài thi: <?= e($z['title']) ?><?= (int) $z['n'] ? ' (giới hạn ' . (int) $z['n'] . ' người)' : ' (chưa giới hạn)' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-md-2"><button class="btn btn-primary w-100">Chọn</button></div>
        </form>
        <?php if (!$courses): ?><div class="text-muted small mt-2">Bạn chưa có khóa học nào. Hãy tạo khóa học trước.</div><?php endif; ?>
    </div>
</div>

<?php if ($result): ?>
    <div class="card shadow-sm mb-3 border-<?= $result['errors'] ? 'warning' : 'success' ?>">
        <div class="card-header fw-semibold">Kết quả nhập file <span class="text-muted fw-normal">“<?= e($result['file']) ?>”</span> — <?= (int) $result['total'] ?> dòng</div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="badge bg-success fs-6">Thêm mới: <?= (int) $result['added'] ?></span>
                <span class="badge bg-secondary fs-6">Đã có trong danh sách: <?= (int) $result['exists'] ?></span>
                <?php if (!empty($result['also_enrolled'])): ?><span class="badge bg-info fs-6">Tự thêm vào khóa học: <?= (int) $result['also_enrolled'] ?></span><?php endif; ?>
                <span class="badge bg-<?= $result['errors'] ? 'danger' : 'light text-muted' ?> fs-6">Lỗi: <?= (int) $result['errors'] ?></span>
            </div>
            <div class="small text-muted">Đã ghi 1 dòng vào <a href="<?= url('profile.php?tab=log') ?>">nhật ký hoạt động</a> kèm file vừa nhập. Người được thêm sẽ nhận thông báo trong hệ thống.</div>
            <?php $bad = array_values(array_filter($result['rows'], fn($r) => $r[3] === 'error')); ?>
            <?php if ($bad): ?>
                <div class="fw-semibold mt-3 text-danger">Các dòng bị bỏ qua do lỗi (sửa file rồi nhập lại các dòng này):</div>
                <div class="table-responsive" style="max-height:320px;overflow:auto"><table class="table table-sm table-striped mb-0">
                    <thead><tr><th style="width:70px">Dòng</th><th>Mã NV / tài khoản</th><th>Họ tên (trong file)</th><th>Lý do</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($bad, 0, 300) as $r): ?>
                        <tr><td><?= (int) $r[0] ?></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td><td class="text-danger"><?= e($r[4]) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                <?php if (count($bad) > 300): ?><div class="small text-muted mt-1">… và <?= count($bad) - 300 ?> dòng lỗi khác.</div><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!$course): ?>
    <div class="alert alert-info"><i class="bi bi-info-circle"></i> Hãy chọn khóa học ở trên để mở chức năng <strong>Import</strong> và <strong>Export</strong>. Bạn vẫn có thể tải file mẫu ngay:
        <a class="btn btn-sm btn-outline-success ms-1" href="<?= url('learn/teacher/student_io.php?download=template') ?>"><i class="bi bi-download"></i> Tải file mẫu</a></div>
<?php else: ?>
<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h5 class="card-title"><i class="bi bi-box-arrow-in-down text-success"></i> Import vào <?= e($scopeLabel) ?></h5>
                <?php if ($quiz): ?>
                    <div class="alert alert-warning py-2 small"><i class="bi bi-lock"></i> Sau khi import, <strong>chỉ những người trong danh sách</strong> mới nhìn thấy và làm được bài thi này.</div>
                <?php else: ?>
                    <div class="alert alert-info py-2 small"><i class="bi bi-eye"></i> Người trong danh sách sẽ <strong>nhìn thấy khóa học</strong> này; người không có trong danh sách thì không thấy.</div>
                <?php endif; ?>
                <ol class="small text-muted ps-3">
                    <li>Tải <a href="<?= url('learn/teacher/student_io.php?download=template') ?>">file mẫu</a> (có sẵn sheet danh sách nhân viên để tra mã) và điền cột <b>Mã nhân viên</b>.</li>
                    <li>Tải file lên bên dưới. Mã không có trong danh sách nhân viên sẽ bị báo lỗi và bỏ qua; không có tài khoản nào bị tạo mới.</li>
                </ol>
                <a class="btn btn-outline-success btn-sm mb-3" href="<?= url('learn/teacher/student_io.php?download=template') ?>"><i class="bi bi-file-earmark-excel"></i> Tải file mẫu (.xlsx)</a>
                <form method="post" enctype="multipart/form-data" action="<?= e(url($back)) ?>" onsubmit="return confirm('Nhập danh sách trong file vào <?= e(addslashes($scopeLabel)) ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import">
                    <div class="mb-2"><input type="file" name="file" class="form-control" accept=".xlsx,.csv" required></div>
                    <button class="btn btn-success"><i class="bi bi-upload"></i> Import danh sách học viên</button>
                    <span class="small text-muted ms-2">.xlsx / .csv · tối đa <?= STUDENT_IMPORT_MAX_ROWS ?> dòng · 5MB</span>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h5 class="card-title"><i class="bi bi-box-arrow-up text-primary"></i> Export danh sách</h5>
                <p class="small text-muted">Xuất <b><?= $memberTotal ?></b> người của <?= e($scopeLabel) ?> (mã NV, họ tên, phòng ban, ngày thêm, tiến độ / số lượt làm bài).</p>
                <a class="btn btn-primary <?= $memberTotal ? '' : 'disabled' ?>" href="<?= url('learn/teacher/student_io.php?export=xlsx&course_id=' . $cid . ($qid ? '&quiz_id=' . $qid : '')) ?>"><i class="bi bi-download"></i> Export Excel</a>
                <?php if ($quiz && $memberTotal): ?>
                    <form method="post" action="<?= e(url($back)) ?>" class="mt-3" onsubmit="return confirm('Bỏ giới hạn? Mọi học viên của khóa học sẽ thấy và làm được bài thi này.')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="clear_quiz">
                        <button class="btn btn-outline-danger btn-sm"><i class="bi bi-unlock"></i> Bỏ giới hạn (cho cả khóa học)</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Danh sách hiện tại — <?= e($scopeLabel) ?></strong>
        <span class="badge bg-primary"><?= $memberTotal ?> người</span>
    </div>
    <?php if ($quiz && !$memberTotal): ?>
        <div class="card-body text-muted">Bài thi chưa có danh sách riêng: <strong>mọi học viên của khóa học</strong> đều thấy và làm được. Import file để chỉ giao cho một số người.</div>
    <?php elseif (!$memberTotal): ?>
        <div class="card-body text-muted">Chưa có học viên nào. Import file để thêm.</div>
    <?php else: ?>
        <div class="table-responsive" style="max-height:420px;overflow:auto">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Mã NV</th><th>Họ và tên</th><th>Phòng ban</th><th>Ngày thêm</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($members as $m): ?>
                <tr>
                    <td><?= e($m['employee_code']) ?></td><td><?= e($m['full_name']) ?></td><td><?= e($m['dep']) ?></td><td><?= e(date('d/m/Y', strtotime($m['added_at']))) ?></td>
                    <td class="text-end">
                        <?php if ($quiz): ?>
                            <form method="post" action="<?= e(url($back)) ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove_user"><input type="hidden" name="user_id" value="<?= (int) $m['id'] ?>"><button class="btn btn-sm btn-outline-danger py-0">Bỏ</button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if ($memberTotal > 300): ?><div class="card-footer small text-muted">Hiển thị 300 người đầu — dùng Export để xem đầy đủ.</div><?php endif; ?>
        <?php if (!$quiz): ?><div class="card-footer small text-muted">Muốn xóa từng người khỏi khóa học: vào trang <a href="<?= url('learn/teacher/students.php?course_id=' . $cid) ?>">Học viên</a>.</div><?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
