<?php
/** TẢI FILE ĐÍNH KÈM CỦA ĐƠN NHẬP LỊCH HÀNG LOẠT — chỉ người xem được đơn (chủ đơn, admin, HR, người trong luồng duyệt) */
require_once __DIR__ . '/../includes/init.php';
require_login();

$id = input_int('id');
$req = $id ? request_get('SCHEDULE_BATCH', $id) : null;
if (!$req || !can_view_request($req, 'SCHEDULE_BATCH')) deny('Không tìm thấy đơn hoặc bạn không có quyền xem.');
$file = schedule_batch_file($id);
if (!$file) deny('Đơn này không có file đính kèm.');

log_activity('download', "Tải file đính kèm đơn nhập lịch #$id");
$mime = $file['ext'] === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8';
$dl = rawurlencode($file['name']);
header('Content-Type: ' . $mime);
header("Content-Disposition: attachment; filename=\"" . preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']) . "\"; filename*=UTF-8''$dl");
header('Content-Length: ' . $file['size']);
header('X-Content-Type-Options: nosniff');
readfile($file['path']);
exit;
