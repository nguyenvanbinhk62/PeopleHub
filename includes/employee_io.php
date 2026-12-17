<?php
/**
 * NHẬP / XUẤT DANH SÁCH NHÂN VIÊN (CNV) bằng Excel — giống Nhập/Xuất lịch làm việc.
 *
 * Quyền: CHỈ Nhân sự (hr) và Quản trị (admin)  ->  can_import_employees()
 *
 * Quy tắc nghiệp vụ:
 *  - Khóa đối chiếu là MÃ NHÂN VIÊN.
 *      + Chưa có trong hệ thống  -> TẠO MỚI, vai trò mặc định = Học viên (student), mật khẩu mặc định, bắt đổi mật khẩu khi đăng nhập.
 *      + Đã có                   -> CẬP NHẬT các ô có dữ liệu (ô trống = giữ nguyên). Import KHÔNG BAO GIỜ đổi vai trò.
 *  - Người tạo ra là cùng bảng `users` => hiện ngay ở Hồ sơ nhân viên và Quản trị > Quản lý tài khoản.
 *  - Đổi vai trò (giảng viên, nhân sự, quản trị...) chỉ làm ở Quản trị > Quản lý tài khoản.
 *  - Luồng: tải file -> XEM TRƯỚC (chưa ghi gì) -> xác nhận. Dòng lỗi bị bỏ qua, dòng hợp lệ vẫn nhập.
 *
 * Hàm chính:
 *   employee_template_xlsx(), employee_export_xlsx($filters), employee_parse_rows($rows),
 *   employee_build_plan($records), employee_apply_plan($plan)
 */
require_once __DIR__ . '/learn/xlsx.php';
require_once __DIR__ . '/learn/xlsx_reader.php';
if (!function_exists('sio_norm')) require_once __DIR__ . '/learn/student_io.php';

const EMPLOYEE_IMPORT_MAX_ROWS = 2000;
const EMPLOYEE_IMPORT_MAX_BYTES = 5 * 1024 * 1024;
const EMPLOYEE_IMPORT_DEFAULT_ROLE = 'student';      // vai trò mặc định của CNV mới import

function can_import_employees(): bool
{
    return is_logged_in() && has_role('admin', 'hr');
}

/**
 * Quyền Sửa hồ sơ / Reset mật khẩu nhân viên.
 * - Admin: luôn được.
 * - HR: chỉ khi cài đặt hệ thống "Nhân sự có quyền Reset/Sửa Thông tin nhân viên" đang BẬT (mặc định bật).
 * Import Excel vẫn dùng can_import_employees() — không bị ảnh hưởng bởi công tắc này.
 */
function can_edit_employee_info(): bool
{
    if (!is_logged_in()) return false;
    if (is_admin()) return true;
    if (!has_role('hr')) return false;
    // Mặc định bật nếu chưa có key trong settings
    return setting('hrm_hr_can_edit_employee', '1') === '1';
}

/** Mã nhân viên kế tiếp dạng NV001, NV002... */
function next_employee_code(int $skip = 0): string
{
    $max = (int) q_val("SELECT COALESCE(MAX(CAST(SUBSTRING(employee_code, 3) AS UNSIGNED)), 0) FROM users WHERE employee_code REGEXP '^NV[0-9]+$'");
    return 'NV' . str_pad((string) ($max + 1 + $skip), 3, '0', STR_PAD_LEFT);
}

/**
 * Bổ sung cột hồ sơ nhân sự chuẩn HRM (chạy an toàn nhiều lần).
 * Gọi trước khi form / import / export dùng các cột mới.
 */
function ensure_employee_extra_columns(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $cols = [
        'gender'              => "ENUM('male','female','other') NULL DEFAULT NULL COMMENT 'Giới tính'",
        'id_number'           => "VARCHAR(20) NULL DEFAULT NULL COMMENT 'CCCD/CMND'",
        'id_issue_date'       => "DATE NULL DEFAULT NULL COMMENT 'Ngày cấp CCCD'",
        'id_issue_place'      => "VARCHAR(150) NULL DEFAULT NULL COMMENT 'Nơi cấp CCCD'",
        'address_current'     => "VARCHAR(255) NULL DEFAULT NULL COMMENT 'Địa chỉ cư trú'",
        'address_permanent'   => "VARCHAR(255) NULL DEFAULT NULL COMMENT 'Địa chỉ thường trú'",
        'nationality'         => "VARCHAR(60) NULL DEFAULT NULL COMMENT 'Quốc tịch'",
        'ethnicity'           => "VARCHAR(60) NULL DEFAULT NULL COMMENT 'Dân tộc'",
        'marital_status'      => "ENUM('single','married','divorced','widowed') NULL DEFAULT NULL COMMENT 'Tình trạng hôn nhân'",
        'tax_code'            => "VARCHAR(20) NULL DEFAULT NULL COMMENT 'Mã số thuế TNCN'",
        'social_insurance_no' => "VARCHAR(30) NULL DEFAULT NULL COMMENT 'Số sổ BHXH'",
        'bank_account'        => "VARCHAR(40) NULL DEFAULT NULL COMMENT 'Số tài khoản ngân hàng'",
        'bank_name'           => "VARCHAR(120) NULL DEFAULT NULL COMMENT 'Ngân hàng'",
        'emergency_name'      => "VARCHAR(120) NULL DEFAULT NULL COMMENT 'Người liên hệ khẩn cấp'",
        'emergency_phone'     => "VARCHAR(30) NULL DEFAULT NULL COMMENT 'SĐT liên hệ khẩn cấp'",
        'education_level'     => "VARCHAR(80) NULL DEFAULT NULL COMMENT 'Trình độ học vấn'",
        'contract_type'       => "VARCHAR(60) NULL DEFAULT NULL COMMENT 'Loại hợp đồng'",
        'contract_start'      => "DATE NULL DEFAULT NULL COMMENT 'Ngày bắt đầu HĐLĐ'",
        'contract_end'        => "DATE NULL DEFAULT NULL COMMENT 'Ngày kết thúc HĐLĐ'",
        'resign_date'         => "DATE NULL DEFAULT NULL COMMENT 'Ngày nghỉ việc'",
        'note'                => "TEXT NULL DEFAULT NULL COMMENT 'Ghi chú HR'",
    ];
    try {
        $existing = [];
        foreach (q_all("SHOW COLUMNS FROM users") as $c) $existing[strtolower($c['Field'])] = true;
        foreach ($cols as $name => $def) {
            if (!isset($existing[strtolower($name)])) {
                q("ALTER TABLE users ADD COLUMN `$name` $def");
            }
        }
    } catch (Throwable $e) { /* bảng chưa sẵn / không đủ quyền — bỏ qua, form sẽ báo lỗi rõ */ }
}

