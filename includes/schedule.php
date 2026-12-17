<?php
/**
 * PHÂN QUYỀN CHIA LỊCH LÀM VIỆC + NHẬP/XUẤT LỊCH (CSV) + QUY TẮC "ĐĂNG KÝ TRƯỚC NGÀY LÀM"
 *
 * Quyền chia lịch được cấp theo (tài khoản, bộ phận) ở Quản trị > Phân quyền lịch làm việc
 * (bảng schedule_permissions). Quyền áp dụng cho bộ phận được cấp và mọi bộ phận con.
 *
 *   - Import / Export lịch : CHỈ admin hoặc tài khoản được cấp quyền (đúng bộ phận được cấp).
 *   - Xếp ca trực tiếp     : admin, HR (quyền schedule.manage có sẵn) hoặc tài khoản được cấp quyền.
 *   - Tất cả thao tác trên lịch chỉ áp dụng cho ngày từ HÔM NAY trở đi. Ngày đã qua chỉ bổ sung được
 *     bằng "Bổ sung ca (nhân sự thêm tay)" và phải được trưởng bộ phận xác nhận (shifts/manual_add.php).
 */

/** Chức vụ được coi là "trưởng bộ phận" khi xác nhận ca bổ sung (cột positions.code) */
const SCHEDULE_HEAD_POSITION_CODE = 'TP';
/** Giới hạn file import */
const SCHEDULE_IMPORT_MAX_BYTES = 2097152;   // 2MB
const SCHEDULE_IMPORT_MAX_ROWS  = 2000;
const SCHEDULE_IMPORT_MAX_DAYS  = 93;

/* =====================================================================
 *  PHẠM VI QUYỀN
 * ===================================================================== */

/** Id bộ phận + toàn bộ bộ phận con */
function dept_subtree_ids(int $deptId): array
{
    $all = []; foreach (q_all('SELECT id, parent_id FROM departments') as $r) $all[(int) $r['id']] = $r['parent_id'] ? (int) $r['parent_id'] : 0;
    $ids = [$deptId]; $added = true;
    while ($added) {
        $added = false;
        foreach ($all as $id => $parent) if ($parent && in_array($parent, $ids, true) && !in_array($id, $ids, true)) { $ids[] = $id; $added = true; }
    }
    return $ids;
}

/** Các bộ phận (đã mở rộng bộ phận con) mà tài khoản được cấp quyền chia lịch */
function schedule_granted_depts(int $userId): array
{
    $ids = [];
    foreach (q_all('SELECT department_id FROM schedule_permissions WHERE user_id = ?', [$userId]) as $r)
        $ids = array_merge($ids, dept_subtree_ids((int) $r['department_id']));
    return array_values(array_unique($ids));
}

/** Phạm vi IMPORT/EXPORT: null = mọi bộ phận (admin) | mảng id bộ phận (có thể rỗng = không có quyền) */
function schedule_io_scope(): ?array
{
    if (is_admin()) return null;
    return is_logged_in() ? schedule_granted_depts(current_user_id()) : [];
}

function can_import_export_schedule(): bool
{
    $s = schedule_io_scope();
    return $s === null || $s !== [];
}

/** Phạm vi XẾP CA trực tiếp: null = mọi bộ phận (admin / HR) | mảng id bộ phận */
function schedule_edit_scope(): ?array
{
    if (can('schedule.manage')) return null;
    return is_logged_in() ? schedule_granted_depts(current_user_id()) : [];
}

function schedule_in_scope(?array $scope, ?int $deptId): bool
{
    if ($scope === null) return true;
    return $deptId !== null && $deptId > 0 && in_array($deptId, $scope, true);
}

/** Danh sách bộ phận để chọn trong form (lọc theo phạm vi) */
function schedule_scope_departments(?array $scope): array
{
    $all = q_all('SELECT id, name FROM departments ORDER BY name');
    return $scope === null ? $all : array_values(array_filter($all, fn($d) => in_array((int) $d['id'], $scope, true)));
}

/* =====================================================================
 *  KHÓA CA SAU KHI CẤP TRÊN DUYỆT
 *
 *  Ca nào đã được cấp trên duyệt xong (đơn đăng ký/đổi ca APPROVED, nhập lịch hàng loạt APPROVED,
 *  hoặc ca nhân sự thêm tay đã được trưởng bộ phận xác nhận) thì bị KHÓA:
 *    - Nhân viên / người được cấp quyền chia lịch KHÔNG sửa trực tiếp, không xóa, không ghi đè bằng import được.
 *    - Muốn thay đổi: nhân viên tạo lại đơn "Đổi ca" (Đơn của tôi > Đăng ký / đổi ca) và chờ duyệt lại;
 *      đơn mới được duyệt thì hệ thống tự cập nhật lịch.
 *    - Chỉ Nhân sự (HR) và Quản trị (admin) được chỉnh trực tiếp ca đã khóa (ca vẫn giữ trạng thái khóa).
 *  Cột work_schedules.source quyết định: 'request' | 'hr_adjust' = đã khóa; 'manual' | 'import' = chưa khóa.
 * ===================================================================== */

const SCHEDULE_LOCKED_SOURCES = ['request', 'hr_adjust'];

const SCHEDULE_LOCK_MESSAGE = 'Ca này đã được cấp trên duyệt nên bị khóa. Muốn thay đổi, nhân viên cần tạo lại đơn "Đổi ca" '
    . '(Đơn của tôi → Đăng ký / đổi ca) và chờ duyệt; hoặc nhờ bộ phận Nhân sự / Quản trị chỉnh.';

/** Ca có nguồn $source đã bị khóa chưa? */
function schedule_source_locked(?string $source): bool
{
    return $source !== null && in_array($source, SCHEDULE_LOCKED_SOURCES, true);
}

/** Vai trò $role có được chỉnh ca đã khóa không (admin, HR) */
function schedule_role_can_override_lock(?string $role): bool
{
    $perms = PERMISSIONS[$role ?? ''] ?? [];
    return in_array('*', $perms, true) || in_array('schedule.manage', $perms, true);
}

