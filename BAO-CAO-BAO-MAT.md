# Báo cáo rà soát & tối ưu bảo mật — PeopleHub

Phạm vi: toàn bộ source PHP/JS trong `peoplehub.zip` (143 file). Phương pháp: đọc code thủ công + grep mẫu nguy hiểm + **chạy thử thực tế** (Apache + PHP 8.3 + MariaDB), so sánh bản gốc và bản đã vá.

## 1. Điểm đã làm tốt (giữ nguyên)
- 100% truy vấn dùng PDO prepared statement thật (`EMULATE_PREPARES=false`); phần SQL động (`$where`, `$sets`, `IN (?,?)`) đều chỉ ghép tên cột/dấu `?` cố định, **không tìm thấy SQL Injection**.
- **Không có LFI/RFI**: không `include/require` theo tham số người dùng; không `eval/exec/unserialize`.
- CSRF token cho mọi POST, `e()` escape đầu ra, upload đổi tên ngẫu nhiên + whitelist đuôi, đọc XLSX có chặn zip-bomb/XXE, `clean_html` lọc nội dung bài học, file đính kèm đơn tải qua trang có kiểm tra quyền.

## 2. Lỗ hổng tìm thấy & đã vá

| # | Mức | Lỗi | Vá |
|---|-----|-----|----|
| 1 | **Cao** | **Phân quyền sai (IDOR)**: `course_or_deny($id)` mặc định chỉ cần "đã ghi danh". Giảng viên A được thêm vào khóa của giảng viên B (vai trò teacher có quyền `course.enroll`) → sửa/xóa bài học, câu hỏi, học viên, buổi live, chấm điểm, sửa khóa. Cũng cho phép **tự chấm điểm bài của mình**. *Đã tái hiện: bản gốc trả 200, bản vá chuyển hướng.* | Mọi trang `learn/teacher/*` dùng `course_or_deny($id, true)`; cấm tự chấm bài của chính mình |
| 2 | **Cao** | **Stored XSS trong chat**: `escapeHtml()` không escape `"`/`'`, `linkify()` chèn URL vào `href="..."` → URL dạng `https://a/"onmouseover="..."` (không cần khoảng trắng) chèn được thuộc tính. Token CSRF nằm trong `window.APP` nên XSS có thể thực hiện thao tác thay nạn nhân (kể cả admin). | `escapeHtml` escape `& < > " ' \``; `appToast` escape `href`; link thêm `noopener noreferrer nofollow` |
| 3 | **Cao** | **Chiếm tài khoản qua mật khẩu mặc định**: tài khoản mới/reset/import đều là `123456` (ai cũng biết) → người khác đăng nhập trước, rồi tự đặt mật khẩu mới. Ngoài ra "bắt đổi mật khẩu" chỉ là banner, không ép; mật khẩu mặc định còn bị ghi vào bảng thông báo. | Mật khẩu tạm **ngẫu nhiên** (hiện 1 lần); `must_change_pw` **ép ở server** (mọi trang/API trừ đổi mật khẩu); bỏ mật khẩu khỏi thông báo; SQL mẫu ép đổi mật khẩu |
| 4 | Cao | **Chống brute-force yếu**: đếm theo phiên → xóa cookie là né được | Đếm trong CSDL: 5 lần/(tài khoản+IP), 20/tài khoản, 30/IP trong 15 phút; so khớp thời gian đồng đều (chống dò tài khoản tồn tại); log `login_blocked` riêng |
| 5 | Cao | **Phiên không bị thu hồi**: khóa/nghỉ việc/đổi vai trò/đổi mật khẩu không có hiệu lực với phiên đang mở (role cache trong session) | Mỗi request kiểm tra lại user: khóa → đăng xuất ngay; role đồng bộ từ DB; đổi/reset mật khẩu → mọi phiên khác bị đăng xuất; hết hạn sau 120 phút không thao tác |
| 6 | Trung bình | **Open redirect**: `redirect()`, redirect sau đăng nhập và link thông báo dùng `strpos($url, BASE_URL)===0` — nếu cài ở thư mục gốc (`BASE_URL=''`) thì **mọi URL đều qua** | `safe_internal_path()`; `redirect()` từ chối host khác; chống header injection |
| 7 | Trung bình | **CSV/Formula Injection**: nhật ký (username đăng nhập sai do kẻ chưa đăng nhập nhập được) xuất CSV cho admin mở bằng Excel | `csv_safe()` cho nhật ký, báo cáo, lịch (hàm cũ còn thiếu dấu `-`) |
| 8 | Trung bình | **Upload**: thư mục `assets/uploads` không có chặn thực thi; chỉ kiểm tra đuôi file | `.htaccess` chặn script/html/svg + `nosniff`; kiểm tra MIME thật bằng `finfo` (PDF giả, `.jpg` chứa PHP bị từ chối — đã test) |
| 9 | Trung bình | `APP_DEBUG=true` mặc định (lộ đường dẫn/lỗi SQL), DB `root` không mật khẩu hard-code trong source | Debug mặc định tắt + ghi log; cấu hình qua `config/config.local.php` / biến môi trường; có `.gitignore` |
| 10 | Trung bình | Thiếu header bảo mật, cookie không `Secure`, không `use_strict_mode` | CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS (khi HTTPS), `no-store`; cookie `Secure/HttpOnly/SameSite`, strict mode, token CSRF mới sau đăng nhập |
| 11 | Thấp | Đăng xuất bằng GET (bị ép đăng xuất từ trang khác) | Chỉ POST + CSRF |
| 12 | Thấp | Link xác thực chứng chỉ dùng header `Host` do client gửi | `app_origin()` / `APP_URL` |
| 13 | Thấp | Mật khẩu ≥ 6 ký tự | ≥ 8, có chữ + số, không chứa username, chặn mật khẩu phổ biến |
| 14 | Thấp | `.htaccess` gốc: file `.sql/.md/.log/.bak`... tải được | Chặn bằng `.htaccess` (đã test 403) |

