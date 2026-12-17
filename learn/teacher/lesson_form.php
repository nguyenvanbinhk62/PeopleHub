<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');

$course = course_or_deny(input_int('course_id'), true);
$cid = (int) $course['id'];
$id = input_int('id');
$lesson = $id ? q_one('SELECT * FROM lessons WHERE id = ? AND course_id = ?', [$id, $cid]) : null;
if ($id && !$lesson) deny('Không tìm thấy bài học.');
$lesson = $lesson ?? [
    'title' => '', 'content' => '', 'video_url' => '', 'file_url' => null, 'duration' => 0,
    'order_num' => (int) q_val('SELECT COALESCE(MAX(order_num),0)+1 FROM lessons WHERE course_id = ?', [$cid]),
];
$errors = [];

if (is_post()) {
    $data = [
        'title'     => input('title'),
        'content'   => clean_html($_POST['content'] ?? ''),
        'video_url' => input('video_url'),
        'order_num' => input_int('order_num'),
        'duration'  => max(0, input_int('duration')),
    ];
    if ($data['title'] === '') $errors[] = 'Vui lòng nhập tiêu đề.';
    try {
        $file  = upload_file('file', 'lessons');
        $video = upload_file('video_file', 'videos', ['mp4', 'webm']);
    } catch (RuntimeException $ex) {
        $errors[] = $ex->getMessage();
    }
    if (!$errors) {
        $data['file_url']  = $file ?? $lesson['file_url'];
        if (!empty($video)) $data['video_url'] = $video;
        if ($id) {
            q('UPDATE lessons SET title=?, content=?, video_url=?, order_num=?, duration=?, file_url=? WHERE id=?', [...array_values($data), $id]);
        } else {
            q('INSERT INTO lessons (title, content, video_url, order_num, duration, file_url, course_id) VALUES (?,?,?,?,?,?,?)', [...array_values($data), $cid]);
            foreach (q_all('SELECT user_id FROM enrollments WHERE course_id = ?', [$cid]) as $en) {
                update_course_progress((int) $en['user_id'], $cid);
                notify((int) $en['user_id'], 'Bài học mới: ' . $data['title'], url('learn/courses/view.php?id=' . $cid));
            }
        }
        flash('success', 'Đã lưu bài học.');
        redirect('learn/teacher/lessons.php?course_id=' . $cid);
    }
    $lesson = array_merge($lesson, $data);
}

$pageTitle = $id ? 'Sửa bài học' : 'Thêm bài học';
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/teacher/lessons.php?course_id=' . $cid) ?>">&larr; <?= e($course['title']) ?></a></nav>
<h3><?= $pageTitle ?></h3>
<?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="card card-body shadow-sm">
    <?= csrf_field() ?>
    <div class="row">
        <div class="col-md-8 mb-3"><label class="form-label">Tiêu đề</label>
            <input name="title" class="form-control" value="<?= e($lesson['title']) ?>" required></div>
        <div class="col-md-2 mb-3"><label class="form-label">Thứ tự</label>
            <input type="number" name="order_num" class="form-control" value="<?= (int) $lesson['order_num'] ?>"></div>
        <div class="col-md-2 mb-3"><label class="form-label">Thời lượng (phút)</label>
            <input type="number" name="duration" class="form-control" value="<?= (int) $lesson['duration'] ?>" min="0"></div>
    </div>
    <div class="mb-3"><label class="form-label">Nội dung</label>
        <textarea name="content" id="editor" rows="12" class="form-control"><?= e($lesson['content']) ?></textarea></div>
    <div class="row">
        <div class="col-md-6 mb-3"><label class="form-label">Link video (YouTube hoặc URL .mp4)</label>
            <input name="video_url" class="form-control" value="<?= e($lesson['video_url']) ?>"></div>
        <div class="col-md-6 mb-3"><label class="form-label">…hoặc upload video (mp4/webm)</label>
            <input type="file" name="video_file" accept="video/mp4,video/webm" class="form-control"></div>
    </div>
    <div class="mb-3"><label class="form-label">Tài liệu đính kèm</label>
        <input type="file" name="file" class="form-control">
        <?php if ($lesson['file_url']): ?><small>Hiện tại: <a href="<?= e($lesson['file_url']) ?>" target="_blank">xem file</a></small><?php endif; ?>
    </div>
    <button class="btn btn-primary">Lưu bài học</button>
</form>

<!-- TinyMCE (bản cộng đồng, tự host) - có thể thay bằng CKEditor -->
<script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js"></script>
<script>
tinymce.init({
    selector: '#editor', license_key: 'gpl', height: 400, menubar: false,
    plugins: 'lists link image table code',
    toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link image table | code'
});
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
