<?php
/** BÁO CÁO HỌC TẬP: KPI + bảng theo khóa học / học viên, xuất Excel (và PDF nếu có thư viện lib/tfpdf) */
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');
require_once BASE_PATH . '/includes/learn/xlsx.php';
require_once BASE_PATH . '/includes/learn/report.php';

$cid = input_int('course_id');
$from = input('from'); $to = input('to');
$d = report_data($cid, $from ?: null, $to ?: null);
$courses = report_courses();
$q = http_build_query(array_filter(['course_id' => $cid ?: null, 'from' => $from, 'to' => $to]));
$hasPdf = is_file(BASE_PATH . '/lib/tfpdf/tfpdf.php');

$pageTitle = 'Báo cáo học tập';
require BASE_PATH . '/includes/header.php';
$k = $d['kpi'];
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-graph-up-arrow"></i> Báo cáo học tập</h3>
    <div class="btn-group">
        <a class="btn btn-success" href="<?= url('learn/reports/export.php?format=xlsx&' . $q) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
        <?php if ($hasPdf): ?><a class="btn btn-danger" href="<?= url('learn/reports/export.php?format=pdf&' . $q) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a><?php endif; ?>
    </div>
</div>
<form class="row g-2 mb-3" method="get">
    <div class="col-md-4"><select name="course_id" class="form-select"><option value="">Tất cả khóa học</option>
        <?php foreach ($courses as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cid === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><input type="date" name="from" class="form-control" value="<?= e($from) ?>" title="Ghi danh từ ngày"></div>
    <div class="col-md-3"><input type="date" name="to" class="form-control" value="<?= e($to) ?>" title="đến ngày"></div>
    <div class="col-md-2"><button class="btn btn-primary w-100">Lọc</button></div>
</form>
<div class="row g-3 mb-4">
    <?php foreach (['Khóa học' => $k['courses'], 'Học viên' => $k['students'], 'Lượt ghi danh' => $k['enrollments'], 'Tiến độ TB (%)' => $k['avg_progress'], 'Hoàn thành' => $k['completed'], 'Bài KT đã nộp' => $k['attempts']] as $l => $v): ?>
        <div class="col-6 col-md-2"><div class="card card-body text-center shadow-sm"><div class="fs-3 fw-bold text-primary"><?= e($v) ?></div><small class="text-muted"><?= $l ?></small></div></div>
    <?php endforeach; ?>
</div>
<h5>Theo khóa học</h5>
<div class="table-responsive mb-4"><table class="table table-sm bg-white">
    <thead><tr><th>Khóa học</th><th>Giảng viên</th><th>Bài học</th><th>Học viên</th><th>Tiến độ TB</th><th>Hoàn thành</th></tr></thead><tbody>
    <?php foreach ($d['courses'] as $c): ?><tr><td><?= e($c['title']) ?></td><td><?= e($c['teacher_name']) ?></td><td><?= (int) $c['lessons'] ?></td><td><?= (int) $c['students'] ?></td><td><?= e($c['avg_progress']) ?>%</td><td><?= (int) $c['completed'] ?></td></tr><?php endforeach; ?>
    <?php if (!$d['courses']): ?><tr><td colspan="6" class="text-muted text-center">Chưa có dữ liệu.</td></tr><?php endif; ?>
</tbody></table></div>
<h5>Học viên (tối đa 100 dòng hiển thị — dùng Excel để xem đủ)</h5>
<div class="table-responsive"><table class="table table-sm bg-white">
    <thead><tr><th>Họ tên</th><th>Tài khoản</th><th>Khóa học</th><th>Tiến độ</th><th>Bài KT</th><th>Điểm TB (%)</th></tr></thead><tbody>
    <?php foreach (array_slice($d['students'], 0, 100) as $s): ?><tr><td><?= e($s['full_name']) ?></td><td><?= e($s['username']) ?></td><td><?= e($s['course']) ?></td><td><?= (int) $s['progress'] ?>%</td><td><?= (int) $s['attempts'] ?></td><td><?= e($s['avg_pct'] ?? '—') ?></td></tr><?php endforeach; ?>
    <?php if (!$d['students']): ?><tr><td colspan="6" class="text-muted text-center">Chưa có học viên.</td></tr><?php endif; ?>
</tbody></table></div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
