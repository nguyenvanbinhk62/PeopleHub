<?php
/**
 * Chứng chỉ hoàn thành khóa học (PDF, có mã xác thực)
 *   certificate.php?id=CERT_ID            -> xem PDF   (&download=1 để tải về)
 *   certificate.php?course_id=COURSE_ID   -> học viên đã hoàn thành 100% -> cấp (nếu chưa có) rồi mở PDF
 */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();

if ($courseId = input_int('course_id')) {
    if (!course_completed($uid, $courseId)) {
        flash('warning', 'Bạn cần hoàn thành 100% bài học của khóa để nhận chứng chỉ.');
        redirect('learn/courses/view.php?id=' . $courseId);
    }
    check_course_completion($uid, $courseId);          // cấp + cộng điểm + thông báo (nếu lần đầu)
    $cert = issue_certificate($uid, $courseId);
} else {
    $cert = q_one('SELECT * FROM certificates WHERE id = ?', [input_int('id')]);
}
if (!$cert) deny('Không tìm thấy chứng chỉ.');

$course = q_one('SELECT c.*, t.full_name AS teacher_name FROM courses c JOIN users t ON t.id = c.teacher_id WHERE c.id = ?', [$cert['course_id']]);
if ((int) $cert['user_id'] !== $uid && !has_role('admin') && !can_manage_course($course)) deny('Bạn không có quyền xem chứng chỉ này.');

$holder  = q_val('SELECT full_name FROM users WHERE id = ?', [$cert['user_id']]);
$minutes = (int) q_val('SELECT COALESCE(SUM(duration),0) FROM lessons WHERE course_id = ?', [$cert['course_id']]);
$lessonN = (int) q_val('SELECT COUNT(*) FROM lessons WHERE course_id = ?', [$cert['course_id']]);
$verify  = app_origin() . url('learn/verify.php?code=' . $cert['code']);     // không tin header Host do client gửi (đặt APP_URL trong config.local.php)

define('FPDF_FONTPATH', __DIR__ . '/lib/tfpdf/font/');
require_once __DIR__ . '/lib/tfpdf/tfpdf.php';
require_once __DIR__ . '/lib/tfpdf/font/unifont/ttfonts.php';

$pdf = new tFPDF('L', 'mm', 'A4');
$pdf->SetTitle('Chứng chỉ - ' . $course['title'], true);
$pdf->SetAuthor(APP_NAME, true);
$pdf->SetAutoPageBreak(false);
$pdf->AddFont('Sans', '', 'DejaVuSans.ttf', true);
$pdf->AddFont('Sans', 'B', 'DejaVuSans-Bold.ttf', true);
$pdf->AddFont('Serif', 'B', 'DejaVuSerif-Bold.ttf', true);
$pdf->AddPage();

$navy = [23, 52, 110]; $gold = [191, 144, 0]; $gray = [90, 90, 90];
// Khung
$pdf->SetDrawColor(...$navy); $pdf->SetLineWidth(2.2); $pdf->Rect(8, 8, 281, 194);
$pdf->SetDrawColor(...$gold); $pdf->SetLineWidth(0.6); $pdf->Rect(13, 13, 271, 184);
// Dải trang trí trên cùng
$pdf->SetFillColor(...$navy); $pdf->Rect(13, 13, 271, 3, 'F');
$pdf->SetFillColor(...$gold); $pdf->Rect(13, 16, 271, 1, 'F');

$pdf->SetTextColor(...$gray); $pdf->SetFont('Sans', 'B', 12);
$pdf->SetXY(13, 26); $pdf->Cell(271, 6, mb_strtoupper(APP_NAME), 0, 1, 'C');

$pdf->SetTextColor(...$navy); $pdf->SetFont('Serif', 'B', 34);
$pdf->SetXY(13, 38); $pdf->Cell(271, 16, 'CHỨNG NHẬN HOÀN THÀNH', 0, 1, 'C');
$pdf->SetTextColor(...$gold); $pdf->SetFont('Sans', 'B', 13);
$pdf->SetXY(13, 55); $pdf->Cell(271, 7, 'CERTIFICATE OF COMPLETION', 0, 1, 'C');

$pdf->SetTextColor(...$gray); $pdf->SetFont('Sans', '', 14);
$pdf->SetXY(13, 72); $pdf->Cell(271, 8, 'Chứng nhận rằng', 0, 1, 'C');

$pdf->SetTextColor(...$navy); $pdf->SetFont('Serif', 'B', 32);
$pdf->SetXY(13, 84); $pdf->Cell(271, 16, $holder, 0, 1, 'C');
$pdf->SetDrawColor(...$gold); $pdf->SetLineWidth(0.5); $pdf->Line(78, 102, 219, 102);

$pdf->SetTextColor(...$gray); $pdf->SetFont('Sans', '', 14);
$pdf->SetXY(13, 108); $pdf->Cell(271, 8, 'đã hoàn thành khóa học', 0, 1, 'C');

$pdf->SetTextColor(...$navy); $pdf->SetFont('Sans', 'B', 21);
$pdf->SetXY(30, 119); $pdf->MultiCell(237, 10, $course['title'], 0, 'C');

$pdf->SetTextColor(...$gray); $pdf->SetFont('Sans', '', 11.5);
$info = $lessonN . ' bài học' . ($minutes ? ' · ' . $minutes . ' phút' : '') . ' · Giảng viên: ' . $course['teacher_name'];
$pdf->SetXY(13, 143); $pdf->Cell(271, 7, $info, 0, 1, 'C');

// Chân trang: ngày cấp | mã xác thực | chữ ký
$pdf->SetDrawColor(...$gray); $pdf->SetLineWidth(0.3);
$pdf->Line(30, 176, 95, 176); $pdf->Line(202, 176, 267, 176);
$pdf->SetFont('Sans', 'B', 12); $pdf->SetTextColor(...$navy);
$pdf->SetXY(30, 169); $pdf->Cell(65, 6, date('d/m/Y', strtotime($cert['issued_at'])), 0, 0, 'C');
$pdf->SetXY(202, 169); $pdf->Cell(65, 6, $course['teacher_name'], 0, 0, 'C');
$pdf->SetFont('Sans', '', 9.5); $pdf->SetTextColor(...$gray);
$pdf->SetXY(30, 177); $pdf->Cell(65, 5, 'Ngày cấp', 0, 0, 'C');
$pdf->SetXY(202, 177); $pdf->Cell(65, 5, 'Giảng viên', 0, 0, 'C');

$pdf->SetDrawColor(...$gold); $pdf->SetLineWidth(0.6); $pdf->Rect(108, 157, 81, 29);
$pdf->SetTextColor(...$gray); $pdf->SetFont('Sans', '', 9);
$pdf->SetXY(108, 160); $pdf->Cell(81, 5, 'MÃ XÁC THỰC', 0, 1, 'C');
$pdf->SetTextColor(...$navy); $pdf->SetFont('Sans', 'B', 15);
$pdf->SetXY(108, 166); $pdf->Cell(81, 8, $cert['code'], 0, 1, 'C');
$pdf->SetTextColor(...$gray); $pdf->SetFont('Sans', '', 7);
$pdf->SetXY(108, 175); $pdf->Cell(81, 4, 'Kiểm tra tính hợp lệ tại:', 0, 1, 'C');
$pdf->SetXY(100, 179.5); $pdf->Cell(97, 3.5, $verify, 0, 0, 'C', false, $verify);

$file = 'chung-chi-' . $cert['code'] . '.pdf';
$pdf->Output(input_int('download') ? 'D' : 'I', $file, true);
