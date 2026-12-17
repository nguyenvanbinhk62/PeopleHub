<?php
$unreadNotif = is_logged_in() ? (int) q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [current_user_id()]) : 0;
$pendingApprove = is_logged_in() && function_exists('pending_count') ? pending_count(current_user_id()) : 0;
$cur = $_SERVER['SCRIPT_NAME'];
$active = fn(string ...$parts) => array_reduce($parts, fn($c, $p) => $c || strpos($cur, $p) !== false, false) ? 'active' : '';
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container-fluid px-3 px-lg-5">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= url(is_logged_in() ? 'dashboard.php' : 'auth/login.php') ?>">
            <span class="brand-logo d-inline-flex align-items-center justify-content-center rounded-circle bg-white text-primary" style="width:32px;height:32px;font-size:1.1rem">
                <i class="bi bi-people-fill"></i>
            </span>
            <span><?= APP_NAME ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
            <?php if (is_logged_in()): ?>
                <li class="nav-item"><a class="nav-link <?= $active('/dashboard.php') ?>" href="<?= url('dashboard.php') ?>"><i class="bi bi-speedometer2"></i> Tổng quan</a></li>

                <!-- HRM modules -->
                <li class="nav-item"><a class="nav-link <?= $active('/attendance/index.php') ?>" href="<?= url('attendance/index.php') ?>"><i class="bi bi-fingerprint"></i> Chấm công</a></li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $active('/shifts/register', '/shifts/my', '/overtime/', '/leave/index') ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-file-earmark-text"></i> Đơn của tôi</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= url('shifts/register.php') ?>"><i class="bi bi-arrow-left-right"></i> Đăng ký / đổi ca</a></li>
                        <li><a class="dropdown-item" href="<?= url('overtime/index.php') ?>"><i class="bi bi-alarm"></i> Tăng ca</a></li>
                        <li><a class="dropdown-item" href="<?= url('leave/index.php') ?>"><i class="bi bi-calendar2-x"></i> Nghỉ phép</a></li>
                    </ul>
                </li>
                <li class="nav-item"><a class="nav-link <?= $active('/shifts/schedule.php') ?>" href="<?= url('shifts/schedule.php') ?>"><i class="bi bi-calendar-week"></i> Lịch làm việc</a></li>
                <li class="nav-item"><a class="nav-link <?= $active('/approvals/inbox.php') ?>" href="<?= url('approvals/inbox.php') ?>"><i class="bi bi-check2-square"></i> Chờ tôi duyệt <?php if ($pendingApprove): ?><span class="badge bg-danger rounded-pill"><?= $pendingApprove ?></span><?php endif; ?></a></li>

                <!-- LEARNING modules -->
                <?php if (can('course.enroll') || can('course.learn') || can('course.manage') || can('course.create')): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $active('/learn/') ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-journal-bookmark"></i> Học tập</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= url('learn/courses/index.php') ?>"><i class="bi bi-collection-play"></i> Khóa học</a></li>
                        <?php if (can('course.create') || can('course.manage') || has_role('teacher', 'admin', 'hr')): ?>
                        <li><a class="dropdown-item" href="<?= url('learn/teacher/index.php') ?>"><i class="bi bi-easel"></i> Quản lý giảng dạy</a></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item" href="<?= url('learn/student/index.php') ?>"><i class="bi bi-person-video3"></i> Học của tôi</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= url('learn/forum/index.php') ?>"><i class="bi bi-chat-left-text"></i> Diễn đàn</a></li>
                        <li><a class="dropdown-item" href="<?= url('learn/survey/index.php') ?>"><i class="bi bi-clipboard-data"></i> Khảo sát</a></li>
                        <li><a class="dropdown-item" href="<?= url('learn/achievements.php') ?>"><i class="bi bi-trophy"></i> Thành tích</a></li>
                        <li><a class="dropdown-item" href="<?= url('learn/leaderboard.php') ?>"><i class="bi bi-bar-chart-line"></i> Bảng xếp hạng</a></li>
                        <li><a class="dropdown-item" href="<?= url('learn/certificates.php') ?>"><i class="bi bi-award"></i> Chứng chỉ</a></li>
                        <li><a class="dropdown-item" href="<?= url('learn/schedule.php') ?>"><i class="bi bi-camera-video"></i> Lịch học trực tuyến</a></li>
                    </ul>
                </li>
                <?php endif; ?>

                <?php if (has_role('admin', 'hr')): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $active('/employees/', '/org/', '/shifts/manage', '/shifts/manual_add', '/attendance/manage', '/requests/all', '/reports/', '/leave/types') ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-briefcase"></i> Nhân sự</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= url('employees/index.php') ?>"><i class="bi bi-people"></i> Hồ sơ nhân viên</a></li>
                        <li><a class="dropdown-item" href="<?= url('org/departments.php') ?>"><i class="bi bi-diagram-3"></i> Phòng ban</a></li>
                        <li><a class="dropdown-item" href="<?= url('org/positions.php') ?>"><i class="bi bi-award"></i> Chức vụ</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= url('shifts/manage.php') ?>"><i class="bi bi-clock"></i> Danh mục ca làm</a></li>
                        <li><a class="dropdown-item" href="<?= url('shifts/manual_add.php') ?>"><i class="bi bi-person-plus"></i> Bổ sung ca (thêm tay)</a></li>
                        <li><a class="dropdown-item" href="<?= url('leave/types.php') ?>"><i class="bi bi-calendar-heart"></i> Loại nghỉ phép</a></li>
                        <li><a class="dropdown-item" href="<?= url('attendance/manage.php') ?>"><i class="bi bi-clipboard-check"></i> Tổng hợp chấm công</a></li>
                        <li><a class="dropdown-item" href="<?= url('requests/all.php') ?>"><i class="bi bi-collection"></i> Tất cả đơn từ</a></li>
                        <li><a class="dropdown-item" href="<?= url('reports/index.php') ?>"><i class="bi bi-graph-up-arrow"></i> Báo cáo</a></li>
                    </ul>
                </li>
                <?php endif; ?>

                <?php if (has_role('admin')): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $active('/approvals/workflow', '/admin/') ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-gear"></i> Quản trị</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= url('approvals/workflows.php') ?>"><i class="bi bi-diagram-2"></i> Quy trình phê duyệt</a></li>
                        <li><a class="dropdown-item" href="<?= url('admin/schedule_permissions.php') ?>"><i class="bi bi-shield-check"></i> Phân quyền lịch làm việc</a></li>
                        <li><a class="dropdown-item" href="<?= url('admin/logs.php') ?>"><i class="bi bi-clock-history"></i> Nhật ký hoạt động</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= url('admin/settings.php') ?>"><i class="bi bi-sliders"></i> Cài đặt hệ thống</a></li>
                        <li><a class="dropdown-item" href="<?= url('admin/users.php') ?>"><i class="bi bi-person-gear"></i> Quản lý tài khoản</a></li>
                    </ul>
                </li>
                <?php endif; ?>
            <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link" href="#" data-bs-toggle="dropdown" title="Đổi nền giao diện"><i class="bi bi-palette"></i></a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li class="dropdown-header">Nền giao diện</li>
                        <?php foreach (['default' => 'Mặc định', 'ocean' => 'Xanh biển', 'sunset' => 'Hoàng hôn', 'forest' => 'Xanh lá', 'lavender' => 'Tím nhạt', 'dark' => 'Chế độ tối'] as $bgKey => $n): ?>
                            <li><button type="button" class="dropdown-item" data-bg-set="<?= $bgKey ?>"><span class="bg-swatch" data-bg-sample="<?= $bgKey ?>"></span><?= $n ?></button></li>
                        <?php endforeach; ?>
                    </ul>
                </li>
                <?php if (is_logged_in()): ?>
                    <li class="nav-item dropdown" id="bellDropdown">
                        <a class="nav-link position-relative" href="#" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Thông báo">
                            <i class="bi bi-bell-fill"></i>
                            <span id="bellBadge" class="badge bg-danger rounded-pill <?= $unreadNotif ? '' : 'd-none' ?>" data-count="<?= $unreadNotif ?>"><?= $unreadNotif ?></span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="width:380px;max-width:92vw">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                <strong>Thông báo</strong>
                                <button type="button" class="btn btn-link btn-sm p-0" id="bellReadAll">Đánh dấu đã đọc tất cả</button>
                            </div>
                            <div id="bellList" style="max-height:60vh;overflow:auto"><div class="p-3 text-center text-muted small">Đang tải...</div></div>
                            <a href="<?= url('notifications.php') ?>" class="d-block text-center border-top py-2 small">Xem tất cả thông báo</a>
                        </div>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <img src="<?= avatar_url(current_user()) ?>" width="24" height="24" class="rounded-circle me-1" style="object-fit:cover" alt="">
                            <?= e($_SESSION['name']) ?> <small class="opacity-75">(<?= e(current_user()['position_name'] ?? role_label(user_role())) ?>)</small>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="<?= url('profile.php') ?>"><i class="bi bi-person-circle"></i> Hồ sơ &amp; ảnh đại diện</a></li>
                            <li><a class="dropdown-item" href="<?= url('profile.php?tab=password') ?>"><i class="bi bi-key"></i> Đổi mật khẩu</a></li>
                            <li><a class="dropdown-item" href="<?= url('profile.php?tab=log') ?>"><i class="bi bi-clock-history"></i> Nhật ký hoạt động</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><form method="post" action="<?= url('auth/logout.php') ?>" class="m-0"><?= csrf_field() ?><button type="submit" class="dropdown-item">Đăng xuất</button></form></li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= url('auth/login.php') ?>">Đăng nhập</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