/** Người đang đăng nhập có được chỉnh ca đã khóa không */
function schedule_can_override_lock(): bool
{
    return schedule_role_can_override_lock(user_role());
}

/** Nguồn hiện tại của ca (user, ngày) hoặc null nếu chưa có ca */
function schedule_cell_source(int $userId, string $date): ?string
{
    $s = q_val('SELECT source FROM work_schedules WHERE user_id = ? AND work_date = ?', [$userId, $date]);
    return ($s === false || $s === null) ? null : (string) $s;
}

/* =====================================================================
 *  QUY TẮC NGÀY ĐĂNG KÝ
 * ===================================================================== */

/** Đơn đăng ký/đổi ca phải gửi TRƯỚC ngày đi làm (ngày làm phải sau hôm nay). */
function shift_request_date_error(?string $workDate, ?string $today = null): ?string
{
    $today = $today ?? date('Y-m-d');
    if (!$workDate) return 'Chọn ngày làm việc hợp lệ.';
    if ($workDate <= $today) {
        return 'Phải đăng ký / đổi ca TRƯỚC ngày đi làm (chọn ngày từ ' . date('d/m/Y', strtotime("$today +1 day")) . '). '
             . 'Đơn gửi trong hoặc sau ngày làm sẽ không được tính — nếu cần bổ sung, nhờ bộ phận Nhân sự thêm tay (cần trưởng bộ phận xác nhận).';
    }
    return null;
}

/**
 * Trưởng bộ phận xác nhận ca bổ sung của $employee:
 *   1) đi ngược chuỗi quản lý trực tiếp, gặp người giữ chức vụ SCHEDULE_HEAD_POSITION_CODE
 *   2) người giữ chức vụ đó trong cùng bộ phận (hoặc bộ phận cha)
 *   3) nếu nhân viên chính là trưởng bộ phận -> quản lý trực tiếp của họ
 * @return int|null  null nếu không tìm được
 */
function resolve_department_head(array $employee): ?int
{
    $posId = (int) q_val('SELECT id FROM positions WHERE code = ?', [SCHEDULE_HEAD_POSITION_CODE]);
    $uid = (int) $employee['id'];
    if ($posId) {
        $cur = $employee['manager_id'] ?? null; $seen = [$uid];
        for ($i = 0; $cur && $i < 15 && !in_array((int) $cur, $seen, true); $i++) {
            $seen[] = (int) $cur;
            $m = q_one('SELECT id, position_id, manager_id, status FROM users WHERE id = ?', [$cur]);
            if (!$m) break;
            if ($m['status'] === 'active' && (int) $m['position_id'] === $posId) return (int) $m['id'];
            $cur = $m['manager_id'];
        }
        if (!empty($employee['department_id'])) {
            $id = q_val("SELECT u.id FROM users u WHERE u.position_id = ? AND u.status = 'active' AND u.id <> ?
                           AND (u.department_id = ? OR u.department_id = (SELECT parent_id FROM departments WHERE id = ?)) ORDER BY u.id LIMIT 1",
                        [$posId, $uid, $employee['department_id'], $employee['department_id']]);
            if ($id) return (int) $id;
        }
    }
    $mgr = (int) ($employee['manager_id'] ?? 0);
    if ($mgr && q_val("SELECT 1 FROM users WHERE id = ? AND status = 'active'", [$mgr])) return $mgr;
    return null;
}

/* =====================================================================
 *  IMPORT / EXPORT CSV (dạng lưới: mỗi dòng 1 nhân viên, mỗi cột 1 ngày)
 * ===================================================================== */

/** Ô giá trị coi là "xóa ca" khi import */
const SCHEDULE_OFF_TOKENS = ['off', '-', 'nghỉ', 'nghi', 'x'];

/** Ngày từ tiêu đề cột: Y-m-d hoặc d/m/Y (Excel tiếng Việt) hoặc d-m-Y */
function schedule_parse_header_date(string $s): ?string
{
    $s = trim($s);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m)) [$y, $mo, $d] = [$m[1], $m[2], $m[3]];
    elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $s, $m)) [$d, $mo, $y] = [$m[1], $m[2], $m[3]];
    else return null;
    return checkdate((int) $mo, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

/** Đọc CSV (UTF-8, có/không BOM; ngăn cách , hoặc ; hoặc tab) -> mảng dòng */
function schedule_read_csv(string $path): array
{
    $raw = (string) file_get_contents($path);
    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
    if (!mb_check_encoding($raw, 'UTF-8')) {
        // Excel cũ có thể lưu Windows-1258/1252: thử chuyển về UTF-8
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1258');
    }
    $first = strtok($raw, "\n") ?: '';
    $delim = ',';
    foreach ([';', "\t"] as $d) if (substr_count($first, $d) > substr_count($first, $delim)) $delim = $d;

    $fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
        if ($r === [null] || !array_filter($r, fn($c) => trim((string) $c) !== '')) continue;   // bỏ dòng trống
        $rows[] = array_map(fn($c) => trim((string) $c), $r);
        if (count($rows) > SCHEDULE_IMPORT_MAX_ROWS + 1) break;
    }
    fclose($fh);
    return $rows;
}

/**
 * Kiểm tra dữ liệu import và lập danh sách thay đổi (CHƯA ghi DB).
 *
 * @param array      $rows    dòng CSV (dòng 0 = tiêu đề: Mã NV | Họ tên | Phòng ban | ngày...)
 * @param array|null $scope   phạm vi bộ phận được phép (null = tất cả)
 * @param string     $today   Y-m-d (để test)
 * @param bool|null  $canOverrideLock  có được sửa ca đã khóa không (null = theo người đăng nhập: chỉ admin/HR)
 * @return array ['changes'=>[['user_id','code','name','date','shift_id'|null,'old_shift_id'|null,'action'=>set|remove]], 'errors'=>[string], 'stats'=>[...]]
 */
