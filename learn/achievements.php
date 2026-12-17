<?php
/** THÀNH TÍCH của học viên: điểm, chuỗi ngày học, huy hiệu, chứng chỉ */
require_once __DIR__ . '/../includes/init.php';
require_permission('dashboard.student');
$uid = current_user_id();
award_badges($uid);                                       // bù huy hiệu nếu đủ điều kiện nhưng chưa được trao

$st = streak_info($uid);
$points = total_points($uid);
$rank = my_rank($uid, 'all');
$owned = user_badge_codes($uid);
$certN = (int) q_val('SELECT COUNT(*) FROM certificates WHERE user_id = ?', [$uid]);
$studied = array_flip(array_column(q_all('SELECT study_date FROM study_days WHERE user_id = ? AND study_date >= ?', [$uid, date('Y-m-d', strtotime('-34 days'))]), 'study_date'));

$pageTitle = 'Thành tích';
require BASE_PATH . '/includes/header.php';
?>
<h3 class="mb-3"><i class="bi bi-award-fill text-success"></i> Thành tích của tôi</h3>
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card card-body text-center shadow-sm"><div class="fs-2">🔥</div><div class="fs-3 fw-bold"><?= $st['current'] ?> ngày</div><small class="text-muted">Chuỗi học hiện tại (dài nhất: <?= $st['best'] ?>)</small></div></div>
    <div class="col-6 col-lg-3"><div class="card card-body text-center shadow-sm"><div class="fs-2">⭐</div><div class="fs-3 fw-bold"><?= $points ?></div><small class="text-muted">Điểm tích lũy<?= $rank ? ' · hạng #' . $rank['rank'] : '' ?></small></div></div>
    <div class="col-6 col-lg-3"><div class="card card-body text-center shadow-sm"><div class="fs-2">🏅</div><div class="fs-3 fw-bold"><?= count($owned) ?>/<?= count(BADGES) ?></div><small class="text-muted">Huy hiệu đã đạt</small></div></div>
    <div class="col-6 col-lg-3"><a class="text-decoration-none text-body" href="<?= url('learn/certificates.php') ?>"><div class="card card-body text-center shadow-sm"><div class="fs-2">📜</div><div class="fs-3 fw-bold"><?= $certN ?></div><small class="text-muted">Chứng chỉ</small></div></a></div>
</div>

<?php if (!$st['today']): ?><div class="alert alert-warning py-2"><i class="bi bi-fire"></i> Hôm nay bạn chưa học. Hoàn thành một bài học để <?= $st['current'] ? 'giữ chuỗi ' . $st['current'] . ' ngày' : 'bắt đầu chuỗi mới' ?>!</div><?php endif; ?>

<h5>Lịch học 5 tuần gần nhất</h5>
<div class="d-flex flex-wrap gap-1 mb-4" style="max-width:420px">
    <?php for ($i = 34; $i >= 0; $i--): $d = date('Y-m-d', strtotime("-$i days")); ?>
        <div title="<?= date('d/m', strtotime($d)) ?><?= isset($studied[$d]) ? ' — đã học' : '' ?>" class="rounded <?= isset($studied[$d]) ? 'bg-success' : 'bg-body-secondary' ?>" style="width:50px;height:20px;flex:0 0 calc(14.28% - 4px)"></div>
    <?php endfor; ?>
</div>

<h5>Huy hiệu</h5>
<div class="row g-3">
    <?php foreach (BADGES as $code => [$name, $desc, $icon, $color]): $got = isset($owned[$code]); ?>
        <div class="col-6 col-md-4 col-xl-3"><div class="card h-100 shadow-sm text-center <?= $got ? '' : 'opacity-50' ?>"><div class="card-body">
            <i class="bi <?= $icon ?>" style="font-size:2.6rem;color:<?= $got ? $color : '#9aa0a6' ?>"></i>
            <div class="fw-semibold mt-1"><?= e($name) ?></div>
            <div class="small text-muted"><?= e($desc) ?></div>
            <div class="small mt-1 <?= $got ? 'text-success' : 'text-muted' ?>"><?= $got ? '✔ ' . date('d/m/Y', strtotime($owned[$code])) : '🔒 Chưa đạt' ?></div>
        </div></div></div>
    <?php endforeach; ?>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
