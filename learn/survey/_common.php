<?php
/** Hàm dùng riêng cho module khảo sát (các loại câu hỏi giống Microsoft Forms) */

const SURVEY_TYPES = [
    'radio'     => 'Lựa chọn (chọn 1)',
    'checkbox'  => 'Lựa chọn (chọn nhiều)',
    'select'    => 'Lựa chọn (menu thả xuống)',
    'shorttext' => 'Văn bản ngắn',
    'text'      => 'Văn bản dài',
    'rating'    => 'Xếp loại',
    'date'      => 'Ngày',
    'datetime'  => 'Ngày & giờ',
    'time'      => 'Giờ',
    'number'    => 'Số',
    'ranking'   => 'Xếp thứ tự',
    'likert'    => 'Likert',
    'nps'       => 'Net Promoter Score®',
    'section'   => 'Mục (tiêu đề)',
];
const SURVEY_CHOICE = ['radio', 'checkbox', 'select'];                             // chọn trong danh sách
const SURVEY_WITH_OPTIONS = ['radio', 'checkbox', 'select', 'ranking', 'likert'];  // loại có bản ghi survey_options

function survey_or_deny(int $id): array
{
    $s = q_one('SELECT s.*, c.teacher_id FROM surveys s LEFT JOIN courses c ON c.id = s.course_id WHERE s.id = ?', [$id]);
    if (!$s) deny('Không tìm thấy khảo sát.');
    return $s;
}

function can_manage_survey(array $s): bool
{
    return has_role('admin') || (int) $s['created_by'] === current_user_id() || (int) ($s['teacher_id'] ?? 0) === current_user_id();
}

function survey_questions(int $surveyId): array
{
    $questions = q_all('SELECT * FROM survey_questions WHERE survey_id = ? ORDER BY order_num, id', [$surveyId]);
    foreach ($questions as &$qs) {
        $qs['options']  = q_all('SELECT * FROM survey_options WHERE question_id = ? ORDER BY id', [$qs['id']]);
        $qs['settings'] = json_decode((string) ($qs['settings'] ?? ''), true) ?: [];
    }
    return $questions;
}

/** Kiểm tra & chuẩn hóa câu trả lời đơn (văn bản/ngày/giờ/số/xếp loại/NPS); trả null nếu sai định dạng hoặc trống */
function survey_clean(array $qs, string $v): ?string
{
    $v = trim($v);
    if ($v === '') return null;
    switch ($qs['type']) {
        case 'date':     $d = DateTime::createFromFormat('Y-m-d', $v);       return ($d && $d->format('Y-m-d') === $v) ? $v : null;
        case 'time':     return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
        case 'datetime': $d = DateTime::createFromFormat('Y-m-d\TH:i', $v);  return ($d && $d->format('Y-m-d\TH:i') === $v) ? $v : null;
        case 'number':   return is_numeric($v) ? $v : null;
        case 'rating':   $L = (int) ($qs['settings']['levels'] ?? 5); return (ctype_digit($v) && (int) $v >= 1 && (int) $v <= $L) ? (string) (int) $v : null;
        case 'nps':      return (ctype_digit($v) && (int) $v <= 10) ? (string) (int) $v : null;
        case 'shorttext': return mb_substr($v, 0, 255);
        default:         return mb_substr($v, 0, 5000);
    }
}