/* ------------------------------------------------------------------ */
/*  CẤU TRÚC CỘT                                                       */
/* ------------------------------------------------------------------ */

/**
 * field => [tiêu đề trong file, các tên cột chấp nhận (đã chuẩn hóa bằng sio_norm)]
 * $includeUsername: chỉ admin mới đưa cột Tên đăng nhập vào file mẫu/xuất (HR: mặc định = Mã NV, không hiện cột).
 */
function employee_columns(bool $includeUsername = false): array
{
    $cols = [
        'code'                => ['Mã nhân viên (*)', ['manhanvien', 'manv', 'msnv', 'mscn', 'mnv', 'employeecode', 'employeeid', 'empcode', 'code', 'ma']],
        'name'                => ['Họ và tên (*)', ['hovaten', 'hoten', 'tennhanvien', 'hotennhanvien', 'fullname', 'name', 'ten']],
    ];
    if ($includeUsername) {
        $cols['username'] = ['Tên đăng nhập', ['tendangnhap', 'taikhoan', 'username', 'user', 'tentaikhoan', 'tendn']];
    }
    $cols += [
        'email'               => ['Email', ['email', 'mail', 'thudientu', 'diachiemail']],
        'phone'               => ['Điện thoại', ['dienthoai', 'sodienthoai', 'sdt', 'phone', 'tel', 'mobile']],
        'gender'              => ['Giới tính', ['gioitinh', 'gender', 'sex']],
        'birth_date'          => ['Ngày sinh', ['ngaysinh', 'birthdate', 'dob', 'birthday']],
        'id_number'           => ['CCCD/CMND', ['cccd', 'cmnd', 'socccd', 'socmnd', 'idnumber', 'identity', 'cmt']],
        'id_issue_date'       => ['Ngày cấp CCCD', ['ngaycap', 'ngaycapcccd', 'ngaycapcmnd', 'idissuedate', 'issuedate']],
        'id_issue_place'      => ['Nơi cấp CCCD', ['noicap', 'noicapcccd', 'noicapcmnd', 'idissueplace', 'issueplace']],
        'address_current'     => ['Địa chỉ cư trú', ['diachicuntru', 'diachicưtru', 'diachio', 'currentaddress', 'address', 'diachi']],
        'address_permanent'   => ['Địa chỉ thường trú', ['diachithuongtru', 'thuongtru', 'permanentaddress', 'hometown']],
        'nationality'         => ['Quốc tịch', ['quoctich', 'nationality']],
        'ethnicity'           => ['Dân tộc', ['dantoc', 'ethnicity']],
        'marital_status'      => ['Tình trạng hôn nhân', ['tinhtranghonnhan', 'honnhan', 'marital', 'maritalstatus']],
        'department'          => ['Phòng ban', ['phongban', 'bophan', 'department', 'dept', 'khoi']],
        'position'            => ['Chức vụ', ['chucvu', 'vitri', 'position', 'title', 'chucdanh']],
        'manager'             => ['Mã quản lý trực tiếp', ['maquanly', 'maquanlytructiep', 'quanlytructiep', 'quanly', 'manager', 'managercode', 'mql']],
        'hire_date'           => ['Ngày vào làm', ['ngayvaolam', 'ngayvao', 'ngaybatdau', 'hiredate', 'startdate', 'ngaytuyendung']],
        'tax_code'            => ['Mã số thuế', ['masothue', 'mst', 'taxcode', 'taxid']],
        'social_insurance_no' => ['Số sổ BHXH', ['sosobhxh', 'bhxh', 'socialinsurance', 'sobhxh']],
        'bank_account'        => ['Số tài khoản NH', ['sotaikhoan', 'stk', 'bankaccount', 'accountno']],
        'bank_name'           => ['Ngân hàng', ['nganhang', 'bank', 'bankname', 'tennganhang']],
        'emergency_name'      => ['Người liên hệ khẩn', ['nguoilienhe', 'lienhekhan', 'emergencycontact', 'emergencyname']],
        'emergency_phone'     => ['SĐT liên hệ khẩn', ['sdtlienhe', 'sdtkhan', 'emergencyphone']],
        'education_level'     => ['Trình độ học vấn', ['trinhdo', 'hocvan', 'education', 'educationlevel']],
        'contract_type'       => ['Loại hợp đồng', ['loaihopdong', 'hopdong', 'contracttype', 'contract']],
        'contract_start'      => ['Ngày bắt đầu HĐ', ['ngaybatdauhd', 'ngaykyhd', 'contractstart']],
        'contract_end'        => ['Ngày kết thúc HĐ', ['ngayketthuchd', 'ngayhethand', 'contractend']],
        'status'              => ['Trạng thái', ['trangthai', 'status']],
        'resign_date'         => ['Ngày nghỉ việc', ['ngaynghiviec', 'resigndate', 'terminationdate']],
        'note'                => ['Ghi chú', ['ghichu', 'note', 'notes', 'remark']],
    ];
    return $cols;
}

/** Chuẩn hóa trạng thái -> active|blocked|resigned|null (null = không nhận ra) */
function employee_parse_status(string $s): ?string
{
    $n = sio_norm($s);
    if (in_array($n, ['danglamviec', 'hoatdong', 'active', 'dilam', 'conlamviec'], true)) return 'active';
    if (in_array($n, ['bikhoa', 'khoa', 'blocked', 'lock', 'locked', 'tamkhoa'], true)) return 'blocked';
    if (in_array($n, ['danghiviec', 'nghiviec', 'resigned', 'nghi'], true)) return 'resigned';
    return null;
}

