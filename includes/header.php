<?php /* Biến tùy chọn trước khi include: $pageTitle, $extraScripts */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <title><?= e(($pageTitle ?? '') ? $pageTitle . ' - ' . APP_NAME : APP_NAME) ?></title>
    <link rel="icon" href="<?= url('assets/images/favicon.svg') ?>?v=3" type="image/svg+xml">
    <link rel="icon" href="<?= url('assets/images/favicon-32.png') ?>?v=3" type="image/png" sizes="32x32">
    <link rel="icon" href="<?= url('assets/images/favicon-16.png') ?>?v=3" type="image/png" sizes="16x16">
    <link rel="shortcut icon" href="<?= url('assets/images/favicon.ico') ?>?v=3">
    <link rel="apple-touch-icon" href="<?= url('assets/images/apple-touch-icon.png') ?>?v=3">
    <meta name="theme-color" content="#2563eb">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= url('assets/css/style.css') ?>" rel="stylesheet">
    <script>window.APP = { baseUrl: '<?= BASE_URL ?>', csrf: '<?= csrf_token() ?>', userId: <?= current_user_id() ?> };</script>
<script>(function(){try{var b=localStorage.getItem('bg')||'default';document.documentElement.dataset.bg=b;document.documentElement.dataset.bsTheme=(b==='dark')?'dark':'light';}catch(e){}})();</script>
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>
<main class="container-fluid px-3 px-lg-5 py-4">
    <?= render_flash() ?>
    <?php if (is_logged_in() && !empty(current_user()['must_change_pw']) && basename($_SERVER['SCRIPT_NAME']) !== 'profile.php'): ?>
        <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="bi bi-shield-exclamation"></i> Mật khẩu của bạn đang là mật khẩu mặc định. Hãy đổi mật khẩu để bảo vệ tài khoản.</span>
            <a class="btn btn-sm btn-warning" href="<?= url('profile.php?tab=password') ?>">Đổi mật khẩu ngay</a>
        </div>
    <?php endif; ?>
