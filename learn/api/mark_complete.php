<?php
/** POST lesson_id -> đánh dấu hoàn thành, trả về % tiến độ mới */
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.learn');

if (!is_post()) json_response(['ok' => false, 'error' => 'Method not allowed'], 405);

$lesson = q_one('SELECT id, course_id FROM lessons WHERE id = ?', [input_int('lesson_id')]);
if (!$lesson || !is_enrolled((int) $lesson['course_id'])) {
    json_response(['ok' => false, 'error' => 'Bạn chưa ghi danh khóa học này.'], 403);
}

q('INSERT INTO lesson_progress (user_id, lesson_id, is_completed, completed_at) VALUES (?, ?, 1, NOW())
   ON DUPLICATE KEY UPDATE is_completed = 1, completed_at = NOW()', [current_user_id(), $lesson['id']]);

$progress = update_course_progress(current_user_id(), (int) $lesson['course_id']);
$gain = on_lesson_completed(current_user_id(), (int) $lesson['id'], (int) $lesson['course_id']);
json_response(['ok' => true, 'progress' => $progress, 'course_done' => $gain['course_done'], 'streak' => $gain['streak'],
               'badges' => array_map(fn($c) => BADGES[$c][0], $gain['new_badges'])]);
