<?php
/** LỊCH LÀM VIỆC THEO TUẦN: xem ca theo phòng ban, HR phân ca trực tiếp, kiểm tra định biên */
require_once __DIR__ . '/../includes/init.php';
require_login();
$me = current_user();
$editScope = schedule_edit_scope();                    // null = mọi bộ phận (admin/HR) | mảng bộ phận được cấp quyền | [] không có quyền
$canEdit = $editScope === null || $editScope !== [];  // có quyền xếp ca (ít nhất cho 1 bộ phận)
$canIo = can_import_export_schedule();
$canOverrideLock = schedule_can_override_lock();      // chỉ HR/Admin sửa được ca đã được cấp trên duyệt
$todayStr = date('Y-m-d');

$ws = valid_date(input('week')) ?: date('Y-m-d');
$monday = date('Y-m-d', strtotime('monday this week', strtotime($ws)));
$days = []; for ($i = 0; $i < 7; $i++) $days[] = date('Y-m-d', strtotime("$monday +$i day"));
if ($editScope === null) $dep = input_int('dep');                                   // admin/HR: chọn tự do
elseif ($editScope !== []) {                                                          // người được cấp quyền: chỉ bộ phận trong phạm vi
    $dep = input_int('dep');
    if (!in_array($dep, $editScope, true)) $dep = in_array((int) ($me['department_id'] ?? 0), $editScope, true) ? (int) $me['department_id'] : (int) $editScope[0];
} else $dep = (int) ($me['department_id'] ?? 0);
$depEditable = $canEdit && ($editScope === null || in_array($dep, $editScope, true)); // bộ phận đang xem có sửa được không

if (is_post() && $canEdit) {
    $a = input('action');
    if ($a === 'assign') {
        $u = input_int('user_id'); $d = valid_date(input('work_date')); $s = input_int('shift_id');
        $uDep = $u ? q_val("SELECT department_id FROM users WHERE id = ? AND status = 'active'", [$u]) : false;
        if ($uDep === false || !$d) { if (is_ajax()) json_response(['ok' => false, 'error' => 'Dữ liệu không hợp lệ.']); }
        elseif (!schedule_in_scope($editScope, $uDep ? (int) $uDep : null)) { if (is_ajax()) json_response(['ok' => false, 'error' => 'Bạn không có quyền chia lịch cho bộ phận của nhân viên này.'], 403); deny(); }
        elseif ($d < $todayStr) { if (is_ajax()) json_response(['ok' => false, 'error' => 'Không sửa trực tiếp được ngày đã qua. Hãy dùng "Bổ sung ca (nhân sự thêm tay)" để trưởng bộ phận xác nhận.']); }
        elseif (schedule_source_locked(schedule_cell_source($u, $d)) && !$canOverrideLock) {          // ca đã được cấp trên duyệt -> chỉ HR/Admin sửa
            if (is_ajax()) json_response(['ok' => false, 'error' => SCHEDULE_LOCK_MESSAGE]);
            flash('danger', SCHEDULE_LOCK_MESSAGE);
        }
        else {
            if ($s === 0) { q('DELETE FROM work_schedules WHERE user_id = ? AND work_date = ?', [$u, $d]); }
            elseif (q_val('SELECT 1 FROM shifts WHERE id = ? AND is_active = 1', [$s])) {
                // HR/Admin sửa ca đã khóa thì ca vẫn giữ trạng thái khóa (source không bị hạ về 'manual')
                q("INSERT INTO work_schedules (user_id, work_date, shift_id, source) VALUES (?,?,?, 'manual') ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), source = IF(source IN ('request','hr_adjust'), source, 'manual')", [$u, $d, $s]);
            }
            log_activity('schedule_change', "Phân ca user #$u ngày $d → ca #$s");
        }
        if (is_ajax()) json_response(['ok' => true]);
    } elseif ($a === 'copy_next') {
        if ($editScope !== null && !$depEditable) deny('Bạn không có quyền chia lịch cho bộ phận này.');
        $n = q("INSERT IGNORE INTO work_schedules (user_id, work_date, shift_id, source)
                SELECT w.user_id, w.work_date + INTERVAL 7 DAY, w.shift_id, 'manual' FROM work_schedules w
                JOIN users u ON u.id = w.user_id AND u.status = 'active'
                WHERE w.work_date BETWEEN ? AND ? AND w.work_date + INTERVAL 7 DAY >= CURDATE()" . ($dep ? ' AND u.department_id = ?' : ''), $dep ? [$days[0], $days[6], $dep] : [$days[0], $days[6]])->rowCount();
        log_activity('schedule_change', "Sao chép lịch tuần $monday sang tuần kế tiếp ($n dòng)");
        flash('success', "Đã sao chép $n ca sang tuần sau.");
        redirect('shifts/schedule.php?' . http_build_query(['week' => date('Y-m-d', strtotime("$monday +7 day")), 'dep' => $dep ?: '']));
    }
    redirect('shifts/schedule.php?' . http_build_query(['week' => $monday, 'dep' => $dep ?: '']));
}

$shifts = q_all('SELECT * FROM shifts WHERE is_active = 1 ORDER BY start_time');
$shiftById = array_column($shifts, null, 'id');
$deps = schedule_scope_departments($editScope);
$users = q_all("SELECT u.id, u.full_name, u.employee_code, u.department_id FROM users u WHERE u.status = 'active'" . ($dep ? ' AND u.department_id = ?' : '') . ' ORDER BY u.full_name', $dep ? [$dep] : []);
$sched = []; $lockedCell = [];
foreach (q_all('SELECT user_id, work_date, shift_id, source FROM work_schedules WHERE work_date BETWEEN ? AND ?', [$days[0], $days[6]]) as $r) {
    $sched[$r['user_id']][$r['work_date']] = (int) $r['shift_id'];
    if (schedule_source_locked($r['source'])) $lockedCell[$r['user_id']][$r['work_date']] = true;
}
$leaves = [];
foreach (q_all("SELECT user_id, from_date, to_date FROM leave_requests WHERE status = 'APPROVED' AND to_date >= ? AND from_date <= ?", [$days[0], $days[6]]) as $r)
    foreach ($days as $d) if ($d >= $r['from_date'] && $d <= $r['to_date']) $leaves[$r['user_id']][$d] = true;
$count = [];                                          // định biên: [ngày][ca] = số người (toàn công ty / theo bộ lọc)
$visible = array_flip(array_column($users, 'id'));
foreach ($sched as $u => $byDay) if (isset($visible[$u])) foreach ($byDay as $d => $s) $count[$d][$s] = ($count[$d][$s] ?? 0) + 1;

$prev = date('Y-m-d', strtotime("$monday -7 day")); $next = date('Y-m-d', strtotime("$monday +7 day"));
$nav = fn($w) => url('shifts/schedule.php?' . http_build_query(['week' => $w, 'dep' => $dep ?: '']));
$dow = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];

