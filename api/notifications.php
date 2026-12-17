<?php
/**
 * API THÔNG BÁO (chuông trên thanh menu)
 *  GET  ?action=count     -> số thông báo chưa đọc
 *  GET  ?action=list      -> 8 thông báo mới nhất
 *  POST action=read_all   -> đánh dấu tất cả đã đọc
 */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();
$unread = fn() => (int) q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);

switch (input('action')) {
    case 'count':
        if (function_exists('generate_reminders')) { try { generate_reminders($uid); } catch (Throwable $e) {} }   // tạo nhắc nhở đến hạn
        json_response(['ok' => true, 'count' => $unread()]);

    case 'list':
        $items = q_all('SELECT id, title, type, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 8', [$uid]);
        foreach ($items as &$n) {
            [$n['icon'], $n['color']] = notif_meta($n['type']);
            $n['time'] = time_ago($n['created_at']);
            $n['href'] = url('notifications.php?open=' . $n['id']);
            $n['is_read'] = (int) $n['is_read'];
        }
        json_response(['ok' => true, 'items' => $items, 'count' => $unread()]);

    case 'read_all':
        if (!is_post()) json_response(['ok' => false, 'error' => 'POST only'], 405);
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
        json_response(['ok' => true, 'count' => 0]);

    default:
        json_response(['ok' => false, 'error' => 'Hành động không hợp lệ.'], 400);
}
