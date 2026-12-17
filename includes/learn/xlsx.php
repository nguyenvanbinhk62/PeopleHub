<?php
/**
 * Bộ ghi file .xlsx thuần PHP (không cần Composer / PhpSpreadsheet, không cần ext-zip).
 *
 *   $x = new XlsxWriter();
 *   $x->addSheet('Học viên', ['Họ tên', 'Tiến độ (%)'], $rows, [
 *       'title'   => 'BÁO CÁO HỌC VIÊN',          // dòng tiêu đề lớn phía trên (tùy chọn)
 *       'notes'   => ['Xuất lúc ...'],              // các dòng ghi chú dưới tiêu đề (tùy chọn)
 *       'formats' => ['text', 'pct'],                // text | int | dec | pct  theo từng cột
 *       'widths'  => [30, 12],                       // độ rộng cột (tùy chọn, mặc định tự ước lượng)
 *   ]);
 *   $x->output('bao-cao.xlsx');
 */
class SimpleZip
{
    private array $files = [];

    public function add(string $name, string $data): void
    {
        $this->files[] = [$name, $data];
    }

    public function build(): string
    {
        $out = '';
        $central = '';
        $t = getdate();
        $dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $dosDate = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($this->files as [$name, $data]) {
            $crc = crc32($data) & 0xFFFFFFFF;
            $size = strlen($data);
            $method = 0;
            $payload = $data;
            if (function_exists('gzdeflate') && $size > 64) {
                $z = gzdeflate($data, 6);
                if ($z !== false && strlen($z) < $size) { $payload = $z; $method = 8; }
            }
            $csize = strlen($payload);
            $nameLen = strlen($name);
            $offset = strlen($out);
            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, $nameLen, 0) . $name . $payload;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;
        }
        $n = count($this->files);
        return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($out), 0);
    }
}

class XlsxWriter
{
    private array $sheets = [];

    // chỉ số style trong cellXfs (xem styles())
    private const S_TEXT = 3, S_INT = 4, S_DEC = 5, S_PCT = 6, S_HEAD = 1, S_TITLE = 2, S_NOTE = 7, S_LABEL = 8;