function schedule_build_import_plan(array $rows, ?array $scope, ?string $today = null, ?bool $canOverrideLock = null): array
{
    $today = $today ?? date('Y-m-d');
    $canOverrideLock = $canOverrideLock ?? schedule_can_override_lock();
    $res = ['changes' => [], 'errors' => [], 'stats' => ['rows' => 0, 'set' => 0, 'remove' => 0, 'unchanged' => 0, 'skipped' => 0]];
    if (count($rows) < 2) { $res['errors'][] = 'File không có dữ liệu (cần dòng tiêu đề và ít nhất 1 nhân viên).'; return $res; }
    if (count($rows) - 1 > SCHEDULE_IMPORT_MAX_ROWS) { $res['errors'][] = 'File quá nhiều dòng (tối đa ' . SCHEDULE_IMPORT_MAX_ROWS . ' nhân viên).'; return $res; }

    // --- Tiêu đề: tìm cột ngày ---
    $dateCols = [];
    foreach ($rows[0] as $i => $h) {
        if ($i === 0) continue;
        $d = schedule_parse_header_date((string) $h);
        if ($d) {
            if (in_array($d, $dateCols, true)) { $res['errors'][] = "Tiêu đề: ngày $d bị lặp ở nhiều cột."; return $res; }
            $dateCols[$i] = $d;
        }
    }
    if (!$dateCols) { $res['errors'][] = 'Không tìm thấy cột ngày trong dòng tiêu đề (dạng 2026-12-07 hoặc 07/12/2026). Hãy dùng file xuất từ hệ thống làm mẫu.'; return $res; }
    if (count($dateCols) > SCHEDULE_IMPORT_MAX_DAYS) { $res['errors'][] = 'Tối đa ' . SCHEDULE_IMPORT_MAX_DAYS . ' ngày mỗi lần import.'; return $res; }

    // --- Dữ liệu tham chiếu ---
    $shiftMap = [];
    foreach (q_all('SELECT id, name FROM shifts WHERE is_active = 1') as $s) $shiftMap[mb_strtolower(trim($s['name']))] = (int) $s['id'];
    $users = [];
    foreach (q_all("SELECT id, employee_code, full_name, department_id FROM users WHERE status = 'active'") as $u) $users[mb_strtolower($u['employee_code'])] = $u;
    $minDate = min($dateCols); $maxDate = max($dateCols);
    $cur = []; $curSrc = [];
    foreach (q_all('SELECT user_id, work_date, shift_id, source FROM work_schedules WHERE work_date BETWEEN ? AND ?', [$minDate, $maxDate]) as $r) {
        $cur[$r['user_id']][$r['work_date']] = (int) $r['shift_id'];
        $curSrc[$r['user_id']][$r['work_date']] = $r['source'];
    }

    $seenCodes = [];
    for ($n = 1; $n < count($rows); $n++) {
        $line = $n + 1; $r = $rows[$n];
        $code = mb_strtolower(trim($r[0] ?? ''));
        if ($code === '') continue;
        $res['stats']['rows']++;
        if (isset($seenCodes[$code])) { $res['errors'][] = "Dòng $line: mã NV \"{$r[0]}\" bị lặp (đã có ở dòng {$seenCodes[$code]})."; $res['stats']['skipped']++; continue; }
        $seenCodes[$code] = $line;
        $u = $users[$code] ?? null;
        if (!$u) { $res['errors'][] = "Dòng $line: không tìm thấy nhân viên đang làm việc có mã \"{$r[0]}\"."; $res['stats']['skipped']++; continue; }
        if (!schedule_in_scope($scope, $u['department_id'] ? (int) $u['department_id'] : null)) {
            $res['errors'][] = "Dòng $line: {$u['full_name']} ({$u['employee_code']}) thuộc bộ phận bạn không có quyền chia lịch."; $res['stats']['skipped']++; continue;
        }
        foreach ($dateCols as $i => $date) {
            $cell = trim((string) ($r[$i] ?? ''));
            if ($cell === '') continue;                              // để trống = giữ nguyên
            $old = $cur[$u['id']][$date] ?? null;
            $key = mb_strtolower($cell);
            if (in_array($key, SCHEDULE_OFF_TOKENS, true)) { $new = null; }
            elseif (isset($shiftMap[$key])) { $new = $shiftMap[$key]; }
            else { $res['errors'][] = "Dòng $line, ngày " . date('d/m/Y', strtotime($date)) . ": ca \"$cell\" không có trong danh mục ca đang dùng."; $res['stats']['skipped']++; continue; }
            if ($new === $old) { $res['stats']['unchanged']++; continue; }
            if ($new === null && $old === null) { $res['stats']['unchanged']++; continue; }
            if ($old !== null && !$canOverrideLock && schedule_source_locked($curSrc[$u['id']][$date] ?? null)) {
                $res['errors'][] = "Dòng $line, ngày " . date('d/m/Y', strtotime($date)) . ": ca đã được cấp trên duyệt nên bị khóa, không sửa bằng import được — nhân viên tạo lại đơn \"Đổi ca\" hoặc nhờ Nhân sự/Quản trị chỉnh.";
                $res['stats']['skipped']++; continue;
            }
            if ($date < $today) {
                $res['errors'][] = "Dòng $line, ngày " . date('d/m/Y', strtotime($date)) . ": ngày đã qua, không sửa trực tiếp được. Dùng \"Bổ sung ca (nhân sự thêm tay)\" để trưởng bộ phận xác nhận.";
                $res['stats']['skipped']++; continue;
            }
            $res['changes'][] = ['user_id' => (int) $u['id'], 'code' => $u['employee_code'], 'name' => $u['full_name'], 'date' => $date,
                                 'shift_id' => $new, 'old_shift_id' => $old, 'action' => $new === null ? 'remove' : 'set'];
            $res['stats'][$new === null ? 'remove' : 'set']++;
        }
    }
    if (!$res['stats']['rows'] && !$res['errors']) $res['errors'][] = 'Không có dòng nhân viên nào.';
    return $res;
}

