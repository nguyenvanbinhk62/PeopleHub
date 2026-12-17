<?php
require_once __DIR__ . '/../../includes/init.php';
require_permission('chat.use');

// Mở sẵn phòng: ?room_id=  hoặc ?course_id= (phòng lớp)
$roomId = input_int('room_id');
if (!$roomId && input_int('course_id')) {
    $course = course_or_deny(input_int('course_id'), false);
    add_to_course_chat((int) $course['id'], current_user_id());   // đảm bảo đã là thành viên
    $roomId = (int) q_val('SELECT id FROM chat_rooms WHERE course_id = ?', [$course['id']]);
}

$pageTitle = 'Chat';
$extraScripts = [url('assets/js/call.js'), url('assets/js/chat.js')];
require BASE_PATH . '/includes/header.php';
?>
<div class="chat-app card shadow-sm" data-room="<?= $roomId ?>" data-interval="<?= CHAT_POLL_INTERVAL ?>">
    <div class="row g-0 h-100">
        <!-- Danh sách phòng -->
        <div class="col-lg-3 col-md-4 border-end d-flex flex-column h-100 chat-sidebar">
            <div class="p-2 border-bottom d-flex gap-1">
                <input id="userSearch" class="form-control form-control-sm" placeholder="Tìm người để nhắn tin...">
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#groupModal" title="Tạo nhóm"><i class="bi bi-people"></i></button>
            </div>
            <div id="userResults" class="list-group list-group-flush"></div>
            <div id="roomList" class="list-group list-group-flush overflow-auto flex-grow-1"></div>
        </div>
        <!-- Khung tin nhắn -->
        <div class="col-lg-9 col-md-8 d-flex flex-column h-100">
            <div class="p-2 px-3 border-bottom d-flex align-items-center gap-2 flex-wrap">
                <div class="fw-semibold flex-grow-1 text-truncate" id="roomTitle">Chọn một cuộc trò chuyện</div>
                <div id="roomTools" class="d-flex gap-1 align-items-center" hidden>
                    <div class="input-group input-group-sm" style="width:230px">
                        <input id="searchInput" class="form-control" placeholder="Tìm tin nhắn, tên file...">
                        <button type="button" class="btn btn-outline-secondary" id="searchBtn"><i class="bi bi-search"></i></button>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-success" data-call="audio" title="Gọi thoại"><i class="bi bi-telephone"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-call="video" title="Họp video"><i class="bi bi-camera-video"></i></button>
                </div>
            </div>
            <div id="callBanner" class="bg-success-subtle border-bottom py-1 px-3 d-none align-items-center justify-content-between small">
                <span id="callBannerText"></span><button type="button" class="btn btn-sm btn-success" id="callJoin"><i class="bi bi-telephone-inbound"></i> Tham gia</button>
            </div>
            <div class="position-relative flex-grow-1" style="min-height:0">
                <div id="searchPanel" class="position-absolute top-0 start-0 end-0 bottom-0 bg-body overflow-auto p-3" style="z-index:5" hidden>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="form-check small"><input type="checkbox" class="form-check-input" id="searchAll"><label class="form-check-label" for="searchAll">Tìm ở tất cả cuộc trò chuyện</label></div>
                        <button type="button" class="btn-close" id="searchClose"></button>
                    </div>
                    <div id="searchList" class="list-group"></div>
                </div>
                <div id="messages" class="h-100 overflow-auto p-3"></div>
            </div>
            <form id="sendForm" class="p-2 border-top d-flex gap-2 align-items-center" autocomplete="off" hidden>
                <label class="btn btn-light mb-0" title="Đính kèm file"><i class="bi bi-paperclip"></i><input type="file" name="file" id="fileInput" hidden></label>
                <input name="message" id="msgInput" class="form-control" placeholder="Nhập tin nhắn... (Enter để gửi)" maxlength="2000">
                <button class="btn btn-primary"><i class="bi bi-send"></i></button>
            </form>
            <div id="fileName" class="small text-muted px-3 pb-1"></div>
        </div>
    </div>
</div>

<!-- Giao diện cuộc gọi -->
<div id="callOverlay" class="position-fixed top-0 start-0 w-100 h-100 bg-dark flex-column d-none" style="z-index:2000">
    <div class="text-white p-2 px-3" id="callInfo"></div>
    <div id="callGrid" class="flex-grow-1 d-flex flex-wrap gap-2 p-2 justify-content-center align-content-center overflow-auto"></div>
    <div class="p-3 text-center">
        <button type="button" id="btnMic" class="btn btn-light rounded-circle me-2" style="width:52px;height:52px" title="Bật/tắt micro"><i class="bi bi-mic-fill"></i></button>
        <button type="button" id="btnVideo" class="btn btn-light rounded-pill me-2 d-none" title="Chuyển cuộc gọi sang video"><i class="bi bi-camera-video"></i> Bật video</button>
        <button type="button" id="btnShare" class="btn btn-light rounded-pill me-2 d-none" title="Chia sẻ màn hình để trình bày"><i class="bi bi-display"></i> <span>Chia sẻ màn hình</span></button>
        <button type="button" id="btnCam" class="btn btn-light rounded-circle me-2" style="width:52px;height:52px" title="Bật/tắt camera"><i class="bi bi-camera-video-fill"></i></button>
        <button type="button" id="btnHang" class="btn btn-danger rounded-circle" style="width:52px;height:52px" title="Kết thúc"><i class="bi bi-telephone-x-fill"></i></button>
    </div>
</div>

<!-- Modal tạo nhóm -->
<div class="modal fade" id="groupModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form id="groupForm">
        <div class="modal-header"><h5 class="modal-title">Tạo nhóm chat</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input name="name" class="form-control mb-2" placeholder="Tên nhóm" required>
            <input id="groupSearch" class="form-control form-control-sm mb-2" placeholder="Tìm thành viên...">
            <div id="groupUsers" class="list-group" style="max-height:250px;overflow:auto"></div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary">Tạo nhóm</button></div>
    </form>
</div></div></div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