/** Chuẩn hóa giới tính -> male|female|other|null */
function employee_parse_gender(string $s): ?string
{
    $n = sio_norm($s);
    if (in_array($n, ['nam', 'male', 'm', 'boy'], true)) return 'male';
    if (in_array($n, ['nu', 'nữ', 'female', 'f', 'girl'], true)) return 'female';
    if (in_array($n, ['khac', 'other', 'khongxacdinh'], true)) return 'other';
    return null;
}

/** Chuẩn hóa tình trạng hôn nhân */
function employee_parse_marital(string $s): ?string
{
    $n = sio_norm($s);
    if (in_array($n, ['docthan', 'single', 'chuaketthon'], true)) return 'single';
    if (in_array($n, ['daketthon', 'married', 'ketthon'], true)) return 'married';
    if (in_array($n, ['lyhon', 'divorced'], true)) return 'divorced';
    if (in_array($n, ['goa', 'widowed'], true)) return 'widowed';
    return null;
}

function employee_gender_label(?string $g): string
{
    return ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'][$g ?? ''] ?? '—';
}

function employee_marital_label(?string $m): string
{
    return ['single' => 'Độc thân', 'married' => 'Đã kết hôn', 'divorced' => 'Ly hôn', 'widowed' => 'Góa'][$m ?? ''] ?? '—';
}