/** Id bộ phận thuộc Khối Văn phòng (kể cả con) — HR được import trực tiếp không cần duyệt */
function office_department_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        $root = q_val("SELECT id FROM departments WHERE name LIKE '%Văn phòng%' AND parent_id IS NULL ORDER BY id LIMIT 1");
        if (!$root) {
            $root = q_val("SELECT id FROM departments WHERE name LIKE '%Văn phòng%' ORDER BY id LIMIT 1");
        }
        $ids = $root ? dept_subtree_ids((int) $root) : [];
    }
    return $ids;
}

function is_office_department(?int $deptId): bool
{
    return $deptId !== null && in_array($deptId, office_department_ids(), true);
}

/**
 * Có cần gửi phê duyệt khi nhập lịch hàng loạt không?
 * - < 2 nhân viên → không (coi như đăng ký cá nhân)
 * - Admin → ghi trực tiếp
 * - HR + tất cả NV thuộc khối Văn phòng → ghi trực tiếp
 * - Còn lại (≥2 người, sản xuất / hỗn hợp) → phải duyệt: Quản lý nhóm → Trưởng phòng
 */
function schedule_import_needs_approval(array $changes): bool
{
    $userIds = array_values(array_unique(array_map('intval', array_column($changes, 'user_id'))));
    if (count($userIds) < 2) {
        return false;
    }
    if (is_admin()) {
        return false;
    }
    if (user_role() === 'hr' || can('leave.manage')) {
        $allOffice = true;
        foreach ($userIds as $uid) {
            $dep = q_val('SELECT department_id FROM users WHERE id = ?', [$uid]);
            if (!is_office_department($dep !== null && $dep !== false ? (int) $dep : null)) {
                $allOffice = false;
                break;
            }
        }
        if ($allOffice) {
            return false;
        }
    }
    return true;
}

/**
 * Ghi thay đổi lịch (không kiểm tra scope — dùng khi đã duyệt hoặc bypass).
 *
 * @param bool   $canOverrideLock  true = được ghi đè ca đã khóa (admin/HR); false = bỏ qua ô đang khóa
 * @param string $source           nguồn ghi vào lịch: 'import' (ghi trực tiếp, chưa khóa) | 'request' (đã được cấp trên duyệt -> khóa)
 * @return int số ô đã ghi
 */
function schedule_apply_import_raw(array $changes, bool $canOverrideLock = false, string $source = 'import'): int
{
    $n = 0;
    $today = date('Y-m-d');
    $newLocked = schedule_source_locked($source);
    with_tx(function () use ($changes, $today, $canOverrideLock, $source, $newLocked, &$n) {
        foreach ($changes as $c) {
            if (($c['date'] ?? '') < $today) {
                continue;
            }
            $curSrc = schedule_cell_source((int) $c['user_id'], $c['date']);
            if (!$canOverrideLock && schedule_source_locked($curSrc)) {
                continue;                                           // ô đã khóa (vd. vừa có đơn đổi ca được duyệt) -> không ghi đè
            }
            if (($c['action'] ?? '') === 'remove') {
                q('DELETE FROM work_schedules WHERE user_id = ? AND work_date = ?', [$c['user_id'], $c['date']]);
            } else {
                // Ghi qua đơn đã duyệt -> khóa. Ghi trực tiếp lên ô đã khóa (admin/HR) -> giữ nguyên trạng thái khóa.
                $srcSql = $newLocked ? 'VALUES(source)' : "IF(source IN ('request','hr_adjust'), source, VALUES(source))";
                q("INSERT INTO work_schedules (user_id, work_date, shift_id, source) VALUES (?,?,?,?)
                   ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), source = $srcSql",
                  [$c['user_id'], $c['date'], $c['shift_id'], $source]);
            }
            $n++;
        }
    });
    return $n;
}

/**
 * Ghi các thay đổi đã kiểm tra.
 * Nếu ≥2 NV và không thuộc ngoại lệ (HR+Văn phòng / Admin) → tạo đơn SCHEDULE_BATCH chờ duyệt.
 * @return array{mode:'direct'|'pending', count:int, request_id?:int, error?:string}
 */
function schedule_apply_import(array $changes, ?array $scope): array
{
    $today = date('Y-m-d');
    // Lọc lại theo scope + ngày
    $valid = [];
    foreach ($changes as $c) {
        if ($c['date'] < $today) {
            continue;
        }
        $dep = q_val("SELECT department_id FROM users WHERE id = ? AND status = 'active'", [$c['user_id']]);
        if ($dep === false || !schedule_in_scope($scope, $dep ? (int) $dep : null)) {
            continue;
        }
        $valid[] = $c;
    }
    if (!$valid) {
        return ['mode' => 'direct', 'count' => 0];
    }

    if (!schedule_import_needs_approval($valid)) {
        $n = schedule_apply_import_raw($valid, schedule_can_override_lock());
        return ['mode' => 'direct', 'count' => $n];
    }

    // Tạo đơn chờ duyệt
    $userIds = array_values(array_unique(array_map('intval', array_column($valid, 'user_id'))));
    $empCount = count($userIds);
    $chgCount = count($valid);
    $deps = [];
    foreach ($userIds as $uid) {
        $d = q_val('SELECT department_id FROM users WHERE id = ?', [$uid]);
        if ($d) {
            $deps[(int) $d] = true;
        }
    }
    $mainDep = count($deps) === 1 ? (int) array_key_first($deps) : null;
    $depName = $mainDep ? q_val('SELECT name FROM departments WHERE id = ?', [$mainDep]) : 'Nhiều bộ phận';
    $title = 'Nhập lịch ' . $empCount . ' NV — ' . ($depName ?: 'bộ phận');

    $newId = 0;
    $err = null;
    try {
        with_tx(function () use ($valid, $empCount, $chgCount, $mainDep, $title, &$newId) {
            q('INSERT INTO schedule_batch_requests (user_id, department_id, title, employee_count, change_count, changes_json) VALUES (?,?,?,?,?,?)',
              [current_user_id(), $mainDep, $title, $empCount, $chgCount, json_encode($valid, JSON_UNESCAPED_UNICODE)]);
            $newId = (int) db()->lastInsertId();
            $e = submit_request('SCHEDULE_BATCH', $newId);
            if ($e) {
                throw new RuntimeException($e);
            }
        });
    } catch (RuntimeException $ex) {
        $err = $ex->getMessage();
    }
    if ($err) {
        return ['mode' => 'pending', 'count' => 0, 'error' => $err];
    }
    return ['mode' => 'pending', 'count' => $chgCount, 'request_id' => $newId, 'employee_count' => $empCount];
}