    public function addSheet(string $name, array $headers, array $rows, array $opt = []): void
    {
        $name = trim(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $name));
        $name = mb_substr($name === '' ? 'Sheet' . (count($this->sheets) + 1) : $name, 0, 31);
        $this->sheets[] = compact('name', 'headers', 'rows', 'opt');
    }

    private static function col(int $i): string        // 0 -> A, 26 -> AA
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    }

    private static function x($v): string
    {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $v);   // ký tự điều khiển làm hỏng XML
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function cell(int $c, int $r, $v, int $style): string
    {
        $ref = self::col($c) . $r;
        if ($v === null || $v === '') return "<c r=\"$ref\" s=\"$style\"/>";
        if (is_int($v) || is_float($v) || (is_string($v) && $style !== self::S_TEXT && is_numeric($v))) {
            return "<c r=\"$ref\" s=\"$style\"><v>" . (0 + $v) . '</v></c>';
        }
        return "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . self::x($v) . '</t></is></c>';
    }

    private function sheetXml(array $sh): string
    {
        ['headers' => $headers, 'rows' => $rows, 'opt' => $opt] = $sh;
        $nc = count($headers);
        $fmts = $opt['formats'] ?? [];
        $map = ['text' => self::S_TEXT, 'int' => self::S_INT, 'dec' => self::S_DEC, 'pct' => self::S_PCT];
        $r = 1;
        $xml = '';
        $merges = [];
        if (!empty($opt['title'])) {
            $xml .= '<row r="' . $r . '" ht="26" customHeight="1">' . self::cell(0, $r, $opt['title'], self::S_TITLE) . '</row>';
            if ($nc > 1) $merges[] = 'A' . $r . ':' . self::col($nc - 1) . $r;
            $r++;
        }
        foreach ($opt['notes'] ?? [] as $note) {
            $xml .= '<row r="' . $r . '">' . self::cell(0, $r, $note, self::S_NOTE) . '</row>';
            $r++;
        }
        if (!empty($opt['title']) || !empty($opt['notes'])) $r++;     // 1 dòng trống
        // Khối "tóm tắt" dạng nhãn : giá trị (cho sheet Tổng quan)
        foreach ($opt['kv'] ?? [] as [$k, $v]) {
            $xml .= '<row r="' . $r . '">' . self::cell(0, $r, $k, self::S_LABEL) . self::cell(1, $r, $v, is_int($v) ? self::S_INT : (is_float($v) ? self::S_DEC : self::S_TEXT)) . '</row>';
            $r++;
        }
        if (!empty($opt['kv'])) $r++;

        $headRow = $r;
        $widths = array_map(fn($h) => mb_strlen((string) $h) + 4, $headers);
        $xml .= '<row r="' . $r . '" ht="30" customHeight="1">';
        foreach ($headers as $c => $h) $xml .= self::cell($c, $r, $h, self::S_HEAD);
        $xml .= '</row>';
        $r++;
        foreach ($rows as $row) {
            $xml .= '<row r="' . $r . '">';
            foreach ($headers as $c => $_) {
                $v = $row[$c] ?? null;
                $xml .= self::cell($c, $r, $v, $map[$fmts[$c] ?? 'text'] ?? self::S_TEXT);
                $widths[$c] = max($widths[$c], min(60, mb_strlen((string) $v) + 2));
            }
            $xml .= '</row>';
            $r++;
        }
        $last = $r - 1;
        if (!empty($opt['widths'])) $widths = $opt['widths'] + $widths;

        $cols = '<cols>';
        foreach ($widths as $c => $w) $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . max(8, min(60, $w)) . '" customWidth="1"/>';
        $cols .= '</cols>';

        $pane = '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="' . $headRow . '" topLeftCell="A' . ($headRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $out = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . $pane . '<sheetFormatPr defaultRowHeight="18"/>' . $cols . '<sheetData>' . $xml . '</sheetData>';
        if ($nc && $last > $headRow) $out .= '<autoFilter ref="A' . $headRow . ':' . self::col($nc - 1) . $last . '"/>';
        if ($merges) $out .= '<mergeCells count="' . count($merges) . '">' . implode('', array_map(fn($m) => "<mergeCell ref=\"$m\"/>", $merges)) . '</mergeCells>';

        // Dropdown / data validation: opt['validations'] = [ ['col'=>0-based, 'formula'=>'"A,B"'|'Sheet!$A$1:$A$10', 'error'=>..., 'prompt'=>...], ... ]
        // Áp dụng từ dòng dữ liệu (sau header) đến last (hoặc tối thiểu 200 dòng trống để điền).
        $vals = $opt['validations'] ?? [];
        if ($vals) {
            $dataStart = $headRow + 1;
            $dataEnd = max($last, $dataStart + 199);
            $parts = [];
            foreach ($vals as $v) {
                $c = (int) ($v['col'] ?? 0);
                $formula = (string) ($v['formula'] ?? '');
                if ($formula === '') continue;
                $sqref = self::col($c) . $dataStart . ':' . self::col($c) . $dataEnd;
                $err = self::x($v['error'] ?? 'Giá trị không hợp lệ. Hãy chọn trong danh sách.');
                $errTitle = self::x($v['errorTitle'] ?? 'Không hợp lệ');
                $prompt = isset($v['prompt']) ? self::x($v['prompt']) : '';
                $promptTitle = self::x($v['promptTitle'] ?? 'Gợi ý');
                $showPrompt = $prompt !== '' ? '1' : '0';
                // formula1: nếu bắt đầu bằng " thì là list inline; nếu không thì là công thức (tham chiếu sheet)
                if ($formula[0] === '"') {
                    $f1 = self::x($formula);
                } else {
                    $f1 = self::x($formula);
                }
                $parts[] = '<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" showInputMessage="' . $showPrompt . '"'
                    . ' errorTitle="' . $errTitle . '" error="' . $err . '"'
                    . ($prompt !== '' ? ' promptTitle="' . $promptTitle . '" prompt="' . $prompt . '"' : '')
                    . ' sqref="' . $sqref . '"><formula1>' . $f1 . '</formula1></dataValidation>';
            }
            if ($parts) $out .= '<dataValidations count="' . count($parts) . '">' . implode('', $parts) . '</dataValidations>';
        }

        return $out . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToHeight="0"/></worksheet>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="0&quot;%&quot;"/></numFmts>'
            . '<fonts count="5">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="16"/><color rgb="FF17346E"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF666666"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0D6EFD"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD0D5DD"/></left><right style="thin"><color rgb="FFD0D5DD"/></right><top style="thin"><color rgb="FFD0D5DD"/></top><bottom style="thin"><color rgb="FFD0D5DD"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="9">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                                                       // 0
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'  // 1 header
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'                    // 2 title
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'      // 3 text
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'   // 4 int
            . '<xf numFmtId="2" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'   // 5 dec
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 6 pct
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                                                          // 7 note
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                                                          // 8 label
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    public function build(): string
    {
        $z = new SimpleZip();
        $n = count($this->sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $sh) {
            $k = $i + 1;
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $k . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb .= '<sheet name="' . self::x($sh['name']) . '" sheetId="' . $k . '" r:id="rId' . $k . '"/>';
            $rels .= '<Relationship Id="rId' . $k . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $k . '.xml"/>';
            $z->add('xl/worksheets/sheet' . $k . '.xml', $this->sheetXml($sh));
        }
        $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $z->add('[Content_Types].xml', $ct . '</Types>');
        $z->add('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->add('xl/workbook.xml', $wb . '</sheets></workbook>');
        $z->add('xl/_rels/workbook.xml.rels', $rels);
        $z->add('xl/styles.xml', $this->styles());
        return $z->build();
    }

    /** Gửi file về trình duyệt để tải */
    public function output(string $filename): void
    {
        $data = $this->build();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $data;
        exit;
    }
}