$pageTitle = 'Lịch làm việc';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-calendar-week text-primary"></i> Lịch làm việc</h3>
    <div class="d-flex gap-2 flex-wrap align-items-center">
        <?php if ($canEdit): ?>
        <form method="get" class="d-flex gap-1"><input type="hidden" name="week" value="<?= $monday ?>">
            <select name="dep" class="form-select form-select-sm" onchange="this.form.submit()"><?php if ($editScope === null): ?><option value="">Mọi phòng ban</option><?php endif; ?><?php foreach ($deps as $d): ?><option value="<?= $d['id'] ?>" <?= $dep == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></form>
        <?php endif; ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= $nav($prev) ?>"><i class="bi bi-chevron-left"></i></a>
        <span class="fw-semibold"><?= fmt_date($days[0]) ?> – <?= fmt_date($days[6]) ?></span>
        <a class="btn btn-sm btn-outline-secondary" href="<?= $nav($next) ?>"><i class="bi bi-chevron-right"></i></a>
        <a class="btn btn-sm btn-outline-primary" href="<?= $nav(date('Y-m-d')) ?>">Tuần này</a>
        <?php if ($canIo): ?><a class="btn btn-sm btn-outline-primary" href="<?= url('shifts/schedule_io.php') ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Nhập / xuất</a><?php endif; ?>
        <?php if (has_role('admin', 'hr')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('shifts/manual_add.php') ?>"><i class="bi bi-person-plus"></i> Bổ sung ca</a><?php endif; ?>
        <?php if ($depEditable): ?><form method="post" onsubmit="return confirm('Sao chép lịch tuần này sang tuần sau? (không ghi đè ô đã có ca)')"><?= csrf_field() ?><input type="hidden" name="action" value="copy_next"><input type="hidden" name="week" value="<?= $monday ?>"><input type="hidden" name="dep" value="<?= $dep ?>"><button class="btn btn-sm btn-outline-success"><i class="bi bi-files"></i> Sao chép sang tuần sau</button></form><?php endif; ?>
    </div>
</div>
<div class="mb-2 small"><?php foreach ($shifts as $s): ?><span class="me-3"><span class="shift-dot" style="background:<?= e($s['color']) ?>"></span><?= e($s['name']) ?> (<?= fmt_time($s['start_time']) ?>–<?= fmt_time($s['end_time']) ?>)</span><?php endforeach; ?></div>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-bordered align-middle mb-0 sched">
    <thead><tr><th>Nhân viên</th><?php foreach ($days as $d): ?><th class="<?= $d === date('Y-m-d') ? 'today' : '' ?>"><?= $dow[(int) date('w', strtotime($d))] ?><br><small class="text-muted fw-normal"><?= date('d/m', strtotime($d)) ?></small></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($users as $u): ?>
        <tr><td class="text-nowrap"><strong><?= e($u['full_name']) ?></strong><br><small class="text-muted"><?= e($u['employee_code']) ?></small></td>
        <?php foreach ($days as $d): $sid = $sched[$u['id']][$d] ?? 0; ?>
            <td class="<?= $d === date('Y-m-d') ? 'today' : '' ?>">
                <?php if (!empty($leaves[$u['id']][$d])): ?><span class="badge bg-info text-dark d-block mb-1">Nghỉ phép</span><?php endif; ?>
                <?php $isLocked = !empty($lockedCell[$u['id']][$d]);
                      $cellEdit = $canEdit && $d >= $todayStr && schedule_in_scope($editScope, $u['department_id'] ? (int) $u['department_id'] : null) && (!$isLocked || $canOverrideLock); ?>
                <?php if ($cellEdit): ?>
                    <select class="form-select form-select-sm sched-sel" data-user="<?= $u['id'] ?>" data-date="<?= $d ?>" style="<?= $sid ? 'border-left:5px solid ' . e($shiftById[$sid]['color'] ?? '#ccc') : '' ?>">
                        <option value="0">—</option><?php foreach ($shifts as $s): ?><option value="<?= $s['id'] ?>" <?= $sid == $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
                    </select>
                    <?php if ($isLocked): ?><small class="text-muted" title="Ca đã được cấp trên duyệt — chỉ Nhân sự/Quản trị chỉnh được"><i class="bi bi-lock-fill"></i> đã duyệt</small><?php endif; ?>
                <?php elseif ($sid): ?><span class="shift-chip" style="background:<?= e($shiftById[$sid]['color'] ?? '#6c757d') ?>"><?= e($shiftById[$sid]['name'] ?? '?') ?></span><small class="text-muted"><?= fmt_time($shiftById[$sid]['start_time'] ?? null) ?>–<?= fmt_time($shiftById[$sid]['end_time'] ?? null) ?></small><?php if ($isLocked): ?> <i class="bi bi-lock-fill text-muted" title="Ca đã được cấp trên duyệt — nhân viên tạo đơn Đổi ca để thay đổi; Nhân sự/Quản trị chỉnh trực tiếp được"></i><?php endif; ?>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
            </td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="8" class="text-center text-muted py-4">Không có nhân viên.</td></tr><?php endif; ?>
    </tbody>
    <tfoot class="table-light"><?php foreach ($shifts as $s): if (!$s['min_staff'] && !$s['max_staff']) continue; ?>
        <tr><td class="small"><span class="shift-dot" style="background:<?= e($s['color']) ?>"></span><?= e($s['name']) ?> <span class="text-muted">(<?= $s['min_staff'] ?>–<?= $s['max_staff'] ?: '∞' ?>)</span></td>
        <?php foreach ($days as $d): $n = $count[$d][$s['id']] ?? 0; $low = $n < $s['min_staff']; $over = $s['max_staff'] && $n > $s['max_staff']; ?>
            <td class="small"><span class="badge bg-<?= $over ? 'danger' : ($low ? 'warning text-dark' : 'success') ?>"><?= $n ?></span><?= $low ? ' <span class="text-warning-emphasis">thiếu ' . ($s['min_staff'] - $n) . '</span>' : '' ?><?= $over ? ' <span class="text-danger">vượt ' . ($n - $s['max_staff']) . '</span>' : '' ?></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?></tfoot>
</table></div></div>
<p class="small text-muted mt-2">Dòng cuối: số người theo ca so với định biên (thiếu người hiện màu vàng, vượt định biên màu đỏ).<?= $canEdit ? ' Đổi ô chọn để phân ca ngay — hệ thống lưu tự động. Ngày đã qua không sửa trực tiếp được: dùng "Bổ sung ca" (cần trưởng bộ phận xác nhận).' : '' ?>
    <br><i class="bi bi-lock-fill"></i> Ca đã được cấp trên duyệt bị <strong>khóa</strong>: <?= $canOverrideLock ? 'bạn (Nhân sự/Quản trị) vẫn chỉnh trực tiếp được.' : 'không sửa trực tiếp hay nhập đè được; nhân viên tạo lại đơn "Đổi ca" và chờ duyệt, hoặc nhờ Nhân sự/Quản trị chỉnh.' ?></p>
<?php if ($canEdit): ?>
<script>
document.querySelectorAll('.sched-sel').forEach(sel => sel.addEventListener('change', async () => {
    const r = await apiPost('shifts/schedule.php', { action: 'assign', user_id: sel.dataset.user, work_date: sel.dataset.date, shift_id: sel.value });
    if (r.ok) location.reload(); else alert(r.error || 'Lưu thất bại');
}));
</script>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