/* =====================================================================
 *  FILE ĐÍNH KÈM CỦA ĐƠN NHẬP LỊCH HÀNG LOẠT (để người phê duyệt tải về xem)
 *  Lưu tại assets/uploads/schedule_batch/ (chặn truy cập trực tiếp bằng .htaccess, chỉ tải qua
 *  requests/batch_file.php có kiểm tra quyền xem đơn). Không cần thêm cột trong database:
 *    tmp_<token>.<ext>   : file vừa tải lên ở bước xem trước (chưa gửi duyệt)
 *    batch_<id>.<ext>    : file của đơn SCHEDULE_BATCH #id (kèm batch_<id>.name = tên file gốc)
 * ===================================================================== */

function schedule_batch_dir(): string
{
    $dir = UPLOAD_DIR . '/schedule_batch';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "# Không cho tải trực tiếp — chỉ tải qua requests/batch_file.php (có kiểm tra quyền)\nRequire all denied\nOptions -Indexes -ExecCGI\n");
    return $dir;
}

/** Tên file gốc đã làm sạch (chỉ để hiển thị / đặt tên khi tải) */
function schedule_batch_clean_name(string $name): string
{
    $name = preg_replace('/[^\p{L}\p{N}\s._\-()]+/u', '_', basename(str_replace('\\', '/', $name)));
    return mb_substr(trim($name), 0, 120) ?: 'lich-lam-viec';
}

/** Giữ lại bản sao file import ở bước xem trước. @return bool đã lưu được chưa */
function schedule_batch_stash_upload(string $tmpPath, string $origName, string $token): bool
{
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'csv'], true) || !preg_match('/^[a-f0-9]{32}$/', $token)) return false;
    $dir = schedule_batch_dir();
    foreach (glob($dir . '/tmp_*') ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);   // dọn file tạm bị bỏ quên
    if (!@copy($tmpPath, "$dir/tmp_$token.$ext")) return false;
    @file_put_contents("$dir/tmp_$token.name", schedule_batch_clean_name($origName));
    return true;
}

/** Xóa file tạm của 1 lần xem trước */
function schedule_batch_discard(?string $token): void
{
    if (!$token || !preg_match('/^[a-f0-9]{32}$/', $token)) return;
    foreach (glob(schedule_batch_dir() . "/tmp_$token.*") ?: [] as $f) @unlink($f);
}

/** Gắn file tạm vào đơn #$requestId sau khi tạo đơn chờ duyệt */
function schedule_batch_attach(?string $token, int $requestId): bool
{
    if (!$token || !preg_match('/^[a-f0-9]{32}$/', $token) || $requestId <= 0) return false;
    $dir = schedule_batch_dir(); $ok = false;
    foreach (glob("$dir/tmp_$token.*") ?: [] as $f) {
        $ext = pathinfo($f, PATHINFO_EXTENSION);
        if ($ext === 'name') { @rename($f, "$dir/batch_$requestId.name"); continue; }
        $ok = @rename($f, "$dir/batch_$requestId.$ext") || $ok;
    }
    return $ok;
}

/** File đính kèm của đơn #$requestId: ['path','name','ext','size'] hoặc null */
function schedule_batch_file(int $requestId): ?array
{
    $dir = schedule_batch_dir();
    foreach (['xlsx', 'csv'] as $ext) {
        $path = "$dir/batch_$requestId.$ext";
        if (is_file($path)) {
            $name = is_file("$dir/batch_$requestId.name") ? trim((string) file_get_contents("$dir/batch_$requestId.name")) : '';
            return ['path' => $path, 'ext' => $ext, 'size' => filesize($path), 'name' => $name !== '' ? $name : "lich-lam-viec-don-$requestId.$ext"];
        }
    }
    return null;
}

/** Dữ liệu lưới lịch: ['days'=>[Y-m-d...], 'rows'=>[[mã, tên, phòng ban, ca ngày1, ...]]]. $deptIds = null → mọi bộ phận */
function schedule_export_data(string $from, string $to, ?array $deptIds): array
{
    $days = []; for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime("$d +1 day"))) $days[] = $d;
    $shifts = array_column(q_all('SELECT id, name FROM shifts'), 'name', 'id');
    $sql = "SELECT u.id, u.employee_code, u.full_name, d.name AS dep FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.status = 'active'";
    $params = [];
    if ($deptIds !== null) {
        if (!$deptIds) $sql .= ' AND 1=0';
        else { $sql .= ' AND u.department_id IN (' . implode(',', array_fill(0, count($deptIds), '?')) . ')'; $params = $deptIds; }
    }
    $users = q_all($sql . ' ORDER BY d.name, u.full_name', $params);
    $sched = [];
    foreach (q_all('SELECT user_id, work_date, shift_id FROM work_schedules WHERE work_date BETWEEN ? AND ?', [$from, $to]) as $r) $sched[$r['user_id']][$r['work_date']] = $r['shift_id'];
    $rows = [];
    foreach ($users as $u) {
        $row = [$u['employee_code'], $u['full_name'], $u['dep'] ?? ''];
        foreach ($days as $d) $row[] = isset($sched[$u['id']][$d]) ? ($shifts[$sched[$u['id']][$d]] ?? '') : '';
        $rows[] = $row;
    }
    return ['days' => $days, 'rows' => $rows];
}

