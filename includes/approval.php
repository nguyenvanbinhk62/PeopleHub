<?php
/**
 * ENGINE PHÊ DUYỆT ĐỘNG — PHƯƠNG ÁN 2 (chuẩn hóa 3 bảng)
 *
 *   approval_workflows        : đầu mục quy trình (loại đơn + chức vụ người nộp)
 *   approval_workflow_steps   : các bước duyệt theo chiều dọc (step_order, chức vụ duyệt, APPROVE | NOTIFY)
 *   request_approval_logs     : lịch sử + Datetime duyệt của từng đơn thực tế
 *
 * Luồng chạy:
 *   1. Nhân viên tạo đơn  -> submit_request()   : chọn quy trình, tìm người duyệt từng bước, ghi logs (bước 1 = PENDING)
 *   2. Người duyệt bấm    -> process_decision() : APPROVED -> chuyển bước kế tiếp / REJECTED -> dừng, từ chối đơn
 *   3. Bước NOTIFY (HR)   -> tự động chuyển thông tin (NOTIFIED) khi các cấp trước đã duyệt xong
 *
 * Thêm LOẠI ĐƠN mới (vd: tuyển dụng): thêm 1 dòng vào REQUEST_TYPES + 1 bảng đơn có cột
 *   id, user_id, status, workflow_id, created_at, finished_at  — không cần sửa engine.
 */

const REQUEST_TYPES = [
    'OVERTIME'       => ['table' => 'overtime_requests',       'label' => 'Tăng ca',           'icon' => 'bi-alarm',               'color' => 'warning'],
    'LEAVE'          => ['table' => 'leave_requests',          'label' => 'Nghỉ phép',         'icon' => 'bi-calendar2-x',         'color' => 'info'],
    'SHIFT'          => ['table' => 'shift_requests',          'label' => 'Đăng ký/đổi ca',     'icon' => 'bi-arrow-left-right',    'color' => 'primary'],
    'SCHEDULE_BATCH' => ['table' => 'schedule_batch_requests', 'label' => 'Nhập lịch hàng loạt', 'icon' => 'bi-calendar-week',      'color' => 'success'],
];

/** Trạng thái từng DÒNG LOG: nhãn + màu */
const LOG_STATUS = [
    'WAITING'   => ['Chờ đến lượt', 'secondary'],
    'PENDING'   => ['Đang chờ duyệt', 'warning'],
    'APPROVED'  => ['Đã duyệt', 'success'],
    'REJECTED'  => ['Từ chối', 'danger'],
    'NOTIFIED'  => ['Đã nhận thông tin', 'info'],
    'SKIPPED'   => ['Bỏ qua', 'light'],
    'CANCELLED' => ['Đã hủy', 'secondary'],
];

function request_type_ok(string $type): bool
{
    return isset(REQUEST_TYPES[$type]);
}

function request_link(string $type, int $id): string
{
    return BASE_URL . '/requests/view.php?type=' . $type . '&id=' . $id;
}

