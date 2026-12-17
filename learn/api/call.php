<?php
/**
 * API GỌI THOẠI / VIDEO — WebRTC, tín hiệu (signaling) đi qua PHP + MySQL bằng polling 1 giây.
 * Âm thanh/hình ảnh đi trực tiếp giữa các trình duyệt (peer-to-peer), server chỉ chuyển "lời mời kết nối".
 *
 *  POST action=join   room_id, mode(audio|video)
 *  GET  action=poll   room_id, after_id   -> danh sách người trong cuộc gọi + tín hiệu gửi cho mình
 *  POST action=signal room_id, to_user, type(offer|reneg|answer|ice), payload
 *  POST action=leave  room_id
 */
require_once __DIR__ . '/../../includes/init.php';
require_permission('chat.use');

$uid = current_user_id();
$action = input('action');
$roomId = input_int('room_id');
if (!q_val('SELECT 1 FROM chat_members WHERE room_id = ? AND user_id = ?', [$roomId, $uid])) {
    json_response(['ok' => false, 'error' => 'Bạn không ở trong phòng chat này.'], 403);
}

/** Người đang trong cuộc gọi (có tín hiệu trong 10 giây gần nhất) */
function call_members(int $roomId): array
{
    return q_all('SELECT u.id, u.full_name, cm.mode FROM call_members cm JOIN users u ON u.id = cm.user_id
                  WHERE cm.room_id = ? AND cm.last_ping > NOW() - INTERVAL 10 SECOND ORDER BY cm.joined_at', [$roomId]);
}
function sys_message(int $roomId, int $uid, string $text): void
{
    q('INSERT INTO messages (room_id, user_id, message) VALUES (?,?,?)', [$roomId, $uid, $text]);
}

switch ($action) {
    case 'join':
        if (!is_post()) json_response(['ok' => false, 'error' => 'POST only'], 405);
        $mode = input('mode') === 'audio' ? 'audio' : 'video';
        $others = array_filter(call_members($roomId), fn($m) => (int) $m['id'] !== $uid);
        q('DELETE FROM call_signals WHERE room_id = ? AND (to_user = ? OR from_user = ?)', [$roomId, $uid, $uid]);
        q('DELETE FROM call_signals WHERE created_at < NOW() - INTERVAL 5 MINUTE');
        q('INSERT INTO call_members (room_id, user_id, mode, joined_at, last_ping) VALUES (?,?,?,NOW(),NOW())
           ON DUPLICATE KEY UPDATE mode = VALUES(mode), joined_at = NOW(), last_ping = NOW()', [$roomId, $uid, $mode]);
        if (!$others) sys_message($roomId, $uid, $mode === 'audio' ? 'Đã bắt đầu cuộc gọi thoại.' : 'Đã bắt đầu cuộc họp video.');
        json_response(['ok' => true, 'me' => $uid, 'ice' => CALL_ICE_SERVERS]);

    case 'poll':
        q('UPDATE call_members SET last_ping = NOW() WHERE room_id = ? AND user_id = ?', [$roomId, $uid]);
        $signals = q_all('SELECT id, from_user, type, payload FROM call_signals WHERE room_id = ? AND to_user = ? AND id > ? ORDER BY id LIMIT 100',
                         [$roomId, $uid, input_int('after_id')]);
        $members = call_members($roomId);
        foreach ($members as &$m) $m['id'] = (int) $m['id'];
        foreach ($signals as &$s) { $s['id'] = (int) $s['id']; $s['from_user'] = (int) $s['from_user']; }
        json_response(['ok' => true, 'members' => $members, 'signals' => $signals]);

    case 'signal':
        if (!is_post()) json_response(['ok' => false, 'error' => 'POST only'], 405);
        $to = input_int('to_user');
        $type = input('type');
        $payload = (string) ($_POST['payload'] ?? '');
        if (!in_array($type, ['offer', 'reneg', 'answer', 'ice'], true) || strlen($payload) > 60000
            || !q_val('SELECT 1 FROM chat_members WHERE room_id = ? AND user_id = ?', [$roomId, $to])) {
            json_response(['ok' => false, 'error' => 'Tín hiệu không hợp lệ.'], 422);
        }
        q('INSERT INTO call_signals (room_id, from_user, to_user, type, payload) VALUES (?,?,?,?,?)', [$roomId, $uid, $to, $type, $payload]);
        json_response(['ok' => true]);

    case 'leave':
        q('DELETE FROM call_members WHERE room_id = ? AND user_id = ?', [$roomId, $uid]);
        q('DELETE FROM call_signals WHERE room_id = ? AND (to_user = ? OR from_user = ?)', [$roomId, $uid, $uid]);
        if (!call_members($roomId)) sys_message($roomId, $uid, 'Cuộc gọi đã kết thúc.');
        json_response(['ok' => true]);

    default:
        json_response(['ok' => false, 'error' => 'Hành động không hợp lệ.'], 400);
}