/** Ghi CSV lưới lịch ra output (giữ lại cho tương thích). */
function schedule_export_csv($out, string $from, string $to, ?array $deptIds): int
{
    $data = schedule_export_data($from, $to, $deptIds);
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_merge(['Mã NV', 'Họ tên', 'Phòng ban'], $data['days']), ',', '"', '\\');
    foreach ($data['rows'] as $row) fputcsv($out, csv_safe_row($row), ',', '"', '\\');
    return count($data['rows']);
}

/** Chống CSV/Excel formula injection: ô bắt đầu bằng = + - @ sẽ được thêm dấu ' phía trước (trừ ngày/số) */
function csv_safe_row(array $row): array
{
    return array_map('csv_safe', $row);
}

/* =====================================================================
 *  FILE EXCEL (.xlsx) — tự dựng ZIP thuần PHP (không cần extension ZipArchive)
 *  File xuất gồm 2 sheet: "Lịch làm việc" (đủ các ngày của tháng, có ô chọn ca) và "Hướng dẫn".
 * ===================================================================== */

const SCHEDULE_SHEET_MAIN  = 'Lịch làm việc';
const SCHEDULE_SHEET_GUIDE = 'Hướng dẫn';

/**
 * Tạo file ZIP tối giản (chỉ store, không nén) — đủ để xuất .xlsx khi server không có extension zip.
 * Dùng thay ZipArchive để tránh Fatal error "Class ZipArchive not found".
 */
class SimpleZipWriter
{
    /** @var array<string,string> name => content */
    private array $files = [];

    public function addFromString(string $name, string $content): void
    {
        $this->files[str_replace('\\', '/', $name)] = $content;
    }

    public function writeToFile(string $path): void
    {
        $fp = fopen($path, 'wb');
        if ($fp === false) {
            throw new RuntimeException('Không ghi được file tạm Excel.');
        }
        $central = '';
        $offset = 0;
        $count = 0;
        foreach ($this->files as $name => $content) {
            $nameBytes = $name; // UTF-8 path ok for Excel
            $nlen = strlen($nameBytes);
            $crc = crc32($content);
            if ($crc < 0) {
                $crc += 4294967296; // unsigned 32-bit
            }
            $size = strlen($content);
            // Local file header (signature 0x04034b50)
            $local = pack('VvvvvvVVVvv',
                0x04034b50, // signature
                20,         // version needed
                0,          // general purpose bit flag
                0,          // compression method = store
                0, 0,       // last mod time/date (0)
                $crc,
                $size,      // compressed size
                $size,      // uncompressed size
                $nlen,
                0           // extra field length
            ) . $nameBytes . $content;
            fwrite($fp, $local);
            // Central directory header
            $central .= pack('VvvvvvvVVVvvvvvVV',
                0x02014b50, // signature
                20,         // version made by
                20,         // version needed
                0,          // flag
                0,          // method
                0, 0,       // time/date
                $crc,
                $size,
                $size,
                $nlen,
                0,          // extra
                0,          // comment
                0,          // disk start
                0,          // int attr
                0,          // ext attr
                $offset
            ) . $nameBytes;
            $offset += strlen($local);
            $count++;
        }
        $cdSize = strlen($central);
        fwrite($fp, $central);
        // End of central directory
        fwrite($fp, pack('VvvvvVVv',
            0x06054b50, // signature
            0,          // disk number
            0,          // disk with CD
            $count,
            $count,
            $cdSize,
            $offset,
            0           // comment length
        ));
        fclose($fp);
    }
}

function xlsx_col(int $i): string          // 0 -> A, 26 -> AA
{
    $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}

function xlsx_cell(int $col, int $row, $v, int $style = 0): string
{
    $ref = xlsx_col($col) . $row; $st = $style ? " s=\"$style\"" : '';
    if ($v === '' || $v === null) return $style ? "<c r=\"$ref\"$st/>" : '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v);
    return "<c r=\"$ref\"$st t=\"inlineStr\"><is><t xml:space=\"preserve\">" . htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
}

/**
 * Tạo file .xlsx lịch tháng + hướng dẫn. @return string đường dẫn file tạm (người gọi tự xóa)
 * Styles: 1 tiêu đề, 2 tiêu đề cuối tuần, 3 ô ngày đã qua (xám), 4 ô cuối tuần, 5 tiêu đề lớn, 6 chữ đậm, 7 xuống dòng
 */
