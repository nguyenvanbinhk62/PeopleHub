<?php
/**
 * XUẤT PDF báo cáo: trang dashboard (KPI + biểu đồ vẽ trực tiếp) + toàn bộ bảng dữ liệu.
 * Dùng tFPDF (đã có sẵn trong lib/) nên hỗ trợ tiếng Việt, không cần cài thêm gì.
 *
 *   $pdf = report_build_pdf($data);  $bytes = $pdf->Output('S');
 */
if (!defined('FPDF_FONTPATH')) define('FPDF_FONTPATH', BASE_PATH . '/lib/tfpdf/font/');
require_once BASE_PATH . '/lib/tfpdf/tfpdf.php';
require_once BASE_PATH . '/lib/tfpdf/font/unifont/ttfonts.php';

class ReportPDF extends tFPDF
{
    public string $footerText = '';
    public array $palette = [[13, 110, 253], [25, 135, 84], [255, 193, 7], [220, 53, 69], [13, 202, 240], [111, 66, 193], [253, 126, 20], [108, 117, 125]];
    private array $navy = [23, 52, 110];

    public function __construct()
    {
        parent::__construct('L', 'mm', 'A4');
        $this->AddFont('Sans', '', 'DejaVuSans.ttf', true);
        $this->AddFont('Sans', 'B', 'DejaVuSans-Bold.ttf', true);
        $this->SetAutoPageBreak(true, 14);
        $this->SetMargins(10, 10, 10);
        $this->AliasNbPages();
        $this->SetFont('Sans', '', 9);
    }

    public function Header() {}

    public function Footer()
    {
        $this->SetY(-9);
        $this->SetFont('Sans', '', 7.5);
        $this->SetTextColor(120, 120, 120);
        $this->SetDrawColor(220, 220, 220);
        $this->Line(10, $this->GetY() - 1, 287, $this->GetY() - 1);
        $this->Cell(200, 5, $this->footerText, 0, 0, 'L');
        $this->Cell(77, 5, 'Trang ' . $this->PageNo() . '/{nb}', 0, 0, 'R');
    }

    /* ---------- Tiêu đề / khối ---------- */

