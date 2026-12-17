<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('forum.post');

$post = q_one('SELECT p.*, u.full_name, u.avatar, u.role FROM forum_posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?', [input_int('id')]);
if (!$post) deny('Không tìm thấy bài viết.');
$course = course_or_deny((int) $post['course_id'], false);
$isMod = can_manage_course($course);

if (is_post()) {
    $action = input('action');
    if ($action === 'comment' && input('content') !== '') {
        q('INSERT INTO forum_comments (post_id, user_id, content) VALUES (?,?,?)', [$post['id'], current_user_id(), input('content')]);
        if ((int) $post['user_id'] !== current_user_id()) {
            notify((int) $post['user_id'], $_SESSION['name'] . ' đã bình luận bài "' . $post['title'] . '"', url('learn/forum/post.php?id=' . $post['id']), 'forum');
        }
    } elseif ($action === 'delete_comment') {
        // Chủ bình luận hoặc giảng viên/admin mới được xóa
        $c = q_one('SELECT * FROM forum_comments WHERE id = ? AND post_id = ?', [input_int('comment_id'), $post['id']]);
        if ($c && ($isMod || (int) $c['user_id'] === current_user_id())) q('DELETE FROM forum_comments WHERE id = ?', [$c['id']]);
    } elseif ($action === 'delete_post' && ($isMod || (int) $post['user_id'] === current_user_id())) {
        q('DELETE FROM forum_posts WHERE id = ?', [$post['id']]);
        flash('success', 'Đã xóa bài viết.');
        redirect('learn/forum/index.php?course_id=' . $course['id']);
    }
    redirect('learn/forum/post.php?id=' . $post['id']);
}

$comments = q_all('SELECT c.*, u.full_name, u.avatar, u.role FROM forum_comments c JOIN users u ON u.id = c.user_id WHERE c.post_id = ? ORDER BY c.created_at', [$post['id']]);

$pageTitle = $post['title'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/forum/index.php?course_id=' . $course['id']) ?>">&larr; Diễn đàn <?= e($course['title']) ?></a></nav>
<div class="card shadow-sm mb-3"><div class="card-body">
    <div class="d-flex align-items-center mb-2">
        <img src="<?= avatar_url($post) ?>" class="rounded-circle me-2" width="40" height="40" alt="">
        <div><strong><?= e($post['full_name']) ?></strong><div class="small text-muted"><?= time_ago($post['created_at']) ?></div></div>
        <?php if ($isMod || (int) $post['user_id'] === current_user_id()): ?>
            <form method="post" class="ms-auto" onsubmit="return confirm('Xóa bài viết?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_post">
                <button class="btn btn-sm btn-outline-danger">Xóa</button></form>
        <?php endif; ?>
    </div>
    <h4><?= e($post['title']) ?></h4>
    <p class="mb-0"><?= nl2br(e($post['content'])) ?></p>
</div></div>

<h6><?= count($comments) ?> bình luận</h6>
<?php foreach ($comments as $c): ?>
    <div class="d-flex mb-3">
        <img src="<?= avatar_url($c) ?>" class="rounded-circle me-2" width="32" height="32" alt="">
        <div class="bg-white border rounded p-2 flex-grow-1">
            <div class="small"><strong><?= e($c['full_name']) ?></strong>
                <?php if ($c['role'] !== 'student' && $c['role'] !== 'employee'): ?><span class="badge bg-info"><?= role_label($c['role']) ?></span><?php endif; ?>
                <span class="text-muted">· <?= time_ago($c['created_at']) ?></span>
                <?php if ($isMod || (int) $c['user_id'] === current_user_id()): ?>
                    <form method="post" class="d-inline float-end"><?= csrf_field() ?><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="comment_id" value="<?= $c['id'] ?>">
                        <button class="btn btn-sm btn-link text-danger p-0">xóa</button></form>
                <?php endif; ?>
            </div>
            <?= nl2br(e($c['content'])) ?>
        </div>
    </div>
<?php endforeach; ?>

<form method="post" class="mt-3">
    <?= csrf_field() ?><input type="hidden" name="action" value="comment">
    <textarea name="content" class="form-control mb-2" rows="3" placeholder="Viết bình luận..." required></textarea>
    <button class="btn btn-primary">Gửi bình luận</button>
</form>
<?php require BASE_PATH . '/includes/footer.php'; ?>
