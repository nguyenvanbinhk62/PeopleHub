# PeopleHub — Hệ thống Nhân sự + Đào tạo tích hợp

**PeopleHub** gộp quản lý nhân sự (chấm công, ca làm, nghỉ phép, phê duyệt) và đào tạo nội bộ (khóa học, quiz, khảo sát, diễn đàn, chat, chứng chỉ, gamification) thành một web app duy nhất.

## Cài đặt nhanh

1. Cài **XAMPP** (PHP ≥ 7.4, khuyến nghị 8.x). Bật Apache + MySQL.
2. Copy thư mục `hrm_learning` vào `C:\xampp\htdocs\` (có thể đổi tên thư mục thành `peoplehub`).
3. Nếu đổi tên thư mục → sửa `BASE_URL` trong `config/config.php` (ví dụ `/peoplehub`).
4. Mở phpMyAdmin → **Import** → chọn `database/peoplehub.sql` → Go.
5. Truy cập: http://localhost/hrm_learning (hoặc tên thư mục bạn đặt)
6. Đã có CSDL cũ? Không cần import lại: mở trang bất kỳ, hệ thống tự nâng cấp (thêm bảng/cột mới). Cài mới: chỉ import `database/peoplehub.sql` (sẽ XÓA CSDL `peoplehub` cùng tên).
7. `BASE_URL` tự nhận theo tên thư mục; tên CSDL sửa ở `config/database.php` (`DB_NAME`).

| Tài khoản | Mật khẩu | Vai trò |
|-----------|----------|---------|
| gd        | 123456   | Giám đốc / Admin |
| admin     | 123456   | Admin |
| hr1       | 123456   | Nhân sự |
| teacher   | 123456   | Giảng viên |
| student   | 123456   | Học viên |
| leader1, cn1, ... | 123456 | Nhân viên |

> Đổi `DB_PASS` trong `config/database.php` nếu MySQL có mật khẩu.

## Tính năng chính

### Module Nhân sự
- Hồ sơ nhân viên, phòng ban, chức vụ
- Chấm công, lịch làm việc, đăng ký/đổi ca
- Nghỉ phép, tăng ca
- Quy trình phê duyệt đa bước theo chức vụ
- Báo cáo, nhật ký hoạt động

### Khảo sát do người dùng tạo — mới
- **Học tập > Khảo sát > Tạo khảo sát**: mọi tài khoản đều tạo được. Chọn đối tượng: **Toàn công ty**, **theo bộ phận** (người thường chọn bộ phận của mình, kèm bộ phận con; Admin/Nhân sự chọn mọi bộ phận) hoặc **học viên khóa học** (giảng viên/admin).
- Khảo sát mới là **bản nháp**; thêm câu hỏi rồi bấm **Phát hành & gửi thông báo**. Có nút nhắc người chưa trả lời, thu hồi về nháp. Người tạo tự xem thống kê (kèm tỉ lệ phản hồi).
- CSDL cũ tự nâng cấp (schema v11), không cần import lại.

### Nhập / xuất danh sách nhân viên (Excel) — mới
- Vào **Nhân sự > Hồ sơ nhân viên > Nhập / xuất Excel** (`employees/import.php`) — **chỉ Nhân sự (hr) và Quản trị (admin)**.
- Tải **file mẫu** → điền nhiều CNV cùng lúc → tải lên → **xem trước** → xác nhận. Dòng lỗi bị bỏ qua, dòng hợp lệ vẫn nhập.
- Khóa đối chiếu là **Mã nhân viên**: mã mới → tạo tài khoản với quyền mặc định **Học viên** (`student`), mật khẩu `123456`, bắt đổi mật khẩu lần đầu; mã đã có → cập nhật (ô trống giữ nguyên). Import **không bao giờ đổi quyền**.
- **Xuất danh sách** (theo bộ lọc) có cùng cột với file nhập → sửa rồi nhập lại để cập nhật hàng loạt.
- Đồng bộ với **Quản trị > Quản lý tài khoản** (cùng bảng `users`): lọc theo vai trò/phòng ban/trạng thái, phân trang, đổi vai trò / khóa / reset mật khẩu **hàng loạt**, luôn giữ lại ít nhất 1 quản trị viên.
- Không cần đổi CSDL.

### Module Học tập
- Khóa học & bài học (video, tài liệu, HTML)
- Quiz trắc nghiệm + tự luận (giảng viên chấm)
- Khảo sát + biểu đồ
- Diễn đàn theo khóa
- Chat 1-1 / nhóm / lớp (AJAX polling) + gọi thoại/video WebRTC
- Chứng chỉ, điểm thưởng, huy hiệu, chuỗi ngày học
- Lịch học trực tuyến (Zoom/Meet)

### Tích hợp đặc biệt
- **Chat nổi góc dưới bên trái** — dùng chung toàn hệ thống
- **Admin → Cài đặt hệ thống**: 2 nhóm tùy chọn (Nhân sự | Học tập)
- Logo & thương hiệu **PeopleHub**
- Phân quyền thống nhất: admin / hr / teacher / employee / student

## Cấu trúc thư mục chính

```
hrm_learning/          (hoặc đổi thành peoplehub/)
├── admin/             settings.php (2 nhóm tùy chọn), logs, users
├── learn/             Module đào tạo (courses, quiz, forum, chat, teacher, student...)
├── includes/          auth, navbar, footer (chat FAB)
├── assets/            css, js, images (logo, favicon)
├── database/          peoplehub.sql
└── config/            config.php (APP_NAME = PeopleHub), database.php
```

## Lưu ý
- Module Learning nằm dưới `/learn/...`, giữ nguyên luồng eLearning gốc.
- Chat dùng chung — click icon góc dưới trái để mở.


## Học tập dùng danh sách nhân viên (cập nhật 04/12/2026)
- Người học là **nhân viên có sẵn** (khớp theo *Mã nhân viên*), không tạo tài khoản mới.
- Tạo khóa học xong -> nút **Import danh sách học viên** (trang quản lý khóa học). Người trong danh sách mới **thấy khóa học**.
- Tạo bài thi xong -> nút **Import danh sách học viên** (trang câu hỏi). Có danh sách thì **chỉ người trong danh sách** thấy & làm được bài thi; bỏ giới hạn bằng nút "Bỏ giới hạn".
- Trang: `learn/teacher/student_io.php` (file mẫu có sẵn sheet danh sách nhân viên để tra mã).

## Đã sửa
- Diễn đàn "Not Found": menu Diễn đàn nay hiện danh sách diễn đàn theo khóa; sửa toàn bộ đường dẫn thiếu `learn/`.
- `upcoming_events()`, `event_html()` và các hàm thiếu khác: bổ sung trong `includes/learn/helpers.php` (Học của tôi, Lịch học trực tuyến chạy lại).
- Thêm trang `learn/reports/` (báo cáo học tập, xuất Excel). PDF cần thư viện `lib/tfpdf` (chưa có trong gói).

## Password admin mặc định là: 123456

## Bảo mật khi đưa ra ngoài (cập nhật 05/12/2026)

Xem chi tiết trong `BAO-CAO-BAO-MAT.md`. Tóm tắt các bước bắt buộc trước khi public:

1. Tạo `config/config.local.php` (mẫu: `config.local.php.example`): user MySQL riêng (không dùng root), `APP_URL`, `TRUST_PROXY_HTTPS` nếu có reverse proxy. `APP_DEBUG` mặc định đã TẮT.
2. Chạy HTTPS (cookie phiên tự thêm cờ `Secure`, tự gửi HSTS khi có HTTPS).
3. Xóa / đổi mật khẩu các tài khoản mẫu (`admin`, `gd`, `hr1`... mật khẩu 123456). Tài khoản mẫu đã bị ép đổi mật khẩu ở lần đăng nhập đầu.
4. Reset / tạo / import tài khoản nay dùng **mật khẩu tạm ngẫu nhiên** (hiện 1 lần); mật khẩu mới tối thiểu 8 ký tự, có chữ + số.
5. Apache cần `AllowOverride All` cho thư mục dự án (các file `.htaccess` chặn truy cập `config/`, `includes/`, `database/` và chặn thực thi mã trong `assets/uploads/`). Nếu dùng Nginx/IIS phải cấu hình tương đương.
6. Chỉ cho phép truy cập từ mạng nội bộ / VPN nếu có thể (firewall hoặc `Require ip`).
