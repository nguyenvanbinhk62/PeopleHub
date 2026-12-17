<?php
require_once __DIR__ . '/../../includes/init.php';
require_login();
$uid = current_user_id();

require_once __DIR__ . '/_common.php';
// Khảo sát hiển thị: do mình tạo + dành cho mình (toàn công ty / bộ phận của mình / khóa mình học) + khóa mình dạy. Bản nháp chỉ người tạo/admin thấy.
if (has_role('admin')) {
    $where = '1=1'; $params = [];
} else {
    [$where, $params] = survey_visible_sql($uid, 's', 'c');
}
$surveys = q_all(
    "SELECT s.*, c.title AS course_title, c.teacher_id,
            (SELECT COUNT(*) FROM survey_responses r WHERE r.survey_id = s.id) AS responses,
            (SELECT 1 FROM survey_responses r WHERE r.survey_id = s.id AND r.user_id = ?) AS answered
     FROM surveys s LEFT JOIN courses c ON c.id = s.course_id WHERE $where ORDER BY s.created_at DESC", array_merge([$uid], $params)
);

$pageTitle = 'Khảo sát';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="mb-0">Khảo sát</h3>
    <?php if (can('survey.create')): ?><a class="btn btn-primary" href="<?= url('learn/survey/manage.php') ?>"><i class="bi bi-plus-lg"></i> Tạo khảo sát</a><?php endif; ?>
</div>
<div class="list-group">
    <?php foreach ($surveys as $s):
        $now = time();
        $open = (!$s['start_date'] || strtotime($s['start_date']) <= $now) && (!$s['end_date'] || strtotime($s['end_date']) >= $now);
        $isOwner = has_role('admin') || (int) $s['created_by'] === $uid || (int) $s['teacher_id'] === $uid;
        [$scLabel, $scColor] = survey_scope_label($s);
        $draft = !$s['is_published'];
    ?>
        <div class="list-group-item d-flex justify-content-between align-items-center">
            <div>
                <strong><?= e($s['title']) ?></strong> <?php if ($draft): ?><span class="badge bg-warning text-dark">Nháp</span><?php endif; ?>
                <div class="small text-muted"><span class="badge bg-<?= $scColor ?>"><?= e($scLabel) ?></span> · <?= (int) $s['responses'] ?> phản hồi
                    <?= $s['end_date'] ? ' · hạn ' . e(date('d/m/Y', strtotime($s['end_date']))) : '' ?></div>
            </div>
            <div class="text-nowrap">
                <?php if ($draft): ?><span class="text-muted small me-1">Chưa phát hành</span>
                <?php elseif ($s['answered']): ?><span class="badge bg-success">Đã trả lời</span>
                <?php elseif ($open && can('survey.answer')): ?><a class="btn btn-sm btn-primary" href="<?= url('learn/survey/take.php?id=' . $s['id']) ?>">Tham gia</a>
                <?php elseif (!$open): ?><span class="badge bg-secondary">Đã đóng</span><?php endif; ?>
                <?php if ($isOwner): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('learn/survey/manage.php?id=' . $s['id']) ?>">Sửa</a>
                    <a class="btn btn-sm btn-outline-info" href="<?= url('learn/survey/stats.php?id=' . $s['id']) ?>">Thống kê</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$surveys): ?><div class="list-group-item text-muted">Chưa có khảo sát. Bấm "Tạo khảo sát" để gửi khảo sát cho nhân viên trong bộ phận hoặc toàn công ty.</div><?php endif; ?>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