function schedule_build_xlsx(array $data, array $shifts, string $monthLabel, bool $scopeAll, string $depLabel, ?string $today = null, ?string $exportedAt = null): string
{
    $days = $data['days']; $rows = $data['rows']; $today = $today ?? date('Y-m-d');
    $nCols = 3 + count($days); $lastCol = xlsx_col($nCols - 1);

    // ---- Sheet 1: lịch ----
    $sd = '<row r="1" ht="30" customHeight="1">';
    foreach (['Mã NV', 'Họ tên', 'Phòng ban'] as $i => $h) $sd .= xlsx_cell($i, 1, $h, 1);
    foreach ($days as $i => $d) $sd .= xlsx_cell(3 + $i, 1, $d, ((int) date('w', strtotime($d)) % 6 === 0) ? 2 : 1);
    $sd .= '</row>';
    foreach ($rows as $r => $row) {
        $n = $r + 2; $sd .= "<row r=\"$n\">";
        foreach ($row as $i => $v) {
            $d = $i >= 3 ? $days[$i - 3] : null;
            $st = $d === null ? 0 : ($d < $today ? 3 : ((int) date('w', strtotime($d)) % 6 === 0 ? 4 : 0));
            $sd .= xlsx_cell($i, $n, $v, $st);
        }
        $sd .= '</row>';
    }
    $cols = '<cols><col min="1" max="1" width="11" customWidth="1"/><col min="2" max="2" width="26" customWidth="1"/><col min="3" max="3" width="18" customWidth="1"/><col min="4" max="' . $nCols . '" width="14" customWidth="1"/></cols>';
    $names = array_map(fn($x) => $x['name'], $shifts); $names[] = 'OFF';
    $list = implode(',', $names);
    $dv = '';
    if ($rows && count($days) && mb_strlen($list) <= 250 && strpos($list, '"') === false) {
        $first = array_search(true, array_map(fn($d) => $d >= $today, $days), true);
        if ($first !== false) {
            $rng = xlsx_col(3 + $first) . '2:' . $lastCol . (count($rows) + 1);
            $dv = '<dataValidations count="1"><dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Ca không hợp lệ" error="Chọn tên ca trong danh sách hoặc OFF (xóa ca)." sqref="' . $rng . '"><formula1>"' . htmlspecialchars($list, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"</formula1></dataValidation></dataValidations>';
        }
    }
    $sheet1 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0" tabSelected="1"><pane xSplit="3" ySplit="1" topLeftCell="D2" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>' . $cols . '<sheetData>' . $sd . '</sheetData>' . $dv . '</worksheet>';

    // ---- Sheet 2: hướng dẫn ----
    $g = [];
    $g[] = [5, 'HƯỚNG DẪN NHẬP / XUẤT LỊCH LÀM VIỆC'];
    $g[] = [7, "Tháng: $monthLabel   |   Bộ phận: $depLabel   |   Xuất lúc: " . ($exportedAt ?? date('d/m/Y H:i'))];
    $g[] = [0, ''];
    $g[] = [6, '1. Cách điền lịch'];
    $g[] = [7, '• Sheet "' . SCHEDULE_SHEET_MAIN . '": mỗi dòng là 1 nhân viên, mỗi cột là 1 ngày trong tháng (đã tạo sẵn đủ các ngày).'];
    $g[] = [7, '• Bấm vào ô ngày cần xếp rồi CHỌN TÊN CA trong danh sách thả xuống (hoặc gõ đúng tên ca).'];
    $g[] = [7, '• Ô để TRỐNG = giữ nguyên lịch hiện tại. Ghi OFF = xóa ca của ngày đó.'];
    $g[] = [7, '• Không đổi tên sheet, không đổi dòng tiêu đề (Mã NV, ngày YYYY-MM-DD), không thêm cột/xóa cột. Có thể thêm dòng nhân viên nhưng Mã NV phải đúng.'];
    $g[] = [0, ''];
    $g[] = [6, '2. Quy tắc'];
    $g[] = [7, '• Chỉ nhập được cho ngày TỪ HÔM NAY TRỞ ĐI (ô xám = ngày đã qua, hệ thống bỏ qua/báo lỗi).'];
    $g[] = [7, '• Ngày đã qua cần bổ sung: dùng "Nhân sự → Bổ sung ca (thêm tay)", phải được trưởng bộ phận xác nhận.'];
    $g[] = [7, '• Đăng ký / đổi ca của nhân viên phải gửi TRƯỚC ngày đi làm; gửi muộn sẽ không được tính.'];
    $g[] = [7, '• Ca đã được cấp trên duyệt (đơn đăng ký/đổi ca đã duyệt) bị KHÓA: không sửa bằng file nhập được (dòng đó báo lỗi). Nhân viên tạo lại đơn "Đổi ca" rồi chờ duyệt; hoặc nhờ Nhân sự/Quản trị chỉnh.'];
    $g[] = [7, $scopeAll ? '• Bạn là quản trị viên: nhập được cho mọi bộ phận.' : '• Chỉ nhập được nhân viên thuộc bộ phận bạn được phân quyền chia lịch (dòng ngoài phạm vi sẽ bị bỏ qua).'];
    $g[] = [7, '• Màu: tiêu đề/ô vàng nhạt = Thứ 7 - Chủ nhật; ô xám = ngày đã qua.'];
    $g[] = [0, ''];
    $g[] = [6, '3. Các bước nhập'];
    $g[] = [7, 'Bước 1: Lưu file (giữ định dạng .xlsx).  Bước 2: Vào Lịch làm việc → Nhập / xuất → chọn file → "Kiểm tra & xem trước".'];
    $g[] = [7, 'Bước 3: Xem số thay đổi và danh sách dòng lỗi (nếu có) → bấm "Xác nhận nhập". Dòng lỗi sẽ không được ghi.'];
    $g[] = [0, ''];
    $g[] = [6, '4. Danh mục ca đang dùng (ghi đúng tên)'];
    $gRows = $g;
    $sd2 = ''; $r = 0;
    foreach ($gRows as [$st, $t]) { $r++; $sd2 .= "<row r=\"$r\">" . xlsx_cell(0, $r, $t, $st) . '</row>'; }
    $r++; $sd2 .= "<row r=\"$r\">" . xlsx_cell(0, $r, 'Tên ca', 1) . xlsx_cell(1, $r, 'Giờ làm', 1) . xlsx_cell(2, $r, 'Định biên (tối thiểu–tối đa)', 1) . '</row>';
    foreach ($shifts as $sh) {
        $r++; $sd2 .= "<row r=\"$r\">" . xlsx_cell(0, $r, $sh['name'], 6) . xlsx_cell(1, $r, substr($sh['start_time'], 0, 5) . ' – ' . substr($sh['end_time'], 0, 5), 7)
            . xlsx_cell(2, $r, $sh['min_staff'] . '–' . ($sh['max_staff'] ?: 'không giới hạn'), 7) . '</row>';
    }
    $r++; $sd2 .= "<row r=\"$r\">" . xlsx_cell(0, $r, 'OFF', 6) . xlsx_cell(1, $r, 'Xóa ca của ngày đó', 7) . '</row>';
    $sheet2 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetFormatPr defaultRowHeight="18"/>'
        . '<cols><col min="1" max="1" width="28" customWidth="1"/><col min="2" max="2" width="22" customWidth="1"/><col min="3" max="3" width="30" customWidth="1"/></cols><sheetData>' . $sd2 . '</sheetData></worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="6"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0D6EFD"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFD7E14"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF3CD"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFBBBBBB"/></left><right style="thin"><color rgb="FFBBBBBB"/></right><top style="thin"><color rgb="FFBBBBBB"/></top><bottom style="thin"><color rgb="FFBBBBBB"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="8">'
        . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyNumberFormat="1"/>'
        . '<xf numFmtId="49" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1" applyNumberFormat="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="49" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1" applyNumberFormat="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="49" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyNumberFormat="1"/>'
        . '<xf numFmtId="49" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyNumberFormat="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $zipPath = tempnam(sys_get_temp_dir(), 'sch');
    if ($zipPath === false) {
        throw new RuntimeException('Không tạo được file tạm Excel.');
    }
    // Ưu tiên ZipArchive nếu có (nén tốt hơn), không thì dùng SimpleZipWriter thuần PHP
    if (class_exists('ZipArchive', false)) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file Excel (lỗi mở ZipArchive).');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . SCHEDULE_SHEET_MAIN . '" sheetId="1" r:id="rId1"/><sheet name="' . SCHEDULE_SHEET_GUIDE . '" sheetId="2" r:id="rId2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2);
        $zip->close();
    } else {
        $zip = new SimpleZipWriter();
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . SCHEDULE_SHEET_MAIN . '" sheetId="1" r:id="rId1"/><sheet name="' . SCHEDULE_SHEET_GUIDE . '" sheetId="2" r:id="rId2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2);
        $zip->writeToFile($zipPath);
    }
    return $zipPath;
}