    public function banner(string $title, array $lines): void
    {
        $this->SetFillColor(...$this->navy);
        $this->Rect(10, 10, 277, 24, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetXY(14, 12.5);
        $this->SetFont('Sans', 'B', 16);
        $this->Cell(200, 8, $title, 0, 1);
        $this->SetFont('Sans', '', 8.5);
        $y = 21;
        foreach ($lines as $ln) { $this->SetXY(14, $y); $this->Cell(200, 4.5, $ln, 0, 0); $y += 4.6; }
        $this->SetTextColor(0, 0, 0);
        $this->SetY(38);
    }

    public function sectionTitle(string $t): void
    {
        if ($this->GetY() > 180) $this->AddPage();
        $this->SetFont('Sans', 'B', 12);
        $this->SetTextColor(...$this->navy);
        $this->SetX(10);
        $this->Cell(0, 8, $t, 0, 1);
        $this->SetDrawColor(...$this->navy);
        $this->SetLineWidth(0.4);
        $this->Line(10, $this->GetY(), 287, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(2);
    }

    public function kpiCard(float $x, float $y, float $w, string $value, string $label, array $color): void
    {
        $this->SetFillColor(247, 249, 252);
        $this->SetDrawColor(225, 230, 240);
        $this->Rect($x, $y, $w, 20, 'DF');
        $this->SetFillColor(...$color);
        $this->Rect($x, $y, 1.6, 20, 'F');
        $this->SetXY($x + 4, $y + 2.5);
        $this->SetFont('Sans', 'B', 15);
        $this->SetTextColor(30, 30, 30);
        $this->Cell($w - 5, 8, $value, 0, 1);
        $this->SetXY($x + 4, $y + 11.5);
        $this->SetFont('Sans', '', 7.5);
        $this->SetTextColor(100, 100, 100);
        $this->Cell($w - 5, 5, $label, 0, 0);
        $this->SetTextColor(0, 0, 0);
    }

    public function panel(float $x, float $y, float $w, float $h, string $title): void
    {
        $this->SetFillColor(255, 255, 255);
        $this->SetDrawColor(215, 220, 230);
        $this->Rect($x, $y, $w, $h, 'DF');
        $this->SetXY($x + 3, $y + 2);
        $this->SetFont('Sans', 'B', 9);
        $this->SetTextColor(40, 40, 40);
        $this->Cell($w - 6, 5, $title, 0, 0);
        $this->SetTextColor(0, 0, 0);
    }

    /* ---------- Biểu đồ ---------- */

    /** Cắt chuỗi cho vừa chiều rộng ($w mm) với font hiện tại */
    private function fit(string $s, float $w): string
    {
        if ($this->GetStringWidth($s) <= $w) return $s;
        while ($s !== '' && $this->GetStringWidth($s . '…') > $w) $s = mb_substr($s, 0, -1);
        return $s . '…';
    }

    /** Cột đứng. $values có thể là mảng nhiều series: [[...],[...]] khi $multi = true */
    public function barChart(float $x, float $y, float $w, float $h, array $labels, array $values, array $color, string $suffix = ''): void
    {
        $n = count($labels);
        if (!$n) return;
        $padL = 9; $padB = 7; $padT = 5;
        $cx = $x + $padL; $cy = $y + $padT; $cw = $w - $padL - 2; $ch = $h - $padT - $padB;
        $max = max(1, ...$values);
        $step = $this->niceStep($max);
        $top = ceil($max / $step) * $step;
        $this->SetFont('Sans', '', 6.5);
        $this->SetDrawColor(232, 235, 240);
        for ($v = 0; $v <= $top + 1e-9; $v += $step) {
            $yy = $cy + $ch - $ch * $v / $top;
            $this->Line($cx, $yy, $cx + $cw, $yy);
            $this->SetTextColor(120, 120, 120);
            $this->SetXY($x, $yy - 1.7);
            $this->Cell($padL - 1.5, 3.4, (string) $v, 0, 0, 'R');
        }
        $slot = $cw / $n;
        $bw = min(14, $slot * 0.62);
        $this->SetFillColor(...$color);
        foreach ($values as $i => $v) {
            $bh = $ch * $v / $top;
            $bx = $cx + $slot * $i + ($slot - $bw) / 2;
            if ($bh > 0) $this->Rect($bx, $cy + $ch - $bh, $bw, $bh, 'F');
            $this->SetTextColor(60, 60, 60);
            $this->SetXY($cx + $slot * $i, $cy + $ch - $bh - 4);
            $this->Cell($slot, 3.4, $v . $suffix, 0, 0, 'C');
            $this->SetTextColor(100, 100, 100);
            $this->SetXY($cx + $slot * $i, $cy + $ch + 1);
            $this->Cell($slot, 3.4, $this->fit((string) $labels[$i], $slot), 0, 0, 'C');
        }
        $this->SetTextColor(0, 0, 0);
    }

    /** Cột ngang (nhãn bên trái, giá trị bên phải) — hợp với danh sách khóa học / bài kiểm tra */
    public function hbarChart(float $x, float $y, float $w, float $h, array $labels, array $values, array $color, float $maxValue = 0, string $suffix = '%'): void
    {
        $n = count($labels);
        if (!$n) { $this->noData($x, $y, $w, $h); return; }
        $labW = min(60, $w * 0.42);
        $valW = 14;
        $barX = $x + $labW + 2; $barW = $w - $labW - $valW - 4;
        $max = $maxValue > 0 ? $maxValue : max(1, ...$values);
        $rowH = min(8, $h / $n);
        $this->SetFont('Sans', '', 7);
        foreach ($labels as $i => $lb) {
            $yy = $y + $i * $rowH;
            $this->SetTextColor(60, 60, 60);
            $this->SetXY($x, $yy);
            $this->Cell($labW, $rowH, $this->fit((string) $lb, $labW - 1), 0, 0, 'R');
            $this->SetFillColor(238, 241, 246);
            $this->Rect($barX, $yy + $rowH * 0.22, $barW, $rowH * 0.56, 'F');
            $bw = $barW * min(1, $values[$i] / $max);
            $this->SetFillColor(...$color);
            if ($bw > 0) $this->Rect($barX, $yy + $rowH * 0.22, $bw, $rowH * 0.56, 'F');
            $this->SetXY($barX + $barW + 1, $yy);
            $this->Cell($valW, $rowH, str_replace('.', ',', (string) $values[$i]) . $suffix, 0, 0, 'L');
        }
        $this->SetTextColor(0, 0, 0);
    }

    /** Đường (1-2 series) */
    public function lineChart(float $x, float $y, float $w, float $h, array $labels, array $series, array $colors, array $names = []): void
    {
        $n = count($labels);
        if ($n < 2) return;
        $padL = 9; $padB = 7; $padT = 7;
        $cx = $x + $padL; $cy = $y + $padT; $cw = $w - $padL - 4; $ch = $h - $padT - $padB;
        $all = array_merge(...$series);
        $max = max(1, ...$all);
        $step = $this->niceStep($max);
        $top = ceil($max / $step) * $step;
        $this->SetFont('Sans', '', 6.5);
        $this->SetDrawColor(232, 235, 240);
        for ($v = 0; $v <= $top + 1e-9; $v += $step) {
            $yy = $cy + $ch - $ch * $v / $top;
            $this->Line($cx, $yy, $cx + $cw, $yy);
            $this->SetTextColor(120, 120, 120);
            $this->SetXY($x, $yy - 1.7);
            $this->Cell($padL - 1.5, 3.4, (string) $v, 0, 0, 'R');
        }
        $every = max(1, (int) ceil($n / 8));
        for ($i = 0; $i < $n; $i += $every) {
            $this->SetXY($cx + $cw * $i / ($n - 1) - 8, $cy + $ch + 1);
            $this->Cell(16, 3.4, (string) $labels[$i], 0, 0, 'C');
        }
        $this->SetLineWidth(0.5);
        foreach ($series as $si => $vals) {
            $this->SetDrawColor(...$colors[$si]);
            $this->SetFillColor(...$colors[$si]);
            $px = $py = null;
            foreach ($vals as $i => $v) {
                $xx = $cx + $cw * $i / ($n - 1);
                $yy = $cy + $ch - $ch * $v / $top;
                if ($px !== null) $this->Line($px, $py, $xx, $yy);
                $px = $xx; $py = $yy;
            }
        }
        $this->SetLineWidth(0.2);
        // chú giải
        $lx = $x + $w - 3;
        foreach (array_reverse(array_keys($series)) as $si) {
            $nm = $names[$si] ?? '';
            if ($nm === '') continue;
            $this->SetFont('Sans', '', 6.5);
            $tw = $this->GetStringWidth($nm) + 1;
            $lx -= $tw;
            $this->SetXY($lx, $y + 2.5);
            $this->SetTextColor(80, 80, 80);
            $this->Cell($tw, 3.5, $nm, 0, 0, 'L');
            $this->SetFillColor(...$colors[$si]);
            $this->Rect($lx - 3.5, $y + 3.7, 2.6, 1.4, 'F');
            $lx -= 6;
        }
        $this->SetTextColor(0, 0, 0);
    }

    /** Biểu đồ vành khuyên + chú giải bên phải */
    public function donut(float $x, float $y, float $w, float $h, array $labels, array $values, array $colors): void
    {
        $total = array_sum($values);
        if ($total <= 0) { $this->noData($x, $y, $w, $h); return; }
        $r = min($h - 4, $w * 0.34) / 2;
        $cx = $x + $r + 3; $cy = $y + $h / 2;
        $a = -M_PI / 2;
        foreach ($values as $i => $v) {
            if ($v <= 0) continue;
            $sweep = 2 * M_PI * $v / $total;
            if ($v >= $total) $sweep = 2 * M_PI - 1e-4;
            $this->ring($cx, $cy, $r, $r * 0.58, $a, $a + $sweep, $colors[$i % count($colors)]);
            $a += $sweep;
        }
        $this->SetFont('Sans', 'B', 11);
        $this->SetTextColor(40, 40, 40);
        $this->SetXY($cx - $r * 0.5, $cy - 3.5);
        $this->Cell($r, 5, (string) $total, 0, 0, 'C');
        $lx = $cx + $r + 6;
        $ly = $cy - count($labels) * 3.6;
        $this->SetFont('Sans', '', 7.5);
        foreach ($labels as $i => $lb) {
            $this->SetFillColor(...$colors[$i % count($colors)]);
            $this->Rect($lx, $ly + $i * 7.2 + 1.2, 3, 3, 'F');
            $this->SetXY($lx + 4.5, $ly + $i * 7.2);
            $this->SetTextColor(60, 60, 60);
            $pct = round($values[$i] * 100 / $total);
            $this->Cell($x + $w - $lx - 5, 5.4, $this->fit($lb, $x + $w - $lx - 5) === $lb ? "$lb: {$values[$i]} ($pct%)" : $this->fit($lb, 20) . ": {$values[$i]}", 0, 0);
        }
        $this->SetTextColor(0, 0, 0);
    }

    /** Hình quạt rỗng giữa (annulus sector) bằng đa giác */
    private function ring(float $cx, float $cy, float $r1, float $r0, float $a0, float $a1, array $rgb): void
    {
        $this->SetFillColor(...$rgb);
        $steps = max(4, (int) ceil(($a1 - $a0) / (M_PI / 36)));
        $pts = [];
        for ($i = 0; $i <= $steps; $i++) { $a = $a0 + ($a1 - $a0) * $i / $steps; $pts[] = [$cx + $r1 * cos($a), $cy + $r1 * sin($a)]; }
        for ($i = $steps; $i >= 0; $i--) { $a = $a0 + ($a1 - $a0) * $i / $steps; $pts[] = [$cx + $r0 * cos($a), $cy + $r0 * sin($a)]; }
        $op = '';
        foreach ($pts as $i => [$px, $py]) {
            $op .= sprintf('%.2F %.2F %s ', $px * $this->k, ($this->h - $py) * $this->k, $i ? 'l' : 'm');
        }
        $this->_out($op . 'h f');
    }

    private function noData(float $x, float $y, float $w, float $h): void
    {
        $this->SetFont('Sans', '', 8);
        $this->SetTextColor(150, 150, 150);
        $this->SetXY($x, $y + $h / 2 - 3);
        $this->Cell($w, 6, 'Chưa có dữ liệu', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }

    private function niceStep(float $max): float
    {
        $raw = $max / 4;
        $p = pow(10, floor(log10(max($raw, 1))));
        foreach ([1, 2, 5, 10] as $m) if ($raw <= $m * $p) return max(1, $m * $p);
        return 10 * $p;
    }

    /* ---------- Bảng dữ liệu có xuống dòng + lặp tiêu đề khi sang trang ---------- */

    private function wrap(string $text, float $w): array
    {
        $text = str_replace(["\r", "\n"], ' ', $text);
        $lines = []; $cur = '';
        foreach (preg_split('/\s+/u', $text) as $word) {
            if ($word === '') continue;
            while ($this->GetStringWidth($word) > $w) {       // từ dài hơn ô (email, URL) -> cắt theo ký tự
                $cut = $word;
                while (mb_strlen($cut) > 1 && $this->GetStringWidth($cut) > $w) $cut = mb_substr($cut, 0, -1);
                if ($cur !== '') { $lines[] = $cur; $cur = ''; }
                $lines[] = $cut;
                $word = mb_substr($word, mb_strlen($cut));
            }
            $try = $cur === '' ? $word : $cur . ' ' . $word;
            if ($this->GetStringWidth($try) <= $w) $cur = $try;
            else { $lines[] = $cur; $cur = $word; }
        }
        if ($cur !== '' || !$lines) $lines[] = $cur;
        return $lines;
    }

    public function dataTable(array $headers, array $widths, array $rows, array $aligns = []): void
    {
        $lh = 4.2;
        $scale = 277 / array_sum($widths);
        $widths = array_map(fn($w) => $w * $scale, $widths);
        $drawHead = function () use ($headers, $widths) {
            $this->SetFont('Sans', 'B', 7.5);
            $this->SetFillColor(...$this->navy);
            $this->SetTextColor(255, 255, 255);
            $this->SetDrawColor(...$this->navy);
            $this->SetX(10);
            foreach ($headers as $i => $h) $this->Cell($widths[$i], 7, $this->fit($h, $widths[$i] - 1.5), 1, 0, 'C', true);
            $this->Ln();
            $this->SetTextColor(0, 0, 0);
        };
        $this->SetFont('Sans', 'B', 7.5);
        $drawHead();
        $this->SetFont('Sans', '', 7.5);
        $this->SetDrawColor(215, 220, 230);
        if (!$rows) {
            $this->SetX(10);
            $this->SetTextColor(130, 130, 130);
            $this->Cell(277, 8, 'Chưa có dữ liệu', 1, 1, 'C');
            $this->SetTextColor(0, 0, 0);
            $this->Ln(3);
            return;
        }
        foreach ($rows as $ri => $row) {
            $cells = []; $maxLines = 1;
            foreach ($widths as $i => $w) {
                $cells[$i] = $this->wrap((string) ($row[$i] ?? ''), $w - 2);
                $maxLines = max($maxLines, count($cells[$i]));
            }
            $rh = $maxLines * $lh + 1.6;
            if ($this->GetY() + $rh > $this->PageBreakTrigger) {
                $this->AddPage();
                $this->SetY(10);
                $drawHead();
                $this->SetFont('Sans', '', 7.5);
                $this->SetDrawColor(215, 220, 230);
            }
            $y0 = $this->GetY(); $x0 = 10;
            $this->SetFillColor(...($ri % 2 ? [246, 248, 252] : [255, 255, 255]));
            foreach ($widths as $i => $w) {
                $this->Rect($x0, $y0, $w, $rh, 'DF');
                $al = $aligns[$i] ?? 'L';
                foreach ($cells[$i] as $li => $ln) {
                    $this->SetXY($x0 + 1, $y0 + 0.8 + $li * $lh);
                    $this->Cell($w - 2, $lh, $ln, 0, 0, $al);
                }
                $x0 += $w;
            }
            $this->SetY($y0 + $rh);
        }
        $this->Ln(4);
    }
}

function report_build_pdf(array $d): ReportPDF
{
    $pdf = new ReportPDF();
    $pdf->SetTitle('Báo cáo & thống kê - ' . $d['scope_label'], true);
    $pdf->SetAuthor(APP_NAME, true);
    $pdf->footerText = APP_NAME . ' · Báo cáo xuất bởi ' . $d['generated_by'] . ' · ' . $d['generated_at'];
    $P = $pdf->palette;
    $k = $d['kpi'];
    $fmt = fn($v, $suf = '') => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1, ',', '.'), '0'), ',') . $suf;

