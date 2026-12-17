<?php
require_once __DIR__ . '/../../includes/init.php';
require_login();

$lesson = q_one('SELECT * FROM lessons WHERE id = ?', [input_int('id')]);
if (!$lesson) deny('Không tìm thấy bài học.');
$course = course_or_deny((int) $lesson['course_id'], false);   // phải đã ghi danh hoặc là người quản lý

$lessons = q_all('SELECT id, title FROM lessons WHERE course_id = ? ORDER BY order_num, id', [$course['id']]);
$ids = array_column($lessons, 'id');
$pos = array_search($lesson['id'], $ids);
$prevId = $ids[$pos - 1] ?? null;
$nextId = $ids[$pos + 1] ?? null;

$isDone = (bool) q_val('SELECT is_completed FROM lesson_progress WHERE user_id = ? AND lesson_id = ?', [current_user_id(), $lesson['id']]);
$completed = array_column(q_all(
    'SELECT lesson_id FROM lesson_progress WHERE user_id = ? AND is_completed = 1', [current_user_id()]
), 'lesson_id');
$embed = youtube_embed($lesson['video_url']);
if (is_enrolled((int) $course['id'])) record_study(current_user_id());   // tính vào chuỗi ngày học

$pageTitle = $lesson['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-3"><a href="<?= url('learn/courses/view.php?id=' . $course['id']) ?>">&larr; <?= e($course['title']) ?></a></nav>
<div class="row g-4">
    <div class="col-lg-8">
        <h3><?= e($lesson['title']) ?></h3>

        <?php if ($embed): ?>
            <div class="ratio ratio-16x9 mb-3"><iframe src="<?= e($embed) ?>" allowfullscreen></iframe></div>
        <?php elseif ($lesson['video_url']): ?>
            <video class="w-100 mb-3" controls src="<?= e($lesson['video_url']) ?>"></video>
        <?php endif; ?>

        <div class="lesson-content mb-3"><?= clean_html($lesson['content']) ?></div>

        <?php if ($lesson['file_url']): ?>
            <a class="btn btn-outline-secondary mb-3" href="<?= e($lesson['file_url']) ?>" target="_blank"><i class="bi bi-download"></i> Tải tài liệu</a>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center border-top pt-3">
            <a class="btn btn-light <?= $prevId ? '' : 'disabled' ?>" href="<?= $prevId ? url('learn/courses/lesson.php?id=' . $prevId) : '#' ?>">&larr; Bài trước</a>
            <?php if (is_enrolled((int) $course['id'])): ?>
                <button id="btnComplete" class="btn <?= $isDone ? 'btn-success' : 'btn-outline-success' ?>" data-lesson="<?= $lesson['id'] ?>" <?= $isDone ? 'disabled' : '' ?>>
                    <i class="bi bi-check2-circle"></i> <span><?= $isDone ? 'Đã hoàn thành' : 'Đánh dấu hoàn thành' ?></span>
                </button>
            <?php endif; ?>
            <a class="btn btn-light <?= $nextId ? '' : 'disabled' ?>" href="<?= $nextId ? url('learn/courses/lesson.php?id=' . $nextId) : '#' ?>">Bài sau &rarr;</a>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="list-group">
            <?php foreach ($lessons as $i => $l): ?>
                <a href="<?= url('learn/courses/lesson.php?id=' . $l['id']) ?>" class="list-group-item list-group-item-action <?= $l['id'] == $lesson['id'] ? 'active' : '' ?>">
                    <i class="bi <?= in_array($l['id'], $completed) ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                    <?= $i + 1 ?>. <?= e($l['title']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<script>
document.getElementById('btnComplete')?.addEventListener('click', async function () {
    const res = await apiPost('learn/api/mark_complete.php', { lesson_id: this.dataset.lesson });
    if (res.ok) {
        this.classList.replace('btn-outline-success', 'btn-success');
        this.disabled = true;
        this.querySelector('span').textContent = 'Đã hoàn thành (' + res.progress + '%)';
        if (res.course_done) appToast('🎉 Chúc mừng! Bạn đã hoàn thành khóa học — <b>nhận chứng chỉ</b>', APP.baseUrl + '/certificates.php');
        (res.badges || []).forEach(b => appToast('🏅 Huy hiệu mới: <b>' + escapeHtml(b) + '</b>', APP.baseUrl + '/achievements.php'));
        if (res.streak >= 2) appToast('🔥 Chuỗi học <b>' + res.streak + ' ngày</b> liên tiếp!');
    } else alert(res.error);
});
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
