<?php
require_once __DIR__ . '/../../includes/init.php';

$keyword = input('q');
$sql = "SELECT c.*, u.full_name AS teacher_name,
               (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
               (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS student_count
        FROM courses c JOIN users u ON u.id = c.teacher_id
        WHERE c.status = 'published'";
$params = [];
$seeAll = has_role('admin', 'hr') || setting_on('allow_self_enroll');
if (!$seeAll) {                                              // chỉ thấy khóa mình có trong danh sách (được import / thêm vào) hoặc khóa mình dạy
    $sql .= ' AND (c.teacher_id = ? OR c.id IN (SELECT course_id FROM enrollments WHERE user_id = ?))';
    array_push($params, current_user_id(), current_user_id());
}
if ($keyword !== '') {
    $sql .= ' AND (c.title LIKE ? OR c.description LIKE ?)';
    array_push($params, "%$keyword%", "%$keyword%");
}
$courses = q_all($sql . ' ORDER BY c.created_at DESC', $params);

$pageTitle = 'Khóa học';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h3 class="mb-0"><?= $seeAll ? 'Tất cả khóa học' : 'Khóa học của tôi' ?></h3>
    <form class="d-flex" method="get">
        <input name="q" class="form-control me-2" placeholder="Tìm khóa học..." value="<?= e($keyword) ?>">
        <button class="btn btn-primary">Tìm</button>
    </form>
</div>
<?php require __DIR__ . '/_grid.php'; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
