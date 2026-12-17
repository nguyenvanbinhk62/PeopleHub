<?php
require_once __DIR__ . '/../includes/init.php';
// Chỉ đăng xuất bằng POST (token CSRF đã được init.php kiểm tra) -> trang web khác không thể ép người dùng đăng xuất
if (!is_post()) {
    redirect(is_logged_in() ? 'dashboard.php' : 'auth/login.php');
}
logout();
session_start();
flash('info', 'Bạn đã đăng xuất.');
redirect('auth/login.php');
