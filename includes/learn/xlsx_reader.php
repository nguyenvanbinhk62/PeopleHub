<?php
/**
 * Bộ ĐỌC file .xlsx / .csv thuần PHP (không cần Composer / PhpSpreadsheet, không cần ext-zip).
 * Đi cặp với includes/xlsx.php (bộ ghi).
 *
 *   $rows = read_spreadsheet($tmpPath, 'xlsx');   // mảng các dòng; mỗi dòng là mảng chuỗi theo thứ tự cột (A=0, B=1, ...)
 *
 * Chỉ đọc sheet ĐẦU TIÊN. Ném RuntimeException (thông báo tiếng Việt) nếu file hỏng / quá lớn.
 */

const SHEET_MAX_ROWS = 5000;                    // tối đa số dòng đọc
const SHEET_MAX_UNZIPPED = 40 * 1024 * 1024;    // chặn "zip bomb": mỗi phần giải nén tối đa 40MB

function read_spreadsheet(string $path, string $ext, int $maxRows = SHEET_MAX_ROWS): array
{
    $ext = strtolower($ext);
    if ($ext === 'csv' || $ext === 'txt') return read_csv_file($path, $maxRows);
    if ($ext === 'xlsx') return read_xlsx_file($path, $maxRows);
    throw new RuntimeException('Chỉ hỗ trợ file .xlsx hoặc .csv (file .xls cũ: hãy mở bằng Excel và Lưu thành .xlsx).');
}

/* ---------------------------- CSV ---------------------------- */

function read_csv_file(string $path, int $maxRows): array
{
    $raw = (string) file_get_contents($path);
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);                  // bỏ BOM UTF-8
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    // Tự đoán dấu phân cách theo dòng đầu (Excel tiếng Việt thường lưu CSV bằng dấu ;)
    $first = strtok($raw, "\n") ?: '';
    $delim = ',';
    $best = substr_count($first, ',');
    foreach ([';', "\t"] as $d) if (substr_count($first, $d) > $best) { $best = substr_count($first, $d); $delim = $d; }

    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $raw);
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
        if ($r === [null]) continue;
        $rows[] = array_map(fn($v) => trim((string) $v), $r);
        if (count($rows) > $maxRows) { fclose($fh); throw new RuntimeException("File có quá nhiều dòng (tối đa $maxRows)."); }
    }
    fclose($fh);
    return $rows;
}

/* ---------------------------- ZIP ---------------------------- */

/** Đọc danh mục file trong ZIP: tên => [method, csize, usize, offset] */
function xr_zip_entries(string $data): array
{
    $eocd = strrpos($data, "PK\x05\x06");
    if ($eocd === false || strlen($data) < $eocd + 22) throw new RuntimeException('File không phải .xlsx hợp lệ (không đọc được cấu trúc ZIP).');
    $h = unpack('vdisk/vcdisk/ventriesDisk/ventries/VcdSize/VcdOffset', substr($data, $eocd + 4, 16));
    $pos = $h['cdOffset'];
    $out = [];
    for ($i = 0; $i < $h['entries']; $i++) {
        if (substr($data, $pos, 4) !== "PK\x01\x02") break;
        $e = unpack('vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/Voffset', substr($data, $pos + 4, 42));
        $name = substr($data, $pos + 46, $e['nameLen']);
        $out[$name] = [$e['method'], $e['csize'], $e['usize'], $e['offset']];
        $pos += 46 + $e['nameLen'] + $e['extraLen'] + $e['commentLen'];
    }
    return $out;
}

function xr_zip_read(string $data, array $entries, string $name): ?string
{
    if (!isset($entries[$name])) return null;
    [$method, $csize, $usize, $offset] = $entries[$name];
    if ($usize > SHEET_MAX_UNZIPPED) throw new RuntimeException('File Excel giải nén quá lớn.');
    if (substr($data, $offset, 4) !== "PK\x03\x04") return null;
    $l = unpack('vnameLen/vextraLen', substr($data, $offset + 26, 4));
    $payload = substr($data, $offset + 30 + $l['nameLen'] + $l['extraLen'], $csize);
    if ($method === 0) return $payload;
    if ($method === 8) {
        $res = @gzinflate($payload, SHEET_MAX_UNZIPPED);
        return $res === false ? null : $res;
    }
    return null;
}

/* ---------------------------- XLSX ---------------------------- */

function xml_dom(string $xml): DOMDocument
{
    $d = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $d->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);      // không bật LIBXML_NOENT -> chống XXE
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) throw new RuntimeException('File Excel bị hỏng (XML không hợp lệ).');
    return $d;
}