Đã kiểm thử thực tế: ép đổi mật khẩu, chính sách mật khẩu, thu hồi phiên cũ, khóa brute-force, logout GET/POST, IDOR giảng viên (trước/sau), upload `.php`/`.jpg`-PHP/PDF giả, thực thi file trong uploads (403/không chạy), open redirect thông báo, header, chặn truy cập file nhạy cảm. Toàn bộ 143 file PHP qua `php -l`.

## 3. Việc bạn cần làm thêm khi triển khai (không tự động được)
1. **HTTPS bắt buộc** + `TRUST_PROXY_HTTPS`/`APP_URL` đúng. Chỉ mở cho mạng nội bộ/VPN nếu có thể.
2. **Tạo user MySQL riêng**, không dùng root. Lưu ý `schema_migrate()` chạy DDL (CREATE/ALTER) ở mỗi request nên user web hiện cần quyền ALTER; nên tách migration ra script chạy 1 lần rồi thu hồi quyền DDL.
3. **Xóa tài khoản mẫu** (`admin/gd/hr1/...` mật khẩu 123456) — nếu quên, chúng đã bị ép đổi mật khẩu nhưng vẫn là username đoán được.
4. Di chuyển `database/` (file `.sql`) **ra ngoài webroot**; Nginx/IIS không đọc `.htaccess` → cấu hình tương đương.
5. File chat/bài học vẫn truy cập trực tiếp bằng URL (tên ngẫu nhiên, không cần đăng nhập). Nếu tài liệu nhạy cảm, nên chuyển sang tải qua PHP có kiểm tra quyền như `requests/batch_file.php`.
6. CSP còn `'unsafe-inline'` vì giao diện dùng script/handler inline; muốn siết thêm cần chuyển JS ra file và dùng nonce.
7. Bật MFA (TOTP) cho admin/HR nếu public ra Internet; cân nhắc thêm CAPTCHA ở trang đăng nhập; chạy `composer`-style kiểm tra phụ thuộc: Bootstrap tải từ CDN jsDelivr — nên thêm SRI hoặc tự host.
8. Giới hạn tốc độ cho API chat/upload và sao lưu định kỳ (đã có Veeam cho server — nhớ gồm cả DB và `assets/uploads`).

## 4. File đã thay đổi
`config/{config,database}.php` (+`config.local.php.example`), `includes/{init,auth,functions,activity,schedule,employee_io}.php`, `includes/learn/{helpers,schema}.php`, `auth/{login,logout}.php`, `includes/navbar.php`, `notifications.php`, `profile.php`, `admin/{users,logs}.php`, `employees/{index,form,import}.php`, `reports/index.php`, `learn/certificate.php`, `learn/teacher/*.php`, `assets/js/{app,chat}.js`, `database/peoplehub.sql` (ép đổi mật khẩu), `.htaccess`, `assets/uploads/.htaccess`, `.gitignore`, `README.md`.
