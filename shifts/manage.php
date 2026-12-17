<?php
/** DANH MỤC CA LÀM VIỆC: giờ bắt đầu/kết thúc, nghỉ giữa ca, dung sai trễ/sớm, định biên */
require_once __DIR__ . '/../includes/init.php';
require_permission('shift.manage');

if (is_post()) {
    $a = input('action'); $id = input_int('id');
    if ($a === 'save') {
        $name = mb_substr(input('name'), 0, 80); $st = valid_time(input('start_time')); $en = valid_time(input('end_time'));
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', input('color')) ? input('color') : '#0d6efd';
        $min = max(0, input_int('min_staff')); $max = max(0, input_int('max_staff'));
        if ($name === '' || !$st || !$en) flash('danger', 'Nhập tên ca và giờ bắt đầu / kết thúc hợp lệ.');
        elseif ($max && $max < $min) flash('danger', 'Định biên tối đa phải ≥ tối thiểu.');
        else {
            $p = [$name, $st, $en, max(0, input_int('break_minutes')), max(0, input_int('grace_minutes')), $min, $max, $color, input('is_active') === '1' ? 1 : 0];
            if ($id) { q('UPDATE shifts SET name=?, start_time=?, end_time=?, break_minutes=?, grace_minutes=?, min_staff=?, max_staff=?, color=?, is_active=? WHERE id=?', [...$p, $id]); }
            else     { q('INSERT INTO shifts (name, start_time, end_time, break_minutes, grace_minutes, min_staff, max_staff, color, is_active) VALUES (?,?,?,?,?,?,?,?,?)', $p); }
            log_activity('shift_change', ($id ? 'Sửa' : 'Thêm') . " ca làm: $name");
            flash('success', 'Đã lưu ca làm.');
        }
    } elseif ($a === 'delete') {
        if (q_val('SELECT 1 FROM work_schedules WHERE shift_id = ? LIMIT 1', [$id]) || q_val('SELECT 1 FROM shift_requests WHERE shift_id = ? LIMIT 1', [$id])) flash('danger', 'Ca đang được dùng trong lịch/đơn — hãy tắt "Đang dùng" thay vì xóa.');
        else { q('DELETE FROM shifts WHERE id = ?', [$id]); log_activity('shift_change', "Xóa ca #$id"); flash('success', 'Đã xóa ca.'); }
    }
    redirect('shifts/manage.php');
}

$shifts = q_all('SELECT * FROM shifts ORDER BY start_time');
$edit = input_int('edit') ? q_one('SELECT * FROM shifts WHERE id = ?', [input_int('edit')]) : null;
$v = fn($k, $d = '') => e($edit[$k] ?? $d);

$pageTitle = 'Danh mục ca làm';
require BASE_PATH . '/includes/header.php';
?>
<h3><i class="bi bi-clock text-primary"></i> Danh mục ca làm việc</h3>
<div class="row g-4">
    <div class="col-lg-7"><div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Ca</th><th>Giờ</th><th>Nghỉ</th><th>Dung sai</th><th>Định biên</th><th></th></tr></thead><tbody>
        <?php foreach ($shifts as $s): ?>
            <tr class="<?= $s['is_active'] ? '' : 'text-muted' ?>"><td><span class="shift-dot" style="background:<?= e($s['color']) ?>"></span><strong><?= e($s['name']) ?></strong><?= $s['is_active'] ? '' : ' <span class="badge bg-secondary">tắt</span>' ?></td>
                <td><?= fmt_time($s['start_time']) ?>–<?= fmt_time($s['end_time']) ?><?= $s['end_time'] <= $s['start_time'] ? ' <span class="badge bg-dark">qua đêm</span>' : '' ?></td>
                <td><?= $s['break_minutes'] ?>'</td><td><?= $s['grace_minutes'] ?>'</td><td><?= $s['min_staff'] ?> – <?= $s['max_staff'] ?: '∞' ?></td>
                <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?edit=<?= $s['id'] ?>"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline" onsubmit="return confirm('Xóa ca này?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $s['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
        <?php endforeach; ?></tbody></table></div></div></div>
    <div class="col-lg-5"><form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
        <h5><?= $edit ? 'Sửa ca' : 'Thêm ca' ?></h5><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <label class="form-label">Tên ca</label><input name="name" class="form-control mb-2" required maxlength="80" value="<?= $v('name') ?>">
        <div class="row g-2 mb-2"><div class="col"><label class="form-label">Bắt đầu</label><input type="time" name="start_time" class="form-control" required value="<?= e(substr($edit['start_time'] ?? '08:00', 0, 5)) ?>"></div>
            <div class="col"><label class="form-label">Kết thúc</label><input type="time" name="end_time" class="form-control" required value="<?= e(substr($edit['end_time'] ?? '17:00', 0, 5)) ?>"></div></div>
        <div class="form-text mb-2">Giờ kết thúc ≤ giờ bắt đầu = ca qua đêm.</div>
        <div class="row g-2 mb-2"><div class="col"><label class="form-label">Nghỉ giữa ca (phút)</label><input type="number" min="0" name="break_minutes" class="form-control" value="<?= (int) ($edit['break_minutes'] ?? 60) ?>"></div>
            <div class="col"><label class="form-label">Dung sai trễ/sớm (phút)</label><input type="number" min="0" name="grace_minutes" class="form-control" value="<?= (int) ($edit['grace_minutes'] ?? 5) ?>"></div></div>
        <div class="row g-2 mb-2"><div class="col"><label class="form-label">Định biên tối thiểu</label><input type="number" min="0" name="min_staff" class="form-control" value="<?= (int) ($edit['min_staff'] ?? 0) ?>"></div>
            <div class="col"><label class="form-label">Tối đa (0 = không giới hạn)</label><input type="number" min="0" name="max_staff" class="form-control" value="<?= (int) ($edit['max_staff'] ?? 0) ?>"></div></div>
        <div class="row g-2 mb-3 align-items-end"><div class="col-4"><label class="form-label">Màu</label><input type="color" name="color" class="form-control form-control-color" value="<?= $v('color', '#0d6efd') ?>"></div>
            <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="act">Đang dùng</label></div></div></div>
        <div class="d-flex gap-2"><button class="btn btn-primary">Lưu</button><?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= url('shifts/manage.php') ?>">Hủy</a><?php endif; ?></div>
    </form></div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
