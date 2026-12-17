<?php
/** Xuất báo cáo học tập: ?format=xlsx|pdf&course_id=&from=&to= */
require_once __DIR__ . '/../../includes/init.php';
require_permission('course.manage');
require_once BASE_PATH . '/includes/learn/xlsx.php';
require_once BASE_PATH . '/includes/learn/report.php';

$d = report_data(input_int('course_id'), input('from') ?: null, input('to') ?: null);
$name = 'bao-cao-hoc-tap-' . date('Ymd-His');
if (input('format') === 'pdf') {
    if (!is_file(BASE_PATH . '/lib/tfpdf/tfpdf.php')) { flash('warning', 'Chưa cài thư viện PDF (lib/tfpdf) nên chưa xuất được PDF. Hãy dùng Excel.'); redirect('learn/reports/index.php'); }
    require_once BASE_PATH . '/includes/learn/report_pdf.php';
    $bytes = report_build_pdf($d)->Output('S');
    log_activity('export', 'Xuất báo cáo học tập (PDF)');
    header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="' . $name . '.pdf"'); echo $bytes; exit;
}
log_activity('export', 'Xuất báo cáo học tập (Excel)');
report_build_xlsx($d)->output($name . '.xlsx');
