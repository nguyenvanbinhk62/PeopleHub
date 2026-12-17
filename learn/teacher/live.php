<?php
/** Giảng viên lên lịch lớp trực tuyến (Zoom / Google Meet / phòng họp nội bộ) cho 1 khóa học */
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');
$cid = input_int('course_id');
$course = course_or_deny($cid, true);
$errors = [];

if (is_post()) {
    $a = input('action');
    if ($a === 'delete') {
        q('DELETE FROM live_sessions WHERE id = ? AND course_id = ?', [input_int('id'), $cid]);
        flash('success', 'Đã xóa buổi học.');
        redirect('learn/teacher/live.php?course_id=' . $cid);
    }
    if ($a === 'add') {
        $title = input('title'); $platform = array_key_exists(input('platform'), LIVE_PLATFORMS) ? input('platform') : 'other';
        $link = input('join_url'); $desc = input('description');
        $start = strtotime(str_replace('T', ' ', input('start_at'))); $dur = max(5, min(600, input_int('duration', 60)));
        if ($title === '') $errors[] = 'Nhập tiêu đề buổi học.';
        if (!$start) $errors[] = 'Chọn thời gian bắt đầu.';
        if ($platform !== 'internal') {
            if (!preg_match('~^https?://\S+$~i', $link)) $errors[] = 'Dán đường link phòng họp (bắt đầu bằng https://).';
            elseif ($platform === 'other') $platform = detect_platform($link);
        } else $link = '';
        if (!$errors) {
            $sendMail = input('send_email') === '1';      // công tắc gửi email (mặc định tắt)
            q('INSERT INTO live_sessions (course_id, title, description, platform, join_url, start_at, end_at, send_email, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
              [$cid, $title, $desc, $platform, $link ?: null, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $start + $dur * 60), $sendMail ? 1 : 0, current_user_id()]);
            $sid = (int) db()->lastInsertId();
            foreach (q_all('SELECT user_id FROM enrollments WHERE course_id = ?', [$cid]) as $en) {
                notify((int) $en['user_id'], 'Lớp trực tuyến mới: "' . $title . '" (' . $course['title'] . ') lúc ' . date('H:i d/m/Y', $start),
                       url('learn/schedule.php?session=' . $sid), 'live', "live$sid:new");
            }
            if ($sendMail) {   // chuyển sang bước chọn hộp thư và bấm gửi
                flash('success', 'Đã lên lịch và thông báo trên hệ thống. Chọn hộp thư bên dưới để gửi thêm email cho học viên.');
                redirect('learn/teacher/live.php?course_id=' . $cid . '&mail=' . $sid);
            }
            flash('success', 'Đã lên lịch và gửi thông báo cho học viên.');
            redirect('learn/teacher/live.php?course_id=' . $cid);
        }
    }
}

