<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.create');

$id = input_int('id');
$course = $id ? course_or_deny($id, true) : ['title' => '', 'description' => '', 'status' => 'draft', 'teacher_id' => current_user_id(), 'thumbnail' => null];
$teachers = has_role('admin') ? q_all("SELECT id, full_name FROM users WHERE role IN ('teacher','admin') ORDER BY full_name") : [];
$errors = [];

if (is_post()) {
    if (input('action') === 'delete' && $id) {
        q('DELETE FROM courses WHERE id = ?', [$id]);   // CASCADE xóa bài học, quiz, diễn đàn, phòng chat
        log_activity('course_delete', 'Xóa khóa học "' . $course['title'] . '" (#' . $id . ')');
        flash('success', 'Đã xóa khóa học.');
        redirect('learn/teacher/index.php');
    }

    $data = [
        'title'       => input('title'),
        'description' => input('description'),
        'status'      => input('status') === 'published' ? 'published' : 'draft',
        'teacher_id'  => has_role('admin') ? input_int('teacher_id', current_user_id()) : (int) $course['teacher_id'],
    ];
    if ($data['title'] === '') $errors[] = 'Vui lòng nhập tên khóa học.';
    try {
        $thumb = upload_file('thumbnail', 'thumbnails', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
    } catch (RuntimeException $ex) {
        $errors[] = $ex->getMessage();
    }

    if (!$errors) {
        $data['thumbnail'] = $thumb ?? $course['thumbnail'];
        if ($id) {
            q('UPDATE courses SET title=?, description=?, status=?, teacher_id=?, thumbnail=? WHERE id=?', [...array_values($data), $id]);
            log_activity('course_update', 'Sửa khóa học "' . $data['title'] . '" (#' . $id . ')');
        } else {
            q('INSERT INTO courses (title, description, status, teacher_id, thumbnail) VALUES (?,?,?,?,?)', array_values($data));
            $id = (int) db()->lastInsertId();
            add_to_course_chat($id, $data['teacher_id']);   // tạo phòng chat lớp
            log_activity('course_create', 'Tạo khóa học "' . $data['title'] . '" (#' . $id . ')');
        }
        flash('success', 'Đã lưu khóa học.');
        redirect('learn/teacher/lessons.php?course_id=' . $id . (input_int('id') ? '' : '&new=1'));
    }
    $course = array_merge($course, $data);
}

$pageTitle = $id ? 'Sửa khóa học' : 'Tạo khóa học';
require BASE_PATH . '/includes/header.php';
?>
<h3><?= $pageTitle ?></h3>
<?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="card card-body shadow-sm">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label">Tên khóa học</label>
        <input name="title" class="form-control" value="<?= e($course['title']) ?>" required></div>
    <div class="mb-3"><label class="form-label">Mô tả</label>
        <textarea name="description" rows="5" class="form-control"><?= e($course['description']) ?></textarea></div>
    <div class="row">
        <div class="col-md-4 mb-3"><label class="form-label">Trạng thái</label>
            <select name="status" class="form-select">
                <option value="draft" <?= $course['status'] === 'draft' ? 'selected' : '' ?>>Nháp</option>
                <option value="published" <?= $course['status'] === 'published' ? 'selected' : '' ?>>Xuất bản</option>
            </select></div>
        <?php if (has_role('admin')): ?>
            <div class="col-md-4 mb-3"><label class="form-label">Giảng viên phụ trách</label>
                <select name="teacher_id" class="form-select">
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= $t['id'] ?>" <?= $t['id'] == $course['teacher_id'] ? 'selected' : '' ?>><?= e($t['full_name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
        <?php endif; ?>
        <div class="col-md-4 mb-3"><label class="form-label">Ảnh bìa</label>
            <input type="file" name="thumbnail" accept="image/*" class="form-control"></div>
    </div>
    <div class="d-flex justify-content-between">
        <button class="btn btn-primary">Lưu</button>
        <a href="<?= url('learn/teacher/index.php') ?>" class="btn btn-light">Hủy</a>
    </div>
</form>
<?php if ($id): ?>
    <form method="post" class="mt-3" onsubmit="return confirm('Xóa khóa học và TOÀN BỘ bài học, quiz, diễn đàn liên quan?')">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete">
        <button class="btn btn-outline-danger btn-sm">Xóa khóa học</button>
    </form>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