/** Đọc sheet lịch từ .xlsx -> mảng dòng như schedule_read_csv (tiêu đề ngày dạng số Excel được đổi về Y-m-d) */
function schedule_read_xlsx(string $path): array
{
    if (!class_exists('ZipArchive', false)) {
        throw new RuntimeException('Máy chủ chưa bật extension PHP zip nên không đọc được file .xlsx. Trong XAMPP: mở file php.ini, tìm dòng ;extension=zip bỏ dấu ; phía trước (thành extension=zip), lưu và Restart Apache. Hoặc xuất/nhập bằng file CSV.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Không mở được file Excel (file hỏng hoặc không phải .xlsx).');
    $load = function (string $name) use ($zip) {
        $x = $zip->getFromName($name); if ($x === false) return null;
        $prev = libxml_use_internal_errors(true);
        $sx = simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET);
        libxml_use_internal_errors($prev);
        return $sx ?: null;
    };
    // shared strings
    $shared = [];
    if ($ss = $load('xl/sharedStrings.xml')) foreach ($ss->si as $si) {
        $t = ''; if (isset($si->t)) $t = (string) $si->t; else foreach ($si->r as $run) $t .= (string) $run->t;
        $shared[] = $t;
    }
    // chọn sheet: tên "Lịch làm việc", nếu không có thì sheet đầu tiên
    $wb = $load('xl/workbook.xml'); $rels = $load('xl/_rels/workbook.xml.rels');
    if (!$wb || !$rels) throw new RuntimeException('File Excel không đúng cấu trúc.');
    $target = null; $firstRid = null;
    foreach ($wb->sheets->sheet as $sh) {
        $rid = (string) $sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $firstRid = $firstRid ?? $rid;
        if ((string) $sh['name'] === SCHEDULE_SHEET_MAIN) { $firstRid = $rid; break; }
    }
    foreach ($rels->Relationship as $rl) if ((string) $rl['Id'] === $firstRid) $target = (string) $rl['Target'];
    if (!$target) throw new RuntimeException('Không tìm thấy sheet "' . SCHEDULE_SHEET_MAIN . '".');
    $target = ltrim($target, '/'); if (strpos($target, 'xl/') !== 0) $target = 'xl/' . $target;
    $ws = $load($target);
    if (!$ws) throw new RuntimeException('Không đọc được sheet lịch.');

    $rows = []; $lineNo = 0;
    foreach ($ws->sheetData->row as $row) {
        $r = []; $max = -1;
        foreach ($row->c as $c) {
            if (!preg_match('/^([A-Z]+)/', (string) $c['r'], $m)) continue;
            $ci = 0; foreach (str_split($m[1]) as $ch) $ci = $ci * 26 + (ord($ch) - 64); $ci--;
            $t = (string) $c['t'];
            if ($t === 's') $v = $shared[(int) $c->v] ?? '';
            elseif ($t === 'inlineStr') { $v = isset($c->is->t) ? (string) $c->is->t : ''; if ($v === '' && isset($c->is->r)) foreach ($c->is->r as $run) $v .= (string) $run->t; }
            else $v = (string) $c->v;
            $v = trim($v);
            if ($lineNo === 0 && $ci >= 3 && preg_match('/^\d{5}(\.\d+)?$/', $v) && (int) $v > 30000 && (int) $v < 80000)
                $v = date('Y-m-d', ((int) $v - 25569) * 86400);             // ngày dạng số Excel
            $r[$ci] = $v; $max = max($max, $ci);
        }
        $lineNo++;
        if ($max < 0 || !array_filter($r, fn($x) => $x !== '')) continue;
        $out = []; for ($i = 0; $i <= $max; $i++) $out[] = $r[$i] ?? '';
        $rows[] = $out;
        if (count($rows) > SCHEDULE_IMPORT_MAX_ROWS + 1) break;
    }
    $zip->close();
    return $rows;
}

/** Đọc file import theo đuôi .xlsx / .csv */
function schedule_read_upload(string $tmp, string $name): array
{
    return strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'xlsx' ? schedule_read_xlsx($tmp) : schedule_read_csv($tmp);
}