    /* ===== Trang 1: Dashboard ===== */
    $pdf->AddPage();
    $pdf->banner('BÁO CÁO & THỐNG KÊ HỌC TẬP', [
        'Phạm vi: ' . $d['scope_label'] . '   |   ' . $d['period_label'],
        'Xuất bởi: ' . $d['generated_by'] . ' (' . role_label($d['role']) . ')   |   Ngày xuất: ' . $d['generated_at'],
    ]);
    $cards = [
        [(string) $k['courses'], 'Khóa học', $P[0]], [(string) $k['students'], 'Học viên', $P[1]], [(string) $k['enrollments'], 'Lượt ghi danh', $P[4]],
        [$fmt($k['avg_progress'], '%'), 'Tiến độ trung bình', $P[2]], [$fmt($k['completion_rate'], '%'), 'Tỷ lệ hoàn thành', $P[5]],
        [(string) $k['attempts'], 'Bài KT đã nộp', $P[6]], [$fmt($k['avg_score_pct'], '%'), 'Điểm TB (% tổng điểm)', $P[3]],
    ];
    $cw = (277 - 6 * 3) / 7;
    foreach ($cards as $i => [$val, $lb, $col]) $pdf->kpiCard(10 + $i * ($cw + 3), 38, $cw, $val, $lb, $col);