// Bước gửi email bằng hộp thư của chính người dùng (trình duyệt đang đăng nhập)
$mailSes = null; $mailTo = [];
if (input_int('mail')) {
    $mailSes = q_one('SELECT * FROM live_sessions WHERE id = ? AND course_id = ?', [input_int('mail'), $cid]);
    if ($mailSes) $mailTo = array_column(q_all("SELECT DISTINCT u.email FROM enrollments en JOIN users u ON u.id = en.user_id
                                                WHERE en.course_id = ? AND u.status = 'active' AND u.email <> ''", [$cid]), 'email');
}
$nowS = date('Y-m-d H:i:s');
$upcoming = q_all('SELECT * FROM live_sessions WHERE course_id = ? AND end_at >= ? ORDER BY start_at', [$cid, $nowS]);
$past = q_all('SELECT * FROM live_sessions WHERE course_id = ? AND end_at < ? ORDER BY start_at DESC LIMIT 10', [$cid, $nowS]);
$pageTitle = 'Lớp trực tuyến';
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-3"><a href="<?= url('learn/teacher/lessons.php?course_id=' . $cid) ?>">&larr; Quản lý khóa học</a></nav>
<h3><i class="bi bi-camera-video"></i> Lớp trực tuyến — <?= e($course['title']) ?></h3>
<?php if ($mailSes): ?>
<?php
    $mText = 'Chào các bạn,' . "\n\n" . 'Lớp trực tuyến mới của khóa học "' . $course['title'] . '":' . "\n"
           . '- Buổi học: ' . $mailSes['title'] . "\n"
           . '- Thời gian: ' . date('H:i d/m/Y', strtotime($mailSes['start_at'])) . ' – ' . date('H:i', strtotime($mailSes['end_at'])) . "\n"
           . '- Nền tảng: ' . (LIVE_PLATFORMS[$mailSes['platform']][0] ?? 'Khác') . "\n"
           . ($mailSes['description'] ? '- Nội dung: ' . $mailSes['description'] . "\n" : '')
           . ($mailSes['platform'] !== 'internal' && $mailSes['join_url'] ? '- Link tham gia: ' . $mailSes['join_url'] . "\n" : '')
           . "\n" . 'Xem lịch học trên hệ thống: ';
?>
<div class="card border-success shadow-sm mb-4" id="mailPanel"
     data-emails="<?= e(json_encode(array_values($mailTo))) ?>"
     data-subject="<?= e('[' . $course['title'] . '] Lớp trực tuyến: ' . $mailSes['title'] . ' — ' . date('H:i d/m/Y', strtotime($mailSes['start_at']))) ?>"
     data-body="<?= e($mText) ?>" data-link="<?= e(url('learn/schedule.php?session=' . $mailSes['id'])) ?>">
    <div class="card-body">
        <h5><i class="bi bi-envelope-paper text-success"></i> Gửi email: <?= e($mailSes['title']) ?></h5>
        <?php if (!$mailTo): ?>
            <div class="text-muted">Khóa học chưa có học viên nào (có email) để gửi.</div>
        <?php else: ?>
            <p class="small text-muted mb-2">Sẽ gửi tới <strong><?= count($mailTo) ?></strong> học viên đã ghi danh (địa chỉ nằm ở mục <em>Bcc</em> nên học viên không thấy email của nhau). Thư được gửi bằng <strong>hộp thư bạn đang đăng nhập</strong> trên trình duyệt — bạn kiểm tra nội dung rồi bấm <em>Send/Gửi</em> trong cửa sổ thư.</p>
            <div class="row g-2 align-items-center">
                <div class="col-auto"><select id="mailProvider" class="form-select">
                    <option value="gmail">Gmail</option>
                    <option value="outlook">Outlook / Microsoft 365 (cơ quan)</option>
                    <option value="outlook_live">Outlook.com / Hotmail</option>
                    <option value="yahoo">Yahoo Mail</option>
                    <option value="mailto">Ứng dụng mail mặc định của máy</option>
                </select></div>
                <div class="col-auto"><button type="button" class="btn btn-success" id="mailSend"><i class="bi bi-send"></i> Gửi</button></div>
                <div class="col-auto" id="mailGroups"></div>
            </div>
            <div class="form-text" id="mailHint"></div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    const box = document.getElementById('mailPanel'); const sel = document.getElementById('mailProvider'); if (!box || !sel) return;
    const emails = JSON.parse(box.dataset.emails), subject = box.dataset.subject, GROUP = 40;   // chia nhóm để link không quá dài
    const body = box.dataset.body + location.origin + box.dataset.link;
    try { if (localStorage.getItem('mailProvider')) sel.value = localStorage.getItem('mailProvider'); } catch (e) {}
    const groups = []; for (let i = 0; i < emails.length; i += GROUP) groups.push(emails.slice(i, i + GROUP));
    const build = (list) => {
        const bcc = encodeURIComponent(list.join(',')), su = encodeURIComponent(subject), bd = encodeURIComponent(body);
        switch (sel.value) {
            case 'outlook':      return `https://outlook.office.com/mail/deeplink/compose?bcc=${bcc}&subject=${su}&body=${bd}`;
            case 'outlook_live': return `https://outlook.live.com/mail/0/deeplink/compose?bcc=${bcc}&subject=${su}&body=${bd}`;
            case 'yahoo':        return `https://compose.mail.yahoo.com/?bcc=${bcc}&subject=${su}&body=${bd}`;
            case 'mailto':       return `mailto:?bcc=${bcc}&subject=${su}&body=${bd}`;
            default:             return `https://mail.google.com/mail/?view=cm&fs=1&bcc=${bcc}&su=${su}&body=${bd}`;
        }
    };
    const open = (list) => { try { localStorage.setItem('mailProvider', sel.value); } catch (e) {} if (sel.value === 'mailto') location.href = build(list); else window.open(build(list), '_blank', 'noopener'); };
    const hint = document.getElementById('mailHint'), gbox = document.getElementById('mailGroups');
    if (groups.length > 1) {
        hint.textContent = 'Danh sách dài nên được chia ' + groups.length + ' nhóm (mỗi nhóm tối đa ' + GROUP + ' người). Bấm lần lượt từng nhóm:';
        document.getElementById('mailSend').classList.add('d-none');
        groups.forEach((g, i) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-outline-success me-1'; b.textContent = 'Nhóm ' + (i + 1) + ' (' + g.length + ')'; b.onclick = () => open(g); gbox.appendChild(b); });
    } else document.getElementById('mailSend').onclick = () => open(groups[0]);
})();
</script>
<?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card shadow-sm"><div class="card-body">
            <h5>Lên lịch buổi học mới</h5>
            <form method="post" class="row g-2" id="liveForm">
                <?= csrf_field() ?><input type="hidden" name="action" value="add">
                <div class="col-12"><input name="title" class="form-control" placeholder="Tiêu đề (vd: Buổi 3 — Kết nối MySQL)" required value="<?= e($_POST['title'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label small mb-0">Bắt đầu</label><input type="datetime-local" name="start_at" class="form-control" required value="<?= e($_POST['start_at'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label small mb-0">Thời lượng (phút)</label><input type="number" name="duration" class="form-control" min="5" max="600" value="<?= (int) ($_POST['duration'] ?? 60) ?>"></div>
                <div class="col-12"><label class="form-label small mb-0">Nền tảng</label>
                    <select name="platform" id="plat" class="form-select">
                        <?php foreach (LIVE_PLATFORMS as $k => $p): ?><option value="<?= $k ?>"><?= e($p[0]) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="col-12" id="linkBox">
                    <label class="form-label small mb-0">Link phòng họp</label>
                    <input name="join_url" id="joinUrl" class="form-control" placeholder="https://meet.google.com/abc-defg-hij  hoặc  https://zoom.us/j/123456789" value="<?= e($_POST['join_url'] ?? '') ?>">
                    <div class="form-text">Tạo phòng nhanh:
                        <a href="https://meet.new" target="_blank" rel="noopener">Google Meet</a> ·
                        <a href="https://zoom.us/meeting/schedule" target="_blank" rel="noopener">Zoom</a> — tạo xong rồi dán link vào đây.</div>
                </div>
                <div class="col-12 d-none" id="internalNote"><div class="alert alert-info py-2 small mb-0">Dùng chức năng gọi/họp video có sẵn trong <strong>Chat lớp</strong> của khóa học. Học viên bấm "Tham gia" sẽ vào chat lớp, rồi bấm nút 📹 để họp (có chia sẻ màn hình).</div></div>
                <div class="col-12"><textarea name="description" class="form-control" rows="2" placeholder="Nội dung / tài liệu cần chuẩn bị (tùy chọn)"><?= e($_POST['description'] ?? '') ?></textarea></div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="sendEmail" name="send_email" value="1" <?= input('send_email') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="sendEmail"><i class="bi bi-envelope"></i> Gửi thêm email thông báo cho học viên</label>
                    </div>
                    <div class="form-text">Mặc định <strong>tắt</strong>: chỉ thông báo trong web app. Bật: sau khi lưu, chọn hộp thư (Gmail, Outlook...) để gửi email tới các học viên đã ghi danh.</div>
                </div>
                <div class="col-12"><button class="btn btn-success w-100">Lên lịch &amp; thông báo học viên</button></div>
            </form>
        </div></div>
    </div>
    <div class="col-lg-7">
        <h5>Sắp diễn ra</h5>
        <div class="list-group mb-4 shadow-sm">
            <?php foreach ($upcoming as $l): ?>
                <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                    <div><div class="fw-semibold"><?= e($l['title']) ?></div>
                        <div class="small text-muted"><?= date('H:i d/m/Y', strtotime($l['start_at'])) ?> – <?= date('H:i', strtotime($l['end_at'])) ?> · <?= e(LIVE_PLATFORMS[$l['platform']][0] ?? 'Khác') ?><?php if (!empty($l['send_email'])): ?> · <i class="bi bi-envelope-check text-success" title="Đã gửi kèm email"></i><?php endif; ?></div></div>
                    <div class="d-flex gap-1"><a class="btn btn-sm btn-outline-success" href="<?= url('learn/teacher/live.php?course_id=' . $cid . '&mail=' . $l['id']) ?>" title="Gửi email cho học viên"><i class="bi bi-envelope"></i></a>
                    <form method="post" onsubmit="return confirm('Xóa buổi học này?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $l['id'] ?>"><button class="btn btn-sm btn-outline-danger">Xóa</button></form></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$upcoming): ?><div class="list-group-item text-muted">Chưa có buổi học nào được lên lịch.</div><?php endif; ?>
        </div>
        <?php if ($past): ?><h6 class="text-muted">Đã diễn ra</h6><ul class="list-unstyled small text-muted"><?php foreach ($past as $l): ?><li><?= date('d/m/Y H:i', strtotime($l['start_at'])) ?> — <?= e($l['title']) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
</div>
<script>
(function () {
    const plat = document.getElementById('plat'), url = document.getElementById('joinUrl');
    const sync = () => { const internal = plat.value === 'internal'; document.getElementById('linkBox').classList.toggle('d-none', internal); document.getElementById('internalNote').classList.toggle('d-none', !internal); url.required = !internal; };
    plat.addEventListener('change', sync);
    url.addEventListener('input', () => { if (/meet\.google\.com/i.test(url.value)) plat.value = 'meet'; else if (/zoom\.us|zoomgov\.com/i.test(url.value)) plat.value = 'zoom'; });
    sync();
})();
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