/** Lấy 1 đơn + thông tin người nộp (tên bảng lấy từ hằng số — không nhận từ người dùng) */
function request_get(string $type, int $id): ?array
{
    if (!request_type_ok($type)) return null;
    $t = REQUEST_TYPES[$type]['table'];
    return q_one(
        "SELECT r.*, u.full_name, u.employee_code, u.position_id AS u_position_id, u.department_id AS u_department_id, u.manager_id AS u_manager_id,
                p.name AS position_name, d.name AS department_name
         FROM $t r JOIN users u ON u.id = r.user_id
         LEFT JOIN positions p ON p.id = u.position_id LEFT JOIN departments d ON d.id = u.department_id
         WHERE r.id = ?", [$id]);
}

/** Mô tả ngắn 1 đơn (dùng cho thông báo, danh sách) */
function request_summary(string $type, array $r): string
{
    switch ($type) {
        case 'OVERTIME':
            return 'Tăng ca ngày ' . fmt_date($r['ot_date']) . ' ' . fmt_time($r['start_time']) . '–' . fmt_time($r['end_time']) . ' (' . rtrim(rtrim((string) $r['hours'], '0'), '.') . 'h)';
        case 'LEAVE':
            $n = q_val('SELECT name FROM leave_types WHERE id = ?', [$r['leave_type_id']]);
            return $n . ' ' . fmt_date($r['from_date']) . ($r['to_date'] !== $r['from_date'] ? ' → ' . fmt_date($r['to_date']) : '') . ' (' . rtrim(rtrim((string) $r['days'], '0'), '.') . ' ngày)';
        case 'SHIFT':
            $n = q_val('SELECT name FROM shifts WHERE id = ?', [$r['shift_id']]);
            return (!empty($r['is_manual']) ? '[Nhân sự thêm tay] ' : '') . ($r['kind'] === 'CHANGE' ? 'Đổi sang ' : 'Đăng ký ') . $n . ' ngày ' . fmt_date($r['work_date']);
        case 'SCHEDULE_BATCH':
            return ($r['title'] ?? 'Nhập lịch hàng loạt') . ' — ' . (int)($r['employee_count'] ?? 0) . ' NV, ' . (int)($r['change_count'] ?? 0) . ' ô';
    }
    return $type;
}

/* =====================================================================
 *  TÌM QUY TRÌNH & NGƯỜI DUYỆT
 * ===================================================================== */

/** Quy trình đang bật: ưu tiên quy trình đúng chức vụ người nộp, sau đó đến quy trình áp dụng chung (NULL) */
function find_workflow(string $type, ?int $applicantPositionId): ?array
{
    return q_one(
        'SELECT * FROM approval_workflows
         WHERE request_type = ? AND is_active = 1 AND (target_position_id = ? OR target_position_id IS NULL)
         ORDER BY (target_position_id IS NULL), id LIMIT 1',
        [$type, $applicantPositionId]);
}

/**
 * Tìm người giữ chức vụ $positionId để duyệt đơn của $applicant:
 *   1) đi ngược chuỗi "quản lý trực tiếp" của người nộp
 *   2) cùng phòng ban (hoặc phòng ban cha)
 *   3) bất kỳ ai đang hoạt động giữ chức vụ đó
 * @return int|string|null  id người duyệt | 'SELF' nếu chính người nộp giữ chức vụ này | null nếu không có ai
 */
function resolve_approver(array $applicant, int $positionId)
{
    $uid = (int) $applicant['id'];

    $cur = $applicant['manager_id'] ?? null; $seen = [$uid];
    for ($i = 0; $cur && $i < 15 && !in_array((int) $cur, $seen, true); $i++) {
        $seen[] = (int) $cur;
        $m = q_one('SELECT id, position_id, manager_id, status FROM users WHERE id = ?', [$cur]);
        if (!$m) break;
        if ($m['status'] === 'active' && (int) $m['position_id'] === $positionId) return (int) $m['id'];
        $cur = $m['manager_id'];
    }

    if (!empty($applicant['department_id'])) {
        $id = q_val(
            "SELECT u.id FROM users u WHERE u.position_id = ? AND u.status = 'active' AND u.id <> ?
               AND (u.department_id = ? OR u.department_id = (SELECT parent_id FROM departments WHERE id = ?))
             ORDER BY u.id LIMIT 1", [$positionId, $uid, $applicant['department_id'], $applicant['department_id']]);
        if ($id) return (int) $id;
    }

    $id = q_val("SELECT id FROM users WHERE position_id = ? AND status = 'active' AND id <> ? ORDER BY id LIMIT 1", [$positionId, $uid]);
    if ($id) return (int) $id;

    return ((int) ($applicant['position_id'] ?? 0) === $positionId) ? 'SELF' : null;
}

/** Bước NOTIFY: gửi cho TẤT CẢ người đang giữ chức vụ (trừ người nộp đơn) */
function resolve_notify_users(array $applicant, int $positionId): array
{
    $rows = q_all("SELECT id FROM users WHERE position_id = ? AND status = 'active' AND id <> ? ORDER BY id", [$positionId, $applicant['id']]);
    return array_map('intval', array_column($rows, 'id'));
}

/**
 * Xem trước các bước duyệt của 1 người nộp (hiển thị trên form tạo đơn, không ghi DB)
 * @return array|null  null nếu chưa có quy trình; ngược lại ['workflow'=>..., 'steps'=>[['order','position','type','people'=>[tên...]]]]
 */
function preview_flow(string $type, array $applicant): ?array
{
    $wf = find_workflow($type, $applicant['position_id'] ? (int) $applicant['position_id'] : null);
    if (!$wf) return null;
    $steps = q_all('SELECT s.*, p.name AS position_name FROM approval_workflow_steps s JOIN positions p ON p.id = s.approver_position_id WHERE s.workflow_id = ? ORDER BY s.step_order', [$wf['id']]);
    foreach ($steps as &$s) {
        $s['people'] = [];
        if ($s['action_type'] === 'APPROVE') {
            $r = resolve_approver($applicant, (int) $s['approver_position_id']);
            $s['skip'] = $r === 'SELF';
            if (is_int($r)) $s['people'][] = q_val('SELECT full_name FROM users WHERE id = ?', [$r]);
            $s['missing'] = $r === null;
        } else {
            foreach (resolve_notify_users($applicant, (int) $s['approver_position_id']) as $uid) $s['people'][] = q_val('SELECT full_name FROM users WHERE id = ?', [$uid]);
        }
    }
    return ['workflow' => $wf, 'steps' => $steps];
}

/* =====================================================================
 *  GỬI ĐƠN VÀO QUY TRÌNH
 * ===================================================================== */

/**
 * Gọi ngay sau khi INSERT đơn (nên bọc trong with_tx để lỗi thì rollback luôn đơn).
 * @return string|null  thông báo lỗi, null nếu thành công
 */
function submit_request(string $type, int $id, ?int $fixedApproverId = null): ?string
{
    $req = request_get($type, $id);
    if (!$req) return 'Không tìm thấy đơn.';
    $applicant = q_one('SELECT * FROM users WHERE id = ?', [$req['user_id']]);

    // Đơn nhân sự thêm tay (ca bổ sung): KHÔNG theo quy trình thường, chỉ 1 bước do trưởng bộ phận xác nhận
    if ($fixedApproverId !== null) {
        $wf = ['id' => null];
        $steps = [['step_order' => 1, 'approver_position_id' => q_val('SELECT position_id FROM users WHERE id = ?', [$fixedApproverId]), 'action_type' => 'APPROVE']];
        $plan = [[$steps[0], $fixedApproverId, 'WAITING', null]];
        $effective = 1;
    } else {
    $wf = find_workflow($type, $applicant['position_id'] ? (int) $applicant['position_id'] : null);
    if (!$wf) return 'Chưa có quy trình phê duyệt cho loại đơn này. Hãy báo quản trị viên cấu hình tại "Quy trình phê duyệt".';

    $steps = q_all('SELECT * FROM approval_workflow_steps WHERE workflow_id = ? ORDER BY step_order', [$wf['id']]);
    $plan = []; $effective = 0;
    foreach ($steps as $s) {
        $posId = (int) $s['approver_position_id'];
        if ($s['action_type'] === 'APPROVE') {
            $r = resolve_approver($applicant, $posId);
            if ($r === null) {
                $pn = q_val('SELECT name FROM positions WHERE id = ?', [$posId]);
                return "Không tìm thấy ai giữ chức vụ \"$pn\" để duyệt (bước {$s['step_order']}). Hãy báo quản trị viên.";
            }
            if ($r === 'SELF') {
                $plan[] = [$s, (int) $applicant['id'], 'SKIPPED', 'Người nộp đơn đang giữ chức vụ này nên bỏ qua bước.'];
            } else {
                $plan[] = [$s, $r, 'WAITING', null]; $effective++;
            }
        } else {
            foreach (resolve_notify_users($applicant, $posId) as $uid) $plan[] = [$s, $uid, 'WAITING', null];
        }
    }
    if ($effective === 0) return 'Quy trình không có bước duyệt nào áp dụng được cho bạn. Hãy báo quản trị viên.';
    }

    with_tx(function () use ($type, $id, $wf, $plan) {
        foreach ($plan as [$s, $uid, $status, $comment]) {
            q('INSERT INTO request_approval_logs (request_type, request_id, step_order, approver_position_id, approver_id, action_type, status, comment, approved_at)
               VALUES (?,?,?,?,?,?,?,?,' . ($status === 'SKIPPED' ? 'NOW()' : 'NULL') . ')',
              [$type, $id, $s['step_order'], $s['approver_position_id'], $uid, $s['action_type'], $status, $comment]);
        }
        q('UPDATE ' . REQUEST_TYPES[$type]['table'] . " SET workflow_id = ?, status = 'PENDING' WHERE id = ?", [$wf['id'] ?? null, $id]);
        activate_next($type, $id, 0);
    });
    return null;
}

/**
 * Chuyển đơn sang bước kế tiếp sau $afterOrder:
 *   - bước NOTIFY  -> tự động NOTIFIED (ghi Datetime) + gửi thông báo, rồi đi tiếp
 *   - bước APPROVE -> PENDING + thông báo người duyệt, dừng chờ
 *   - hết bước     -> đơn APPROVED
 */
function activate_next(string $type, int $id, int $afterOrder): void
{
    $req = request_get($type, $id);
    $who = $req['full_name'] . ' (' . $req['employee_code'] . ')';
    $sum = request_summary($type, $req);
    $label = REQUEST_TYPES[$type]['label'];

    while (true) {
        $order = q_val("SELECT MIN(step_order) FROM request_approval_logs WHERE request_type = ? AND request_id = ? AND status = 'WAITING' AND step_order > ?", [$type, $id, $afterOrder]);
        if ($order === null || $order === false) {
            finish_request($type, $id, 'APPROVED');
            return;
        }
        $rows = q_all("SELECT * FROM request_approval_logs WHERE request_type = ? AND request_id = ? AND step_order = ? AND status = 'WAITING'", [$type, $id, $order]);
        foreach ($rows as $row) {
            if ($row['action_type'] === 'NOTIFY') {
                q("UPDATE request_approval_logs SET status = 'NOTIFIED', approved_at = NOW() WHERE id = ?", [$row['id']]);
                notify((int) $row['approver_id'], "Thông tin $label đã được duyệt hoàn tất: $who — $sum", request_link($type, $id), 'notify');
            } else {
                q("UPDATE request_approval_logs SET status = 'PENDING' WHERE id = ?", [$row['id']]);
                notify((int) $row['approver_id'], "Đơn $label chờ bạn duyệt: $who — $sum", request_link($type, $id), 'request');
            }
        }
        if ($rows && $rows[0]['action_type'] === 'APPROVE') return;
        $afterOrder = (int) $order;
    }
}

/** Kết thúc đơn (APPROVED | REJECTED): cập nhật đơn, chạy hook, báo người nộp */
function finish_request(string $type, int $id, string $status, string $reason = ''): void
{
    q('UPDATE ' . REQUEST_TYPES[$type]['table'] . ' SET status = ?, finished_at = NOW() WHERE id = ?', [$status, $id]);
    $req = request_get($type, $id);
    if ($status === 'APPROVED') {
        on_request_approved($type, $req);
        notify((int) $req['user_id'], REQUEST_TYPES[$type]['label'] . ' của bạn đã được DUYỆT: ' . request_summary($type, $req), request_link($type, $id), 'approve');
    } else {
        notify((int) $req['user_id'], REQUEST_TYPES[$type]['label'] . ' của bạn bị TỪ CHỐI: ' . request_summary($type, $req) . ($reason !== '' ? " — Lý do: $reason" : ''), request_link($type, $id), 'reject');
    }
}

/** Việc cần làm khi đơn được duyệt xong */
function on_request_approved(string $type, array $req): void
{
    if ($type === 'SHIFT') {
        $src = !empty($req['is_manual']) ? 'hr_adjust' : 'request';
        q("INSERT INTO work_schedules (user_id, work_date, shift_id, source) VALUES (?,?,?,?)
           ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), source = VALUES(source)", [$req['user_id'], $req['work_date'], $req['shift_id'], $src]);
    } elseif ($type === 'SCHEDULE_BATCH') {
        // Áp dụng toàn bộ thay đổi lịch đã lưu trong JSON
        $changes = json_decode($req['changes_json'] ?? '[]', true);
        if (is_array($changes) && $changes) {
            // Đã được cấp trên duyệt -> ghi với nguồn 'request' (khóa). Người gửi là admin/HR mới được ghi đè ô đã khóa.
            $creatorRole = q_val('SELECT role FROM users WHERE id = ?', [$req['user_id']]);
            schedule_apply_import_raw($changes, schedule_role_can_override_lock($creatorRole ?: null), 'request');
        }
    }
    // OVERTIME / LEAVE: dữ liệu đã nằm sẵn trong bảng đơn (báo cáo & quỹ phép tính từ các đơn APPROVED)
}

/* =====================================================================
 *  DUYỆT / TỪ CHỐI / HỦY
 * ===================================================================== */

/** Dòng log đang PENDING của đơn (bước đang chờ duyệt) */
function current_pending_log(string $type, int $id): ?array
{
    return q_one("SELECT * FROM request_approval_logs WHERE request_type = ? AND request_id = ? AND status = 'PENDING' AND action_type = 'APPROVE' ORDER BY step_order LIMIT 1", [$type, $id]);
}

/** Người này có được thao tác bước đang chờ không? (đúng người được giao, hoặc admin duyệt thay) */
function can_act_on(string $type, int $id, int $userId, ?string $role = null): bool
{
    $log = current_pending_log($type, $id);
    if (!$log) return false;
    return (int) $log['approver_id'] === $userId || ($role ?? user_role()) === 'admin';
}

/**
 * Duyệt / từ chối bước đang chờ.
 * @return string|null  thông báo lỗi, null nếu thành công
 */
function process_decision(string $type, int $id, int $userId, string $decision, string $comment = ''): ?string
{
    if (!request_type_ok($type) || !in_array($decision, ['APPROVE', 'REJECT'], true)) return 'Yêu cầu không hợp lệ.';
    $comment = trim($comment);
    if ($decision === 'REJECT' && $comment === '') return 'Vui lòng nhập lý do từ chối.';

    try {
        return with_tx(function () use ($type, $id, $userId, $decision, $comment) {
            // Khóa dòng đơn để 2 người không thao tác trùng nhau
            $t = REQUEST_TYPES[$type]['table'];
            $status = q_val("SELECT status FROM $t WHERE id = ? FOR UPDATE", [$id]);
            if ($status !== 'PENDING') return 'Đơn này không còn ở trạng thái chờ duyệt.';

            $log = current_pending_log($type, $id);
            if (!$log) return 'Đơn không có bước nào đang chờ duyệt.';
            $actor = q_one('SELECT id, role, full_name FROM users WHERE id = ?', [$userId]);
            if (!$actor || ((int) $log['approver_id'] !== $userId && $actor['role'] !== 'admin')) return 'Bạn không phải người được giao duyệt bước này.';

            $proxy = (int) $log['approver_id'] !== $userId;
            if ($proxy) $comment = trim($comment . ' [Quản trị viên ' . $actor['full_name'] . ' thao tác thay]');

            q('UPDATE request_approval_logs SET status = ?, comment = ?, approved_at = NOW(), acted_by = ? WHERE id = ?',
              [$decision === 'APPROVE' ? 'APPROVED' : 'REJECTED', $comment !== '' ? $comment : null, $userId, $log['id']]);

            if ($decision === 'REJECT') {
                q("UPDATE request_approval_logs SET status = 'CANCELLED' WHERE request_type = ? AND request_id = ? AND status = 'WAITING'", [$type, $id]);
                finish_request($type, $id, 'REJECTED', $comment);
                log_activity('request_reject', 'Từ chối ' . REQUEST_TYPES[$type]['label'] . " #$id (bước {$log['step_order']})");
            } else {
                activate_next($type, $id, (int) $log['step_order']);
                log_activity('request_approve', 'Duyệt ' . REQUEST_TYPES[$type]['label'] . " #$id (bước {$log['step_order']})");
            }
            return null;
        });
    } catch (Throwable $e) {
        return APP_DEBUG ? 'Lỗi hệ thống: ' . $e->getMessage() : 'Có lỗi xảy ra, vui lòng thử lại.';
    }
}

/** Người nộp (hoặc admin) hủy đơn đang chờ duyệt */
function cancel_request(string $type, int $id, int $userId): ?string
{
    $req = request_get($type, $id);
    if (!$req) return 'Không tìm thấy đơn.';
    if ((int) $req['user_id'] !== $userId && (int) ($req['created_by'] ?? 0) !== $userId && !is_admin()) return 'Bạn không có quyền hủy đơn này.';
    if ($req['status'] !== 'PENDING') return 'Chỉ hủy được đơn đang chờ duyệt.';
    with_tx(function () use ($type, $id) {
        q("UPDATE request_approval_logs SET status = 'CANCELLED' WHERE request_type = ? AND request_id = ? AND status IN ('WAITING','PENDING')", [$type, $id]);
        q('UPDATE ' . REQUEST_TYPES[$type]['table'] . " SET status = 'CANCELLED', finished_at = NOW() WHERE id = ?", [$id]);
    });
    log_activity('request_cancel', 'Hủy ' . REQUEST_TYPES[$type]['label'] . " #$id");
    return null;
}

/* =====================================================================
 *  TRUY VẤN HIỂN THỊ
 * ===================================================================== */

/** Dòng thời gian duyệt của 1 đơn */
function approval_timeline(string $type, int $id): array
{
    return q_all(
        'SELECT l.*, u.full_name AS approver_name, p.name AS position_name, a.full_name AS acted_name
         FROM request_approval_logs l
         JOIN users u ON u.id = l.approver_id
         LEFT JOIN positions p ON p.id = l.approver_position_id
         LEFT JOIN users a ON a.id = l.acted_by
         WHERE l.request_type = ? AND l.request_id = ? ORDER BY l.step_order, l.id', [$type, $id]);
}

/** Số đơn đang chờ người này duyệt */
function pending_count(int $userId): int
{
    return (int) q_val("SELECT COUNT(*) FROM request_approval_logs WHERE approver_id = ? AND status = 'PENDING' AND action_type = 'APPROVE'", [$userId]);
}

/** Người này có được xem đơn không: chủ đơn, admin, HR, hoặc người có tên trong luồng duyệt */
function can_view_request(array $req, string $type): bool
{
    if ((int) $req['user_id'] === current_user_id() || has_role('admin', 'hr')) return true;
    return (bool) q_val('SELECT 1 FROM request_approval_logs WHERE request_type = ? AND request_id = ? AND approver_id = ? LIMIT 1', [$type, $req['id'], current_user_id()]);
}