    $y = 62; $h = 62;
    $pdf->panel(10, $y, 105, $h, 'Phân bố tiến độ học viên (số lượt ghi danh)');
    $pdf->barChart(12, $y + 8, 101, $h - 10, $d['progress_labels'], $d['progress_buckets'], $P[0]);
    $pdf->panel(118, $y, 80, $h, 'Trạng thái học tập');
    $pdf->donut(120, $y + 8, 76, $h - 10, array_keys($d['status_counts']), array_values($d['status_counts']), [$P[1], $P[0], [190, 195, 205]]);
    $pdf->panel(201, $y, 86, $h, 'Phân bố điểm bài kiểm tra (% tổng điểm)');
    $pdf->barChart(203, $y + 8, 82, $h - 10, $d['score_labels'], $d['score_buckets'], $P[2]);

    $y2 = $y + $h + 4; $h2 = 66;
    $pdf->panel(10, $y2, 150, $h2, 'Hoạt động 30 ngày gần nhất');
    $series = [$d['enroll_trend'], $d['lesson_trend']];
    $names = ['Ghi danh mới', 'Bài học hoàn thành'];
    $cols = [$P[0], $P[1]];
    if (isset($d['login_trend'])) { $series[] = $d['login_trend']; $names[] = 'Đăng nhập'; $cols[] = $P[6]; }
    $pdf->lineChart(12, $y2 + 4, 146, $h2 - 6, $d['trend_labels'], $series, $cols, $names);
    $top = array_slice($d['courses'], 0, 8);
    usort($top, fn($a, $b) => $b['avg_progress'] <=> $a['avg_progress']);
    $pdf->panel(163, $y2, 124, $h2, 'Tiến độ trung bình theo khóa học (%)');
    $pdf->hbarChart(165, $y2 + 9, 120, $h2 - 11, array_column($top, 'title'), array_map('floatval', array_column($top, 'avg_progress')), $P[0], 100);

