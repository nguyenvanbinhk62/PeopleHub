<?php
/**
 * API CHAT (AJAX + Polling)
 *
 *  GET  ?action=poll&room_id=1&after_id=0   -> tin nhắn mới của phòng đang mở + danh sách phòng (unread)
 *  GET  ?action=users&q=abc                 -> tìm người để chat 1-1
 *  POST action=send        room_id, message, [file]
 *  POST action=private     user_id          -> tìm/tạo phòng 1-1, trả về room_id
 *  POST action=group       name, members[]  -> tạo nhóm chat
 *
 * Nguyên tắc: mọi thao tác đều kiểm tra user có là thành viên phòng không.
 */
require_once __DIR__ . '/../../includes/init.php';
require_permission('chat.use');

$uid = current_user_id();
$action = input('action');

/** Kiểm tra thành viên phòng, trả về bản ghi chat_members */
function member_or_fail(int $roomId, int $uid): array
{
    $m = q_one('SELECT * FROM chat_members WHERE room_id = ? AND user_id = ?', [$roomId, $uid]);
    if (!$m) json_response(['ok' => false, 'error' => 'Bạn không ở trong phòng chat này.'], 403);
    return $m;
}

/** Danh sách phòng của user, kèm tin cuối & số tin chưa đọc */
function room_list(int $uid): array
{
    $rooms = q_all(
        "SELECT r.id, r.type, r.name, r.course_id, cm.last_read_id,
                (SELECT COUNT(*) FROM messages m WHERE m.room_id = r.id AND m.id > cm.last_read_id AND m.user_id <> ?) AS unread,
                lm.id AS last_id, COALESCE(lm.message, CONCAT('Tệp: ', lm.file_name)) AS last_message, lm.created_at AS last_at
         FROM chat_members cm
         JOIN chat_rooms r ON r.id = cm.room_id
         LEFT JOIN messages lm ON lm.id = (SELECT MAX(id) FROM messages WHERE room_id = r.id)
         WHERE cm.user_id = ?
         ORDER BY COALESCE(lm.id, 0) DESC, r.id DESC", [$uid, $uid]
    );
    // Phòng 1-1: hiển thị tên + trạng thái online của người kia
    foreach ($rooms as &$r) {
        $r['online'] = false;
        if ($r['type'] === 'private') {
            $other = q_one('SELECT u.full_name, u.last_seen > NOW() - INTERVAL 2 MINUTE AS online FROM chat_members cm
                            JOIN users u ON u.id = cm.user_id WHERE cm.room_id = ? AND cm.user_id <> ? LIMIT 1', [$r['id'], $uid]);
            $r['name']   = $other['full_name'] ?? '(người dùng đã xóa)';
            $r['online'] = (bool) ($other['online'] ?? false);
        }
        $r['last_message'] = $r['last_message'] !== null ? mb_strimwidth($r['last_message'], 0, 40, '…') : null;
        $r['unread'] = (int) $r['unread'];
    }
    return $rooms;
}

switch ($action) {

    /* ---------- Lấy tin mới (gọi mỗi 2 giây) ---------- */
    case 'poll':
        $roomId  = input_int('room_id');
        $afterId = input_int('after_id');
        $messages = [];

        if ($roomId) {
            member_or_fail($roomId, $uid);
            if ($afterId === 0) {
                // Lần đầu mở phòng: lấy 50 tin gần nhất
                $messages = array_reverse(q_all(
                    'SELECT m.id, m.user_id, m.message, m.file_url, m.file_name, m.created_at, u.full_name
                     FROM messages m JOIN users u ON u.id = m.user_id WHERE m.room_id = ? ORDER BY m.id DESC LIMIT 50', [$roomId]
                ));
            } else {
                $messages = q_all(
                    'SELECT m.id, m.user_id, m.message, m.file_url, m.file_name, m.created_at, u.full_name
                     FROM messages m JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND m.id > ? ORDER BY m.id LIMIT 200', [$roomId, $afterId]
                );
            }
            // Chỉ đánh dấu "đã đọc" khi người dùng đang mở tab (visible=1); tab ẩn thì chưa tính là đã xem
            $readTo = $messages ? (int) end($messages)['id'] : $afterId;
            if ($readTo && input_int('visible')) {
                q('UPDATE chat_members SET last_read_id = GREATEST(last_read_id, ?) WHERE room_id = ? AND user_id = ?', [$readTo, $roomId, $uid]);
            }
            foreach ($messages as &$m) {
                $m['id']      = (int) $m['id'];
                $m['is_mine'] = (int) $m['user_id'] === $uid;
                $m['time']    = date('H:i d/m', strtotime($m['created_at']));
            }
            unset($m);
        }
        $seen = []; $call = null;
        if ($roomId) {
            // Những người khác đã đọc tới tin nào (để hiển thị "Đã xem")
            $seen = q_all('SELECT cm.user_id, u.full_name, cm.last_read_id FROM chat_members cm JOIN users u ON u.id = cm.user_id
                           WHERE cm.room_id = ? AND cm.user_id <> ? AND cm.last_read_id > 0', [$roomId, $uid]);
            foreach ($seen as &$sn) $sn['last_read_id'] = (int) $sn['last_read_id'];
            unset($sn);
            $cm = q_all('SELECT u.full_name, cm.mode FROM call_members cm JOIN users u ON u.id = cm.user_id
                         WHERE cm.room_id = ? AND cm.last_ping > NOW() - INTERVAL 10 SECOND ORDER BY cm.joined_at', [$roomId]);
            if ($cm) $call = ['mode' => $cm[0]['mode'], 'count' => count($cm), 'names' => array_column($cm, 'full_name')];
        }
        json_response(['ok' => true, 'messages' => $messages, 'rooms' => room_list($uid), 'seen' => $seen, 'call' => $call]);

    /* ---------- Gửi tin nhắn ---------- */
    case 'send':
        if (!is_post()) json_response(['ok' => false, 'error' => 'POST only'], 405);
        $roomId = input_int('room_id');
        member_or_fail($roomId, $uid);
        $text = trim((string) ($_POST['message'] ?? ''));
        if (mb_strlen($text) > 2000) json_response(['ok' => false, 'error' => 'Tin nhắn quá dài (tối đa 2000 ký tự).'], 422);
        try {
            $file = upload_file('file', 'chat');
        } catch (RuntimeException $ex) {
            json_response(['ok' => false, 'error' => $ex->getMessage()], 422);
        }
        $fileName = $file ? mb_substr(preg_replace('/[\x00-\x1F]/', '', basename(str_replace('\\', '/', $_FILES['file']['name']))), 0, 255) : null;
        if ($text === '' && !$file) json_response(['ok' => false, 'error' => 'Tin nhắn trống.'], 422);

        // Chống spam đơn giản: tối đa 1 tin / 0.5 giây
        if (!empty($_SESSION['last_msg_at']) && microtime(true) - $_SESSION['last_msg_at'] < 0.5) {
            json_response(['ok' => false, 'error' => 'Bạn gửi quá nhanh.'], 429);
        }
        $_SESSION['last_msg_at'] = microtime(true);

        q('INSERT INTO messages (room_id, user_id, message, file_url, file_name) VALUES (?,?,?,?,?)', [$roomId, $uid, $text !== '' ? $text : null, $file, $fileName]);
        $id = (int) db()->lastInsertId();
        // Lưu ý: KHÔNG cập nhật last_read_id ở đây — để lần poll kế tiếp lấy tin về hiển thị
        json_response(['ok' => true, 'id' => $id]);

    /* ---------- Mở chat 1-1 ---------- */
    case 'private':
        if (!is_post()) json_response(['ok' => false, 'error' => 'POST only'], 405);
        $otherId = input_int('user_id');
        if ($otherId === $uid || !q_val("SELECT 1 FROM users WHERE id = ? AND status = 'active'", [$otherId])) {
            json_response(['ok' => false, 'error' => 'Người dùng không hợp lệ.'], 422);
        }
        // Tìm phòng private đã có đúng 2 người này
        $roomId = q_val(
            "SELECT r.id FROM chat_rooms r
             JOIN chat_members a ON a.room_id = r.id AND a.user_id = ?
             JOIN chat_members b ON b.room_id = r.id AND b.user_id = ?
             WHERE r.type = 'private' LIMIT 1", [$uid, $otherId]
        );
        if (!$roomId) {
            db()->beginTransaction();
            q("INSERT INTO chat_rooms (type, created_by) VALUES ('private', ?)", [$uid]);
            $roomId = (int) db()->lastInsertId();
            q('INSERT INTO chat_members (room_id, user_id) VALUES (?, ?), (?, ?)', [$roomId, $uid, $roomId, $otherId]);
            db()->commit();
        }
        json_response(['ok' => true, 'room_id' => (int) $roomId]);

    /* ---------- Tạo nhóm ---------- */
    case 'group':
        if (!is_post()) json_response(['ok' => false, 'error' => 'POST only'], 405);
        $name = input('name');
        $members = array_unique(array_map('intval', $_POST['members'] ?? []));
        if ($name === '' || !$members) json_response(['ok' => false, 'error' => 'Nhập tên nhóm và chọn thành viên.'], 422);
        db()->beginTransaction();
        q("INSERT INTO chat_rooms (name, type, created_by) VALUES (?, 'group', ?)", [$name, $uid]);
        $roomId = (int) db()->lastInsertId();
        foreach (array_merge([$uid], $members) as $m) {
            q("INSERT IGNORE INTO chat_members (room_id, user_id) SELECT ?, id FROM users WHERE id = ? AND status = 'active'", [$roomId, $m]);
        }
        db()->commit();
        json_response(['ok' => true, 'room_id' => $roomId]);

    /* ---------- Tìm người dùng ---------- */
    case 'users':
        $kw = '%' . input('q') . '%';
        $users = q_all("SELECT id, full_name, role, last_seen > NOW() - INTERVAL 2 MINUTE AS online FROM users
                        WHERE id <> ? AND status = 'active' AND (full_name LIKE ? OR username LIKE ?) ORDER BY full_name LIMIT 20", [$uid, $kw, $kw]);
        foreach ($users as &$u) { $u['role_label'] = role_label($u['role']); $u['online'] = (bool) $u['online']; }
        json_response(['ok' => true, 'users' => $users]);

    /* ---------- Tìm trong tin nhắn (room_id = 0 -> tất cả phòng của mình) ---------- */
    case 'search':
        $kw = trim(input('q'));
        if (mb_strlen($kw) < 2) json_response(['ok' => true, 'results' => []]);
        $roomId = input_int('room_id');
        if ($roomId) member_or_fail($roomId, $uid);
        $like = '%' . addcslashes($kw, '%_\\') . '%';
        $scope = $roomId ? 'm.room_id = ?' : 'm.room_id IN (SELECT room_id FROM chat_members WHERE user_id = ?)';
        $rows = q_all("SELECT m.id, m.room_id, m.message, m.file_name, m.created_at, u.full_name, r.type, r.name AS room_name
                       FROM messages m JOIN users u ON u.id = m.user_id JOIN chat_rooms r ON r.id = m.room_id
                       WHERE $scope AND (m.message LIKE ? OR m.file_name LIKE ?) ORDER BY m.id DESC LIMIT 50", [$roomId ?: $uid, $like, $like]);
        foreach ($rows as &$r) {
            if ($r['type'] === 'private') {
                $r['room_name'] = q_val('SELECT u.full_name FROM chat_members cm JOIN users u ON u.id = cm.user_id WHERE cm.room_id = ? AND cm.user_id <> ? LIMIT 1', [$r['room_id'], $uid]) ?: 'Chat 1-1';
            }
            $r['time'] = date('H:i d/m/Y', strtotime($r['created_at']));
        }
        unset($r);
        json_response(['ok' => true, 'results' => $rows]);

    /* ---------- Tổng số tin chưa đọc (cho biểu tượng chat nổi) ---------- */
    case 'unread':
        $rows = q_all('SELECT cm.room_id,
                         (SELECT COUNT(*) FROM messages m WHERE m.room_id = cm.room_id AND m.id > cm.last_read_id AND m.user_id <> ?) AS n,
                         (SELECT MAX(id) FROM messages WHERE room_id = cm.room_id) AS last_id
                       FROM chat_members cm WHERE cm.user_id = ?', [$uid, $uid]);
        $total = 0; $roomPick = 0; $best = 0;
        foreach ($rows as $r) {
            if ((int) $r['n'] > 0) { $total += (int) $r['n']; if ((int) $r['last_id'] > $best) { $best = (int) $r['last_id']; $roomPick = (int) $r['room_id']; } }
        }
        json_response(['ok' => true, 'total' => $total, 'room_id' => $roomPick]);

    default:
        json_response(['ok' => false, 'error' => 'Hành động không hợp lệ.'], 400);
}
