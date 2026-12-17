<?php
/** TỔNG HỢP CHẤM CÔNG (HR): theo ngày — ai đi làm / muộn / sớm / vắng, sửa giờ thủ công */
require_once __DIR__ . '/../includes/init.php';
require_permission('attendance.manage');

$date = valid_date(input('date')) ?: date('Y-m-d');
$dep = input_int('dep');

if (is_post() && input('action') === 'fix') {
    $u = input_int('user_id'); $d = valid_date(input('work_date'));
    $in = valid_time(input('check_in')); $out = valid_time(input('check_out')); $note = mb_substr(input('note'), 0, 255) ?: null;
    if ($u && $d) {
        $shift = q_one('SELECT s.* FROM work_schedules w JOIN shifts s ON s.id = w.shift_id WHERE w.user_id = ? AND w.work_date = ?', [$u, $d]);
        $late = $early = 0;
        if ($shift && $in) $late = max(0, (int) floor((strtotime("$d $in") - strtotime("$d {$shift['start_time']}")) / 60) - (int) $shift['grace_minutes']);
        if ($shift && $out && $shift['end_time'] > $shift['start_time']) $early = max(0, (int) floor((strtotime("$d {$shift['end_time']}") - strtotime("$d $out")) / 60) - (int) $shift['grace_minutes']);
        q('INSERT INTO attendance (user_id, work_date, check_in, check_out, late_minutes, early_minutes, note) VALUES (?,?,?,?,?,?,?)
           ON DUPLICATE KEY UPDATE check_in = VALUES(check_in), check_out = VALUES(check_out), late_minutes = VALUES(late_minutes), early_minutes = VALUES(early_minutes), note = VALUES(note)',
          [$u, $d, $in ? "$d $in" : null, $out ? "$d $out" : null, $late, $early, $note]);
        log_activity('attendance', "HR chỉnh công user #$u ngày $d");
        flash('success', 'Đã cập nhật chấm công.');
    }
    redirect('attendance/manage.php?' . http_build_query(['date' => $date, 'dep' => $dep ?: '']));
}

$rows = q_all("SELECT u.id, u.full_name, u.employee_code, d.name AS dep_name, s.name AS shift_name, s.start_time, s.end_time, a.check_in, a.check_out, a.late_minutes, a.early_minutes, a.note,
        EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.user_id = u.id AND lr.status = 'APPROVED' AND ? BETWEEN lr.from_date AND lr.to_date) AS on_leave
    FROM users u LEFT JOIN departments d ON d.id = u.department_id
    LEFT JOIN work_schedules w ON w.user_id = u.id AND w.work_date = ? LEFT JOIN shifts s ON s.id = w.shift_id
    LEFT JOIN attendance a ON a.user_id = u.id AND a.work_date = ?
    WHERE u.status = 'active' AND (w.id IS NOT NULL OR a.id IS NOT NULL)" . ($dep ? ' AND u.department_id = ?' : '') . ' ORDER BY d.name, u.full_name',
    $dep ? [$date, $date, $date, $dep] : [$date, $date, $date]);
$deps = q_all('SELECT id, name FROM departments ORDER BY name');
$isPast = $date < date('Y-m-d');

$pageTitle = 'Tổng hợp chấm công';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><h3 class="mb-0"><i class="bi bi-clipboard-check text-primary"></i> Tổng hợp chấm công</h3>
<form class="d-flex gap-2" method="get"><input type="date" name="date" value="<?= $date ?>" class="form-control" onchange="this.form.submit()">
    <select name="dep" class="form-select" onchange="this.form.submit()"><option value="">Mọi phòng ban</option><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>" <?= $dep == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></form></div>
<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Nhân viên</th><th>Phòng ban</th><th>Ca</th><th>Vào</th><th>Ra</th><th>Tình trạng</th><th>Ghi chú</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r):
        if ($r['check_in']) { $st = $r['late_minutes'] ? ['Đi muộn ' . $r['late_minutes'] . "'", 'warning text-dark'] : ['Đúng giờ', 'success']; if ($r['early_minutes']) $st = ['Về sớm ' . $r['early_minutes'] . "'", 'secondary']; if (!$r['check_out'] && $isPast) $st = ['Thiếu lượt ra', 'danger']; }
        elseif ($r['on_leave']) $st = ['Nghỉ phép', 'info text-dark'];
        else $st = [($isPast || ($date === date('Y-m-d') && $r['start_time'] && $r['start_time'] <= date('H:i:s'))) ? 'Vắng mặt' : 'Chưa đến giờ', ($isPast || $date === date('Y-m-d')) ? 'danger' : 'light text-dark']; ?>
        <tr><td><strong><?= e($r['full_name']) ?></strong><br><small class="text-muted"><?= e($r['employee_code']) ?></small></td><td><?= e($r['dep_name'] ?? '—') ?></td>
            <td><?= e($r['shift_name'] ?? '—') ?><br><small class="text-muted"><?= $r['start_time'] ? fmt_time($r['start_time']) . '–' . fmt_time($r['end_time']) : '' ?></small></td>
            <td><?= $r['check_in'] ? date('H:i', strtotime($r['check_in'])) : '—' ?></td><td><?= $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : '—' ?></td>
            <td><span class="badge bg-<?= $st[1] ?>"><?= e($st[0]) ?></span></td><td class="small"><?= e($r['note']) ?></td>
            <td><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#fixModal" data-u="<?= $r['id'] ?>" data-n="<?= e($r['full_name']) ?>" data-in="<?= $r['check_in'] ? date('H:i', strtotime($r['check_in'])) : '' ?>" data-out="<?= $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : '' ?>" data-note="<?= e($r['note']) ?>"><i class="bi bi-pencil"></i></button></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Không có ai được xếp ca / chấm công trong ngày này.</td></tr><?php endif; ?></tbody></table></div></div>

<div class="modal fade" id="fixModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?>
    <input type="hidden" name="action" value="fix"><input type="hidden" name="user_id" id="fu"><input type="hidden" name="work_date" value="<?= $date ?>"><input type="hidden" name="date" value="<?= $date ?>"><input type="hidden" name="dep" value="<?= $dep ?>">
    <div class="modal-header"><h5 class="modal-title">Chỉnh chấm công — <span id="fn"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="row g-2"><div class="col"><label class="form-label">Giờ vào</label><input type="time" name="check_in" id="fi" class="form-control"></div><div class="col"><label class="form-label">Giờ ra</label><input type="time" name="check_out" id="fo" class="form-control"></div></div>
        <label class="form-label mt-2">Ghi chú (vd: quên chấm công, đã xác nhận)</label><input name="note" id="fnote" class="form-control" maxlength="255"></div>
    <div class="modal-footer"><button class="btn btn-primary">Lưu</button></div></form></div></div>
<script>
document.getElementById('fixModal').addEventListener('show.bs.modal', e => { const b = e.relatedTarget;
    fu.value = b.dataset.u; fn.textContent = b.dataset.n; fi.value = b.dataset.in; fo.value = b.dataset.out; fnote.value = b.dataset.note; });
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