    /* ===== Trang 2: biểu đồ bổ sung ===== */
    $pdf->AddPage();
    $pdf->sectionTitle('Biểu đồ chi tiết');
    $y = $pdf->GetY(); $h = 66;
    $comp = array_slice($d['courses'], 0, 8);
    $pdf->panel(10, $y, 136, $h, 'Tỷ lệ hoàn thành theo khóa học (%)');
    $pdf->hbarChart(12, $y + 9, 132, $h - 11, array_column($comp, 'title'), array_map('floatval', array_column($comp, 'completion_rate')), $P[1], 100);
    $qz = array_values(array_filter($d['quizzes'], fn($z) => $z['avg_pct'] !== null));
    $qz = array_slice($qz, 0, 8);
    $pdf->panel(150, $y, 137, $h, 'Điểm trung bình theo bài kiểm tra (% tổng điểm)');
    $pdf->hbarChart(152, $y + 9, 133, $h - 11, array_column($qz, 'title'), array_map('floatval', array_column($qz, 'avg_pct')), $P[2], 100);
    $y += $h + 4;
    $cnt = array_slice($d['courses'], 0, 8);
    $pdf->panel(10, $y, 136, $h, 'Số học viên theo khóa học');
    $pdf->hbarChart(12, $y + 9, 132, $h - 11, array_column($cnt, 'title'), array_map('intval', array_column($cnt, 'students')), $P[4], 0, '');
    if (isset($d['roles'])) {
        $pdf->panel(150, $y, 137, $h, 'Người dùng theo vai trò');
        $pdf->donut(152, $y + 8, 133, $h - 10, array_map(fn($r) => role_label($r['role']), $d['roles']), array_map(fn($r) => (int) $r['n'], $d['roles']), [$P[3], $P[1], $P[0]]);
    } else {
        $pdf->panel(150, $y, 137, $h, 'Tóm tắt');
        $pdf->SetFont('Sans', '', 9);
        $lines = ['Lượt hoàn thành khóa: ' . $k['completed'] . '/' . $k['enrollments'], 'Bài tự luận chờ chấm: ' . $k['pending_grade'],
                  'Số bài kiểm tra: ' . count($d['quizzes']), 'Số lượt nộp bài: ' . $k['attempts']];
        foreach ($lines as $i => $ln) { $pdf->SetXY(156, $y + 14 + $i * 8); $pdf->Cell(120, 6, $ln, 0, 0); }
    }

