<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('forum.post');

// Không chọn khóa học (bấm menu "Diễn đàn") -> hiện danh sách diễn đàn của các khóa mình có trong danh sách
if (!input_int('course_id')) {
    $mine = has_role('admin', 'hr') ? '1 = 1' : '(c.teacher_id = ? OR c.id IN (SELECT course_id FROM enrollments WHERE user_id = ?))';
    $mp = has_role('admin', 'hr') ? [] : [current_user_id(), current_user_id()];
    $hub = q_all("SELECT c.id, c.title, c.thumbnail,
                         (SELECT COUNT(*) FROM forum_posts p WHERE p.course_id = c.id) AS posts,
                         (SELECT MAX(p.created_at) FROM forum_posts p WHERE p.course_id = c.id) AS last_post
                  FROM courses c WHERE c.status = 'published' AND $mine ORDER BY last_post IS NULL, last_post DESC, c.title", $mp);
    $pageTitle = 'Diễn đàn';
    require BASE_PATH . '/includes/header.php';
    echo '<h3 class="mb-3"><i class="bi bi-chat-left-text"></i> Diễn đàn</h3>';
    if (!$hub) {
        echo '<div class="alert alert-info">Bạn chưa có khóa học nào nên chưa có diễn đàn. Khi bạn được thêm vào danh sách học viên của một khóa học, diễn đàn của khóa đó sẽ hiện ở đây.</div>';
    } else {
        echo '<div class="list-group shadow-sm">';
        foreach ($hub as $h) {
            echo '<a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="' . e(url('learn/forum/index.php?course_id=' . (int) $h['id'])) . '">'
               . '<span><i class="bi bi-journal-bookmark text-primary"></i> <strong>' . e($h['title']) . '</strong>'
               . '<div class="small text-muted">' . ($h['last_post'] ? 'Bài mới nhất ' . e(time_ago($h['last_post'])) : 'Chưa có bài viết') . '</div></span>'
               . '<span class="badge bg-secondary rounded-pill">' . (int) $h['posts'] . ' bài</span></a>';
        }
        echo '</div>';
    }
    require BASE_PATH . '/includes/footer.php';
    exit;
}

$course = course_or_deny(input_int('course_id'), false);
$cid = (int) $course['id'];

if (is_post()) {
    $action = input('action');
    if ($action === 'create') {
        $title = input('title');
        $content = input('content');
        if ($title !== '' && $content !== '') {
            q('INSERT INTO forum_posts (course_id, user_id, title, content) VALUES (?,?,?,?)', [$cid, current_user_id(), $title, $content]);
            flash('success', 'Đã đăng bài.');
        }
    } elseif ($action === 'pin' && can_manage_course($course)) {
        q('UPDATE forum_posts SET is_pinned = 1 - is_pinned WHERE id = ? AND course_id = ?', [input_int('post_id'), $cid]);
    }
    redirect('learn/forum/index.php?course_id=' . $cid);
}

$posts = q_all(
    'SELECT p.*, u.full_name, u.role, (SELECT COUNT(*) FROM forum_comments c WHERE c.post_id = p.id) AS comment_count
     FROM forum_posts p JOIN users u ON u.id = p.user_id WHERE p.course_id = ? ORDER BY p.is_pinned DESC, p.created_at DESC', [$cid]
);

$pageTitle = 'Diễn đàn: ' . $course['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/courses/view.php?id=' . $cid) ?>">&larr; <?= e($course['title']) ?></a></nav>
<h3>Diễn đàn</h3>

<div class="list-group mb-4">
    <?php foreach ($posts as $p): ?>
        <div class="list-group-item d-flex justify-content-between align-items-start">
            <div>
                <a class="fw-semibold text-decoration-none" href="<?= url('learn/forum/post.php?id=' . $p['id']) ?>">
                    <?php if ($p['is_pinned']): ?><i class="bi bi-pin-angle-fill text-danger"></i><?php endif; ?>
                    <?= e($p['title']) ?></a>
                <div class="small text-muted"><?= e($p['full_name']) ?>
                    <?php if ($p['role'] !== 'student' && $p['role'] !== 'employee'): ?><span class="badge bg-info"><?= role_label($p['role']) ?></span><?php endif; ?>
                    · <?= time_ago($p['created_at']) ?></div>
            </div>
            <div class="text-nowrap">
                <span class="badge bg-secondary"><i class="bi bi-chat"></i> <?= (int) $p['comment_count'] ?></span>
                <?php if (can_manage_course($course)): ?>
                    <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="pin"><input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                        <button class="btn btn-sm btn-link p-0 ms-2" title="Ghim / bỏ ghim"><i class="bi bi-pin"></i></button></form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$posts): ?><div class="list-group-item text-muted">Chưa có bài viết nào. Hãy là người đầu tiên!</div><?php endif; ?>
</div>

<div class="card shadow-sm"><div class="card-body">
    <h5>Đăng bài mới</h5>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <input name="title" class="form-control mb-2" placeholder="Tiêu đề" required>
        <textarea name="content" class="form-control mb-2" rows="4" placeholder="Nội dung" required></textarea>
        <button class="btn btn-primary">Đăng bài</button>
    </form>
</div></div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