/** Gộp mọi <t> con (kể cả rich-text <r><t>) của 1 phần tử */
function xml_text(DOMElement $el): string
{
    $s = '';
    foreach ($el->getElementsByTagNameNS('*', 't') as $t) {
        $p = $t->parentNode;
        if ($p && $p->localName === 'rPh') continue;                // bỏ phiên âm furigana
        $s .= $t->textContent;
    }
    return $s;
}

function xlsx_col_index(string $ref): int
{
    $n = 0;
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z]/', '', $ref))) as $ch) $n = $n * 26 + (ord($ch) - 64);
    return max(0, $n - 1);
}

function read_xlsx_file(string $path, int $maxRows): array
{
    $data = (string) file_get_contents($path);
    if (strncmp($data, "PK", 2) !== 0) throw new RuntimeException('File không phải định dạng .xlsx (có thể là .xls cũ hoặc file bị đổi đuôi). Hãy mở bằng Excel rồi Lưu thành .xlsx.');
    $entries = xr_zip_entries($data);

    // --- tìm sheet đầu tiên ---
    $sheetPath = null;
    $wb = xr_zip_read($data, $entries, 'xl/workbook.xml');
    $rels = xr_zip_read($data, $entries, 'xl/_rels/workbook.xml.rels');
    if ($wb !== null && $rels !== null) {
        $first = xml_dom($wb)->getElementsByTagNameNS('*', 'sheet')->item(0);
        if ($first) {
            $rid = $first->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            foreach (xml_dom($rels)->getElementsByTagNameNS('*', 'Relationship') as $r) {
                if ($r->getAttribute('Id') === $rid) {
                    $t = $r->getAttribute('Target');
                    $sheetPath = (($t[0] ?? '') === '/') ? ltrim($t, '/') : 'xl/' . $t;
                    break;
                }
            }
        }
    }
    if (!$sheetPath || !isset($entries[$sheetPath])) $sheetPath = 'xl/worksheets/sheet1.xml';
    $sheetXml = xr_zip_read($data, $entries, $sheetPath);
    if ($sheetXml === null) throw new RuntimeException('Không tìm thấy dữ liệu trong file Excel.');

    // --- chuỗi dùng chung ---
    $shared = [];
    $ss = xr_zip_read($data, $entries, 'xl/sharedStrings.xml');
    if ($ss !== null) {
        foreach (xml_dom($ss)->getElementsByTagNameNS('*', 'si') as $si) $shared[] = xml_text($si);
    }

    // --- các dòng ---
    $rows = [];
    $doc = xml_dom($sheetXml);
    foreach ($doc->getElementsByTagNameNS('*', 'row') as $row) {
        $cells = [];
        $max = -1;
        $auto = 0;
        foreach ($row->childNodes as $c) {
            if (!($c instanceof DOMElement) || $c->localName !== 'c') continue;
            $idx = $c->hasAttribute('r') ? xlsx_col_index($c->getAttribute('r')) : $auto;
            $auto = $idx + 1;
            $type = $c->getAttribute('t');
            $val = '';
            if ($type === 'inlineStr') {
                $val = xml_text($c);
            } else {
                $v = null;
                foreach ($c->childNodes as $ch) if ($ch instanceof DOMElement && $ch->localName === 'v') { $v = $ch->textContent; break; }
                if ($v !== null) {
                    if ($type === 's')       $val = $shared[(int) $v] ?? '';
                    elseif ($type === 'b')   $val = $v === '1' ? 'TRUE' : 'FALSE';
                    elseif ($type === 'str' || $type === 'e') $val = $v;
                    elseif (is_numeric($v))  $val = (floor((float) $v) == (float) $v && abs((float) $v) < 1e15) ? (string) (int) (float) $v : (string) $v;   // 123.0 -> "123"
                    else                     $val = $v;
                }
            }
            $cells[$idx] = trim($val);
            $max = max($max, $idx);
        }
        $line = [];
        for ($i = 0; $i <= $max; $i++) $line[$i] = $cells[$i] ?? '';
        $rn = $row->hasAttribute('r') ? (int) $row->getAttribute('r') : count($rows) + 1;
        while (count($rows) + 1 < $rn) $rows[] = [];               // giữ đúng số dòng của Excel (để báo lỗi "dòng N" khớp)
        $rows[] = $line;
        if (count($rows) > $maxRows + 50) throw new RuntimeException("File có quá nhiều dòng (tối đa $maxRows).");
    }
    return $rows;
}