    /* ===== Các bảng dữ liệu đầy đủ ===== */
    $pdf->AddPage();
    $pdf->sectionTitle('1. Thống kê theo khóa học');
    $pdf->dataTable(['Khóa học', 'Giảng viên', 'Trạng thái', 'Bài học', 'Bài KT', 'Học viên', 'Tiến độ TB', 'Hoàn thành', 'Tỷ lệ HT', 'Điểm TB'],
        [58, 38, 22, 15, 15, 17, 20, 20, 18, 18],
        array_map(fn($c) => [$c['title'], $c['teacher_name'], $c['status'] === 'published' ? 'Đã xuất bản' : 'Nháp', $c['lessons'], $c['quizzes'], $c['students'],
            $fmt($c['avg_progress'], '%'), $c['completed'], $fmt($c['completion_rate'], '%'), $fmt($c['avg_score_pct'], '%')], $d['courses']),
        [3 => 'R', 4 => 'R', 5 => 'R', 6 => 'R', 7 => 'R', 8 => 'R', 9 => 'R']);

    $pdf->sectionTitle('2. Thống kê bài kiểm tra');
    $pdf->dataTable(['Bài kiểm tra', 'Khóa học', 'Tổng điểm', 'Lượt nộp', 'Số HV', 'Chờ chấm', 'Điểm TB', 'Cao nhất', 'Thấp nhất', 'TB (%)'],
        [52, 52, 16, 16, 14, 16, 16, 16, 16, 16],
        array_map(fn($z) => [$z['title'], $z['course'], $fmt($z['total_score']), $z['attempts'], $z['takers'], $z['pending'],
            $fmt($z['avg_score']), $fmt($z['max_score']), $fmt($z['min_score']), $fmt($z['avg_pct'], '%')], $d['quizzes']),
        [2 => 'R', 3 => 'R', 4 => 'R', 5 => 'R', 6 => 'R', 7 => 'R', 8 => 'R', 9 => 'R']);