/** Ngày dd/mm/yyyy | yyyy-mm-dd | d-m-yyyy | số serial Excel -> Y-m-d (null nếu sai) */
function employee_parse_date(string $s): ?string
{
    $s = trim($s);
    if ($s === '') return null;
    if (preg_match('/^\d{5}(\.\d+)?$/', $s) && (float) $s > 1 && (float) $s < 80000) {            // serial Excel (gốc 1899-12-30)
        return gmdate('Y-m-d', (int) (((float) $s - 25569) * 86400));
    }
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $s, $m)) [$y, $mo, $d] = [$m[1], $m[2], $m[3]];
    elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/', $s, $m)) [$d, $mo, $y] = [$m[1], $m[2], $m[3]];
    else return null;
    return checkdate((int) $mo, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

/* ------------------------------------------------------------------ */
/*  FILE MẪU / XUẤT                                                    */
/* ------------------------------------------------------------------ */

/** Tiêu đề cột cho file mẫu / xuất. HR: không có Tên đăng nhập & không có cột Quyền. */
function employee_headers(bool $withRole = false, bool $includeUsername = false): array
{
    $h = array_map(fn($c) => $c[0], array_values(employee_columns($includeUsername)));
    if ($withRole) $h[] = 'Quyền hệ thống (chỉ xem)';
    return $h;
}

function employee_guide_sheet(XlsxWriter $x, bool $includeUsername = false): void
{
    $rows = [
        ['Mã nhân viên (*)', 'BẮT BUỘC. Khóa đối chiếu. Mã CHƯA có → tạo mới (quyền mặc định: Học viên). Mã ĐÃ có → cập nhật các ô có dữ liệu (ô trống = giữ nguyên).'],
        ['Họ và tên (*)', 'BẮT BUỘC với nhân viên mới. Khi cập nhật, để trống = giữ nguyên.'],
    ];
    if ($includeUsername) {
        $rows[] = ['Tên đăng nhập', 'Chỉ có trên file của Quản trị. Để trống khi tạo mới = dùng Mã nhân viên (viết thường). Import KHÔNG đổi quyền hệ thống.'];
    } else {
        $rows[] = ['Tên đăng nhập', 'Không có trong file mẫu Nhân sự. Hệ thống tự lấy theo Mã nhân viên (viết thường) khi tạo mới.'];
    }
    $rows = array_merge($rows, [
        ['Email', 'Không bắt buộc. Để trống khi tạo mới = hệ thống tự tạo <tên đăng nhập>@peoplehub.local.'],
        ['Giới tính', 'Chọn trong dropdown: Nam | Nữ | Khác.'],
        ['CCCD / Ngày cấp / Nơi cấp', 'Số CCCD/CMND, ngày cấp (dd/mm/yyyy), nơi cấp.'],
        ['Địa chỉ cư trú / thường trú', 'Địa chỉ đang ở và địa chỉ thường trú trên giấy tờ.'],
        ['Phòng ban / Chức vụ', 'CHỌN TRONG DROPDOWN (sheet "Danh mục"). Không gõ tự do để tránh sai chính tả.'],
        ['Mã quản lý trực tiếp', 'Mã nhân viên của người quản lý (đã có trong hệ thống hoặc nằm trong cùng file).'],
        ['Ngày (sinh / vào làm / HĐ / nghỉ…)', 'Dạng dd/mm/yyyy hoặc yyyy-mm-dd.'],
        ['Trạng thái', 'Dropdown: Đang làm việc | Bị khóa | Đã nghỉ việc. Nhân viên mới luôn "Đang làm việc".'],
        ['Quyền hệ thống', 'Import KHÔNG đổi quyền. Nhân viên mới = Học viên. Nhân sự chỉ được gán Học viên / Nhân viên / Giảng viên trên form Sửa (không gán Quản trị / Nhân sự). Đổi quyền cao hơn → Quản trị viên.'],
        ['Mật khẩu', 'Tài khoản mới: hệ thống tạo mật khẩu tạm ngẫu nhiên (hiện 1 lần sau khi nhập), bắt buộc đổi khi đăng nhập lần đầu.'],
        ['Xem trước', 'Tải file → xem trước (thêm / cập nhật / lỗi) → xác nhận mới ghi DB. Dòng lỗi bị bỏ qua.'],
        ['Giới hạn', 'Tối đa ' . EMPLOYEE_IMPORT_MAX_ROWS . ' dòng / lần, file ≤ 5MB, .xlsx hoặc .csv. Chỉ đọc sheet "Nhân viên". Không đổi dòng tiêu đề.'],
    ]);
    $x->addSheet('Hướng dẫn', ['Nội dung', 'Quy tắc'], $rows, ['widths' => [28, 120]]);
}

function employee_catalog_sheet(XlsxWriter $x): void
{
    $deps = q_all('SELECT name FROM departments ORDER BY name');
    $poss = q_all('SELECT name FROM positions ORDER BY level DESC, name');
    // Pad đủ 200 dòng để công thức dropdown bao phủ
    $n = max(count($deps), count($poss), 1);
    $rows = [];
    for ($i = 0; $i < max($n, 200); $i++) {
        $rows[] = [$deps[$i]['name'] ?? '', $poss[$i]['name'] ?? ''];
    }
    $x->addSheet('Danh mục', ['Phòng ban', 'Chức vụ'], $rows, [
        'title' => 'DANH MỤC — chọn đúng tên trong dropdown ở sheet Nhân viên',
        'formats' => ['text', 'text'],
        'widths' => [38, 32],
    ]);
}

/** Index cột (0-based) theo headers hiện tại — dùng gắn dropdown */
function employee_col_index(string $field, bool $includeUsername = false): ?int
{
    $i = 0;
    foreach (employee_columns($includeUsername) as $k => $_) {
        if ($k === $field) return $i;
        $i++;
    }
    return null;
}

/** Validations dropdown cho sheet Nhân viên */
function employee_sheet_validations(bool $includeUsername = false): array
{
    $v = [];
    $depCol = employee_col_index('department', $includeUsername);
    $posCol = employee_col_index('position', $includeUsername);
    $genCol = employee_col_index('gender', $includeUsername);
    $stCol  = employee_col_index('status', $includeUsername);
    $marCol = employee_col_index('marital_status', $includeUsername);
    // Sheet "Danh mục": title (1) + blank? + header = thường row 3 là data đầu; XlsxWriter: title row1, header, data từ headRow+1
    // Công thức an toàn: cả cột A/B từ hàng 2–250 (header + data)
    if ($depCol !== null) {
        $v[] = ['col' => $depCol, 'formula' => "'Danh mục'!\$A\$2:\$A\$250", 'prompt' => 'Chọn phòng ban trong danh sách', 'error' => 'Chỉ chọn đúng tên phòng ban có trong sheet Danh mục.'];
    }
    if ($posCol !== null) {
        $v[] = ['col' => $posCol, 'formula' => "'Danh mục'!\$B\$2:\$B\$250", 'prompt' => 'Chọn chức vụ trong danh sách', 'error' => 'Chỉ chọn đúng tên chức vụ có trong sheet Danh mục.'];
    }
    if ($genCol !== null) {
        $v[] = ['col' => $genCol, 'formula' => '"Nam,Nữ,Khác"', 'prompt' => 'Nam / Nữ / Khác', 'error' => 'Chọn Nam, Nữ hoặc Khác.'];
    }
    if ($stCol !== null) {
        $v[] = ['col' => $stCol, 'formula' => '"Đang làm việc,Bị khóa,Đã nghỉ việc"', 'prompt' => 'Trạng thái làm việc', 'error' => 'Chọn Đang làm việc, Bị khóa hoặc Đã nghỉ việc.'];
    }
    if ($marCol !== null) {
        $v[] = ['col' => $marCol, 'formula' => '"Độc thân,Đã kết hôn,Ly hôn,Góa"', 'prompt' => 'Tình trạng hôn nhân', 'error' => 'Chọn một trong các giá trị danh sách.'];
    }
    return $v;
}

/** File mẫu: sheet "Nhân viên" trống + Hướng dẫn + Danh mục. HR không có cột username/role. */
function employee_template_xlsx(): XlsxWriter
{
    ensure_employee_extra_columns();
    $includeUsername = is_admin(); // chỉ admin thấy cột username trên mẫu
    $headers = employee_headers(false, $includeUsername);
    $nc = count($headers);
    $x = new XlsxWriter();
    $x->addSheet('Nhân viên', $headers, array_fill(0, 200, array_fill(0, $nc, '')), [
        'title'        => 'DANH SÁCH NHÂN VIÊN CẦN NHẬP',
        'notes'        => [
            'Mỗi dòng 1 nhân viên (tối đa ' . EMPLOYEE_IMPORT_MAX_ROWS . ' dòng). Mã mới = tạo mới (quyền Học viên); mã đã có = cập nhật.',
            'Phòng ban / Chức vụ / Giới tính / Trạng thái: chọn trong DROPDOWN. Xem sheet "Hướng dẫn" và "Danh mục".',
            $includeUsername ? 'Tên đăng nhập: để trống = dùng Mã NV. Cột Quyền hệ thống không có trong file nhập.' : 'Tên đăng nhập tự lấy theo Mã NV. Quyền hệ thống không nhập qua Excel (mặc định Học viên).',
        ],
        'formats'      => array_fill(0, $nc, 'text'),
        'widths'       => array_map(fn($h) => min(28, max(12, mb_strlen($h) + 2)), $headers),
        'validations'  => employee_sheet_validations($includeUsername),
    ]);
    employee_guide_sheet($x, $includeUsername);
    employee_catalog_sheet($x);
    return $x;
}

/**
 * Điều kiện lọc dùng chung cho danh sách / xuất. $f: q, dep, pos, status, role
 * @return array [where, params]
 */
function employee_filter_sql(array $f): array
{
    $where = '1=1'; $params = [];
    $kw = trim((string) ($f['q'] ?? ''));
    if ($kw !== '') { $where .= ' AND (u.full_name LIKE ? OR u.username LIKE ? OR u.employee_code LIKE ? OR u.email LIKE ?)'; array_push($params, "%$kw%", "%$kw%", "%$kw%", "%$kw%"); }
    if (!empty($f['dep'])) { $where .= ' AND u.department_id = ?'; $params[] = (int) $f['dep']; }
    if (!empty($f['pos'])) { $where .= ' AND u.position_id = ?'; $params[] = (int) $f['pos']; }
    if (in_array($f['status'] ?? '', ['active', 'blocked', 'resigned'], true)) { $where .= ' AND u.status = ?'; $params[] = $f['status']; }
    if (in_array($f['role'] ?? '', ['admin', 'hr', 'teacher', 'employee', 'student'], true)) { $where .= ' AND u.role = ?'; $params[] = $f['role']; }
    return [$where, $params];
}

/** Xuất danh sách (cột giống file nhập => sửa rồi nhập lại). HR không có username/role. @return array [XlsxWriter, số dòng] */
function employee_export_xlsx(array $filters = []): array
{
    ensure_employee_extra_columns();
    $includeUsername = is_admin();
    $withRole = is_admin(); // HR không xuất cột quyền
    [$where, $params] = employee_filter_sql($filters);
    $list = q_all("SELECT u.*, d.name AS dep_name, p.name AS pos_name, m.employee_code AS mgr_code
        FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN positions p ON p.id = u.position_id LEFT JOIN users m ON m.id = u.manager_id
        WHERE $where ORDER BY u.employee_code", $params);
    $fmtDate = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
    $fieldOrder = array_keys(employee_columns($includeUsername));
    $rows = [];
    foreach ($list as $u) {
        $row = [];
        foreach ($fieldOrder as $f) {
            $row[] = match ($f) {
                'code'       => $u['employee_code'],
                'name'       => $u['full_name'],
                'username'   => $u['username'],
                'email'      => $u['email'],
                'phone'      => (string) ($u['phone'] ?? ''),
                'gender'     => employee_gender_label($u['gender'] ?? null) === '—' ? '' : employee_gender_label($u['gender'] ?? null),
                'birth_date', 'hire_date', 'id_issue_date', 'contract_start', 'contract_end', 'resign_date'
                             => $fmtDate($u[$f] ?? null),
                'department' => (string) ($u['dep_name'] ?? ''),
                'position'   => (string) ($u['pos_name'] ?? ''),
                'manager'    => (string) ($u['mgr_code'] ?? ''),
                'status'     => user_status_label($u['status'])[0],
                'marital_status' => employee_marital_label($u['marital_status'] ?? null) === '—' ? '' : employee_marital_label($u['marital_status'] ?? null),
                default      => (string) ($u[$f] ?? ''),
            };
        }
        if ($withRole) $row[] = role_label($u['role']);
        $rows[] = $row;
    }
    $headers = employee_headers($withRole, $includeUsername);
    $nc = count($headers);
    $x = new XlsxWriter();
    $x->addSheet('Nhân viên', $headers, $rows, [
        'title'       => 'DANH SÁCH NHÂN VIÊN',
        'notes'       => [
            'Xuất bởi ' . ($_SESSION['name'] ?? '') . ' lúc ' . date('d/m/Y H:i') . ' · ' . count($rows) . ' nhân viên.',
            'Sửa rồi nhập lại để cập nhật hàng loạt. Cột "Quyền hệ thống" (nếu có) chỉ để xem — import không đổi quyền.',
            $includeUsername ? '' : 'Tên đăng nhập không xuất với quyền Nhân sự (mặc định = Mã NV khi tạo mới).',
        ],
        'formats'     => array_fill(0, $nc, 'text'),
        'widths'      => array_map(fn($h) => min(28, max(12, mb_strlen($h) + 2)), $headers),
        'validations' => employee_sheet_validations($includeUsername),
    ]);
    employee_guide_sheet($x, $includeUsername);
    employee_catalog_sheet($x);
    return [$x, count($rows)];
}

/* ------------------------------------------------------------------ */
/*  ĐỌC FILE                                                           */
/* ------------------------------------------------------------------ */

/** @return array [records, error]; record = ['line' => n, field => giá trị, ...] */
function employee_parse_rows(array $rows): array
{
    ensure_employee_extra_columns();
    // Parse luôn nhận diện cột username nếu file cũ còn cột này (kể cả khi HR không xuất cột)
    $cols = employee_columns(true);
    $map = null; $headLine = -1;
    foreach (array_slice($rows, 0, 15, true) as $i => $r) {
        $found = [];
        foreach ($r as $c => $cell) {
            $n = sio_norm((string) $cell);
            if ($n === '') continue;
            foreach ($cols as $field => [, $aliases]) if (!isset($found[$field]) && in_array($n, $aliases, true)) { $found[$field] = $c; break; }
        }
        if (isset($found['code'])) { $map = $found; $headLine = $i; break; }
    }
    if ($map === null) return [[], 'Không tìm thấy dòng tiêu đề có cột "Mã nhân viên". Hãy dùng file mẫu (nút "Tải file mẫu") hoặc file xuất từ hệ thống.'];

    $records = [];
    foreach ($rows as $i => $r) {
        if ($i <= $headLine) continue;
        $rec = ['line' => $i + 1];
        foreach ($cols as $field => $_) $rec[$field] = isset($map[$field]) ? trim((string) ($r[$map[$field]] ?? '')) : null;   // null = file không có cột này
        if (!array_filter($rec, fn($v, $k) => $k !== 'line' && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH)) continue;     // dòng trống
        $records[] = $rec;
    }
    if (!$records) return [[], 'File không có dòng dữ liệu nào (chỉ có dòng tiêu đề).'];
    if (count($records) > EMPLOYEE_IMPORT_MAX_ROWS) return [[], 'File có ' . count($records) . ' dòng, vượt giới hạn ' . EMPLOYEE_IMPORT_MAX_ROWS . ' mỗi lần. Hãy chia nhỏ file.'];
    return [$records, null];
}

/* ------------------------------------------------------------------ */
/*  LẬP KẾ HOẠCH (xem trước — chưa ghi DB)                             */
/* ------------------------------------------------------------------ */

/**
 * @return array ['items' => [...], 'errors' => [chuỗi], 'stats' => [create, update, unchanged, errors, rows]]
 * item: ['line','action' => create|update|unchanged,'id','code','name','data' => [cột DB => giá trị],'diff' => [nhãn => [cũ, mới]],'notes' => [..]]
 */
function employee_build_plan(array $records): array
{
    ensure_employee_extra_columns();
    $plan = ['items' => [], 'errors' => [], 'stats' => ['create' => 0, 'update' => 0, 'unchanged' => 0, 'errors' => 0, 'rows' => count($records)]];
    $err = function (array $r, string $msg) use (&$plan) { $plan['errors'][] = 'Dòng ' . $r['line'] . ($r['code'] ? ' (' . $r['code'] . ')' : '') . ': ' . $msg; $plan['stats']['errors']++; };

    $deps = []; foreach (q_all('SELECT id, name FROM departments') as $d) $deps[sio_norm($d['name'])] = (int) $d['id'];
    $poss = []; foreach (q_all('SELECT id, name FROM positions') as $d) $poss[sio_norm($d['name'])] = (int) $d['id'];
    $depName = array_column(q_all('SELECT id, name FROM departments'), 'name', 'id');
    $posName = array_column(q_all('SELECT id, name FROM positions'), 'name', 'id');

    $me = current_user_id();
    $seenCode = []; $seenUser = []; $seenMail = [];
    $fileCodes = [];                                         // mã (viết thường) => true: để cho phép quản lý nằm trong cùng file
    foreach ($records as $r) if (($r['code'] ?? '') !== '') $fileCodes[mb_strtolower($r['code'])] = true;

    $items = [];
    foreach ($records as $r) {
        $code = mb_substr((string) ($r['code'] ?? ''), 0, 20);
        if ($code === '') { $err($r, 'thiếu Mã nhân viên.'); continue; }
        if (!preg_match('/^[\p{L}\p{N}._\-]+$/u', $code)) { $err($r, 'Mã nhân viên chỉ gồm chữ, số, . _ -'); continue; }
        $lc = mb_strtolower($code);
        if (isset($seenCode[$lc])) { $err($r, 'trùng mã với dòng ' . $seenCode[$lc] . ' trong file.'); continue; }
        $seenCode[$lc] = $r['line'];

        $cur = q_one('SELECT * FROM users WHERE employee_code = ?', [$code]);
        $isNew = !$cur;
        // Nhân sự không được import/cập nhật tài khoản Quản trị hoặc Nhân sự
        if ($cur && in_array($cur['role'], ['admin', 'hr'], true) && !is_admin()) {
            $err($r, 'tài khoản ' . role_label($cur['role']) . ' — chỉ Quản trị viên được sửa qua import.');
            continue;
        }

        $d = [];            // giá trị mới (chỉ gồm trường có dữ liệu)
        $bad = null;
        if (($r['name'] ?? null) !== null && $r['name'] !== '') $d['full_name'] = mb_substr($r['name'], 0, 120);
        if ($isNew && empty($d['full_name'])) { $err($r, 'nhân viên mới cần có Họ và tên.'); continue; }

        // Username: chỉ lấy từ file nếu có; HR không xuất cột → luôn mặc định = mã NV khi tạo mới
        $username = isset($r['username']) && $r['username'] !== null && $r['username'] !== '' ? mb_substr($r['username'], 0, 50) : null;
        if ($isNew && $username === null) $username = mb_strtolower($code);
        if ($username !== null && !preg_match('/^[\p{L}\p{N}._@\-]+$/u', $username)) $bad = 'Tên đăng nhập không được chứa khoảng trắng/ký tự đặc biệt.';
        // Chỉ ghi username khi tạo mới; cập nhật qua import KHÔNG đổi username (tránh HR/Admin vô tình đổi)
        if ($isNew && $username !== null) $d['username'] = $username;
        elseif (!$isNew && $username !== null && is_admin()) $d['username'] = $username; // admin mới được đổi username qua import

        $email = isset($r['email']) && $r['email'] !== null && $r['email'] !== '' ? mb_substr($r['email'], 0, 120) : null;
        $notes = [];
        if ($isNew && $email === null && !$bad) { $email = ($username ?? mb_strtolower($code)) . '@peoplehub.local'; $notes[] = 'email tự tạo ' . $email; }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) $bad = $bad ?: 'Email "' . $email . '" không hợp lệ.';
        if ($email !== null) $d['email'] = $email;

        if (isset($r['phone']) && $r['phone'] !== null && $r['phone'] !== '') $d['phone'] = mb_substr($r['phone'], 0, 30);

        if (isset($r['department']) && $r['department'] !== null && $r['department'] !== '') {
            $id = $deps[sio_norm($r['department'])] ?? null;
            if (!$id) $bad = $bad ?: 'Phòng ban "' . $r['department'] . '" không có trong danh mục (xem sheet "Danh mục" / dropdown).'; else $d['department_id'] = $id;
        }
        if (isset($r['position']) && $r['position'] !== null && $r['position'] !== '') {
            $id = $poss[sio_norm($r['position'])] ?? null;
            if (!$id) $bad = $bad ?: 'Chức vụ "' . $r['position'] . '" không có trong danh mục (xem sheet "Danh mục" / dropdown).'; else $d['position_id'] = $id;
        }

        // Giới tính
        if (isset($r['gender']) && $r['gender'] !== null && $r['gender'] !== '') {
            $g = employee_parse_gender($r['gender']);
            if (!$g) $bad = $bad ?: 'Giới tính "' . $r['gender'] . '" không hợp lệ (Nam / Nữ / Khác).';
            else $d['gender'] = $g;
        }
        // Tình trạng hôn nhân
        if (isset($r['marital_status']) && $r['marital_status'] !== null && $r['marital_status'] !== '') {
            $m = employee_parse_marital($r['marital_status']);
            if (!$m) $bad = $bad ?: 'Tình trạng hôn nhân "' . $r['marital_status'] . '" không hợp lệ.';
            else $d['marital_status'] = $m;
        }

        // Các trường ngày
        foreach ([
            'birth_date' => 'Ngày sinh',
            'hire_date' => 'Ngày vào làm',
            'id_issue_date' => 'Ngày cấp CCCD',
            'contract_start' => 'Ngày bắt đầu HĐ',
            'contract_end' => 'Ngày kết thúc HĐ',
            'resign_date' => 'Ngày nghỉ việc',
        ] as $f => $label) {
            if (isset($r[$f]) && $r[$f] !== null && $r[$f] !== '') {
                $dt = employee_parse_date($r[$f]);
                if (!$dt) $bad = $bad ?: $label . ' "' . $r[$f] . '" sai định dạng (dd/mm/yyyy).';
                else $d[$f] = $dt;
            }
        }

        // Text fields
        foreach ([
            'id_number' => 20, 'id_issue_place' => 150,
            'address_current' => 255, 'address_permanent' => 255,
            'nationality' => 60, 'ethnicity' => 60,
            'tax_code' => 20, 'social_insurance_no' => 30,
            'bank_account' => 40, 'bank_name' => 120,
            'emergency_name' => 120, 'emergency_phone' => 30,
            'education_level' => 80, 'contract_type' => 60,
            'note' => 2000,
        ] as $f => $max) {
            if (isset($r[$f]) && $r[$f] !== null && $r[$f] !== '') {
                $d[$f] = mb_substr(trim($r[$f]), 0, $max);
            }
        }

        if (isset($r['status']) && $r['status'] !== null && $r['status'] !== '') {
            $st = employee_parse_status($r['status']);
            if (!$st) $bad = $bad ?: 'Trạng thái "' . $r['status'] . '" không hợp lệ (Đang làm việc / Bị khóa / Đã nghỉ việc).';
            elseif ($isNew) $notes[] = 'nhân viên mới luôn "Đang làm việc"';
            elseif ($cur && (int) $cur['id'] === $me && $st !== 'active') $bad = $bad ?: 'không thể tự khóa/cho nghỉ chính mình.';
            else $d['status'] = $st;
        }
        $mgrCode = (isset($r['manager']) && $r['manager'] !== null && $r['manager'] !== '') ? $r['manager'] : null;
        if ($mgrCode !== null) {
            if (mb_strtolower($mgrCode) === $lc) $bad = $bad ?: 'nhân viên không thể là quản lý của chính mình.';
            else {
                $m = q_one('SELECT id FROM users WHERE employee_code = ?', [$mgrCode]);
                if ($m) $d['manager_id'] = (int) $m['id'];
                elseif (isset($fileCodes[mb_strtolower($mgrCode)])) $d['_manager_code'] = $mgrCode;
                else $bad = $bad ?: 'Mã quản lý "' . $mgrCode . '" không tồn tại.';
            }
        }

        // trùng tên đăng nhập / email với người khác (trong DB hoặc trong file)
        if (!$bad && isset($d['username'])) {
            $other = q_val('SELECT employee_code FROM users WHERE username = ? AND employee_code <> ?', [$d['username'], $code]);
            if ($other) $bad = 'tên đăng nhập "' . $d['username'] . '" đã thuộc nhân viên ' . $other . '.';
            elseif (isset($seenUser[mb_strtolower($d['username'])])) $bad = 'tên đăng nhập trùng với dòng ' . $seenUser[mb_strtolower($d['username'])] . ' trong file.';
        }
        if (!$bad && isset($d['email'])) {
            $other = q_val('SELECT employee_code FROM users WHERE email = ? AND employee_code <> ?', [$d['email'], $code]);
            if ($other) $bad = 'email "' . $d['email'] . '" đã thuộc nhân viên ' . $other . '.';
            elseif (isset($seenMail[mb_strtolower($d['email'])])) $bad = 'email trùng với dòng ' . $seenMail[mb_strtolower($d['email'])] . ' trong file.';
        }
        if ($bad) { $err($r, $bad); continue; }
        if (isset($d['username'])) $seenUser[mb_strtolower($d['username'])] = $r['line'];
        if (isset($d['email'])) $seenMail[mb_strtolower($d['email'])] = $r['line'];

        // so sánh với dữ liệu hiện có
        $diff = [];
        if ($isNew) {
            $action = 'create';
        } else {
            $labels = [
                'full_name' => 'Họ tên', 'username' => 'Tên đăng nhập', 'email' => 'Email', 'phone' => 'Điện thoại',
                'gender' => 'Giới tính', 'department_id' => 'Phòng ban', 'position_id' => 'Chức vụ', 'manager_id' => 'Quản lý',
                'birth_date' => 'Ngày sinh', 'hire_date' => 'Ngày vào làm', 'status' => 'Trạng thái',
                'id_number' => 'CCCD', 'id_issue_date' => 'Ngày cấp CCCD', 'id_issue_place' => 'Nơi cấp CCCD',
                'address_current' => 'Địa chỉ cư trú', 'address_permanent' => 'Địa chỉ thường trú',
                'nationality' => 'Quốc tịch', 'ethnicity' => 'Dân tộc', 'marital_status' => 'Hôn nhân',
                'tax_code' => 'MST', 'social_insurance_no' => 'BHXH', 'bank_account' => 'STK', 'bank_name' => 'Ngân hàng',
                'emergency_name' => 'LH khẩn', 'emergency_phone' => 'SĐT khẩn', 'education_level' => 'Học vấn',
                'contract_type' => 'Loại HĐ', 'contract_start' => 'BĐ HĐ', 'contract_end' => 'KT HĐ',
                'resign_date' => 'Ngày nghỉ', 'note' => 'Ghi chú',
            ];
            foreach ($d as $k => $v) {
                if ($k === '_manager_code' || (string) ($cur[$k] ?? '') === (string) $v) { if ($k !== '_manager_code') unset($d[$k]); continue; }
                $show = fn($x) => match ($k) {
                    'department_id' => $depName[$x] ?? '—',
                    'position_id' => $posName[$x] ?? '—',
                    'status' => user_status_label((string) $x)[0],
                    'gender' => employee_gender_label($x),
                    'marital_status' => employee_marital_label($x),
                    'manager_id' => $x ? (q_val('SELECT employee_code FROM users WHERE id = ?', [$x]) ?: '—') : '—',
                    default => ($x === null || $x === '') ? '—' : (string) $x,
                };
                $diff[$labels[$k] ?? $k] = [$show($cur[$k] ?? null), $show($v)];
            }
            $action = $d ? 'update' : 'unchanged';
        }
        $plan['stats'][$action]++;
        $items[$code] = ['line' => $r['line'], 'action' => $action, 'id' => $cur ? (int) $cur['id'] : null, 'code' => $code,
                         'name' => $d['full_name'] ?? ($cur['full_name'] ?? $code), 'data' => $d, 'diff' => $diff, 'notes' => $notes];
    }

    // Vòng lặp quản lý: A quản lý B, B quản lý A (tính cả quan hệ mới trong file)
    $mgrOf = [];
    foreach ($items as $code => $it) if (isset($it['data']['_manager_code'])) $mgrOf[mb_strtolower($code)] = mb_strtolower($it['data']['_manager_code']);
        elseif (isset($it['data']['manager_id'])) $mgrOf[mb_strtolower($code)] = mb_strtolower((string) q_val('SELECT employee_code FROM users WHERE id = ?', [$it['data']['manager_id']]));
    foreach ($items as $code => $it) {
        $p = $mgrOf[mb_strtolower($code)] ?? null; $loop = false;
        for ($i = 0; $p && $i < 30; $i++) {
            if ($p === mb_strtolower($code)) { $loop = true; break; }
            $p = $mgrOf[$p] ?? (mb_strtolower((string) q_val('SELECT m.employee_code FROM users u JOIN users m ON m.id = u.manager_id WHERE u.employee_code = ?', [$p])) ?: null);
        }
        if ($loop) {
            $plan['errors'][] = 'Dòng ' . $it['line'] . " ($code): quan hệ quản lý tạo thành vòng lặp.";
            $plan['stats']['errors']++; $plan['stats'][$it['action']]--; unset($items[$code]);
        }
    }
    $plan['items'] = array_values($items);
    return $plan;
}

/* ------------------------------------------------------------------ */
/*  GHI VÀO CSDL                                                       */
/* ------------------------------------------------------------------ */

/** @return array ['created','updated','unchanged','errors'=>[..]] */
function employee_apply_plan(array $items): array
{
    $res = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];
    $idByCode = [];
    $tempPw = generate_temp_password();                // mật khẩu tạm NGẪU NHIÊN cho cả lô (hiện 1 lần ở trang kết quả)
    $res['temp_password'] = $tempPw;
    $pwHash = password_hash($tempPw, PASSWORD_DEFAULT);

    // Lượt 1: tạo / cập nhật (chưa gán quản lý nằm trong file)
    foreach ($items as $it) {
        try {
            $d = $it['data'];
            $mgrCode = $d['_manager_code'] ?? null; unset($d['_manager_code']);
            if ($it['action'] === 'create') {
                // chống đua: mã/tên đăng nhập/email vừa bị người khác tạo
                if (q_val('SELECT 1 FROM users WHERE employee_code = ? OR username = ? OR email = ?', [$it['code'], $d['username'], $d['email']])) { $res['errors'][] = $it['code'] . ': đã tồn tại (có người vừa tạo).'; continue; }
                // Cột cố định + các trường phụ HRM có trong $d
                $base = [
                    'employee_code' => $it['code'],
                    'username'      => $d['username'],
                    'email'         => $d['email'],
                    'password'      => $pwHash,
                    'full_name'     => $d['full_name'],
                    'role'          => EMPLOYEE_IMPORT_DEFAULT_ROLE,
                    'status'        => 'active',
                    'must_change_pw'=> 1,
                ];
                foreach ([
                    'department_id', 'position_id', 'manager_id', 'phone', 'birth_date', 'hire_date',
                    'gender', 'id_number', 'id_issue_date', 'id_issue_place',
                    'address_current', 'address_permanent', 'nationality', 'ethnicity', 'marital_status',
                    'tax_code', 'social_insurance_no', 'bank_account', 'bank_name',
                    'emergency_name', 'emergency_phone', 'education_level',
                    'contract_type', 'contract_start', 'contract_end', 'resign_date', 'note',
                ] as $k) {
                    if (array_key_exists($k, $d)) $base[$k] = $d[$k];
                    elseif (in_array($k, ['department_id', 'position_id', 'manager_id', 'phone', 'birth_date', 'hire_date'], true)) $base[$k] = $d[$k] ?? null;
                }
                $cols = array_keys($base);
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                q('INSERT INTO users (`' . implode('`,`', $cols) . '`) VALUES (' . $placeholders . ')', array_values($base));
                $id = (int) db()->lastInsertId();
                $idByCode[mb_strtolower($it['code'])] = $id;
                $res['created']++;
                log_activity('employee_import', "Import tạo nhân viên {$d['username']} ({$it['code']}) — quyền Học viên");
            } elseif ($it['action'] === 'update') {
                $id = (int) $it['id'];
                $idByCode[mb_strtolower($it['code'])] = $id;
                if ($d) {
                    $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($d)));
                    q("UPDATE users SET $sets WHERE id = ?", array_merge(array_values($d), [$id]));
                }
                $res['updated']++;
                log_activity('employee_import', "Import cập nhật {$it['code']} (#$id): " . implode(', ', array_keys($it['diff'])));
            } else {
                $res['unchanged']++;
                continue;
            }
            if ($mgrCode !== null) $idByCode['__pending'][$id] = $mgrCode;
        } catch (Throwable $e) {
            $res['errors'][] = $it['code'] . ': lỗi hệ thống' . (defined('APP_DEBUG') && APP_DEBUG ? ' — ' . $e->getMessage() : '.');
        }
    }
    // Lượt 2: gán quản lý trực tiếp khi quản lý nằm cùng file
    foreach ($idByCode['__pending'] ?? [] as $uid => $mgrCode) {
        $mid = $idByCode[mb_strtolower($mgrCode)] ?? (int) q_val('SELECT id FROM users WHERE employee_code = ?', [$mgrCode]);
        if ($mid && $mid !== $uid) q('UPDATE users SET manager_id = ? WHERE id = ?', [$mid, $uid]);
    }
    return $res;
}