    $pdf->sectionTitle('3. Chi tiết học viên (' . count($d['students']) . ' lượt ghi danh)');
    $pdf->dataTable(['Họ tên', 'Email', 'Khóa học', 'Ghi danh', 'Tiến độ', 'Bài học', 'Lượt KT', 'Điểm TB', 'Trạng thái', 'Hoạt động gần nhất'],
        [36, 48, 46, 18, 14, 15, 13, 15, 21, 31],
        array_map(fn($s) => [$s['full_name'], $s['email'], $s['course'], date('d/m/Y', strtotime($s['enrolled_at'])), $s['progress'] . '%',
            $s['lessons_done'] . '/' . $s['lessons_total'], $s['attempts'], $fmt($s['avg_pct'], '%'), $s['status'],
            $s['last_activity'] ? date('d/m/Y H:i', strtotime($s['last_activity'])) : '—'], $d['students']),
        [4 => 'R', 5 => 'R', 6 => 'R', 7 => 'R']);
    if (!empty($d['truncated'])) {
        $pdf->SetFont('Sans', '', 8); $pdf->SetTextColor(180, 60, 60);
        $pdf->Cell(0, 5, 'Lưu ý: chỉ hiển thị ' . REPORT_MAX_ROWS . ' dòng đầu. Hãy lọc theo khóa học / thời gian để xem đầy đủ.', 0, 1);
        $pdf->SetTextColor(0, 0, 0);
    }

    if (isset($d['teachers'])) {
        $pdf->sectionTitle('4. Giảng viên');
        $pdf->dataTable(['Giảng viên', 'Email', 'Số khóa học', 'Lượt ghi danh', 'Tiến độ TB'], [60, 70, 30, 30, 30],
            array_map(fn($t) => [$t['full_name'], $t['email'], $t['courses'], $t['students'], $fmt($t['avg_progress'], '%')], $d['teachers']), [2 => 'R', 3 => 'R', 4 => 'R']);
        $pdf->sectionTitle('5. Danh sách người dùng (' . count($d['users']) . ')');
        $pdf->dataTable(['ID', 'Tên đăng nhập', 'Họ tên', 'Email', 'Vai trò', 'Trạng thái', 'Ngày tạo', 'Online gần nhất'], [10, 30, 45, 55, 24, 24, 28, 31],
            array_map(fn($u) => [$u['id'], $u['username'], $u['full_name'], $u['email'], role_label($u['role']), $u['status'] === 'active' ? 'Hoạt động' : 'Bị khóa',
                date('d/m/Y', strtotime($u['created_at'])), $u['last_seen'] ? date('d/m/Y H:i', strtotime($u['last_seen'])) : '—'], $d['users']), [0 => 'R']);
    }
    return $pdf;
}
