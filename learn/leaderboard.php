<?php
/** BẢNG XẾP HẠNG theo điểm tích lũy (tuần / tháng / tất cả) */
require_once __DIR__ . '/../includes/init.php';
require_login();
$uid = current_user_id();
$period = in_array(input('p'), ['week', 'month', 'all'], true) ? input('p') : 'week';
$rows = leaderboard($period, 20);
$me = is_learner() ? my_rank($uid, $period) : null;
$inTop = $me && in_array($uid, array_column($rows, 'id'));
$labels = ['week' => 'Tuần này', 'month' => 'Tháng này', 'all' => 'Tất cả'];
$medal = [1 => '🥇', 2 => '🥈', 3 => '🥉'];

$pageTitle = 'Bảng xếp hạng';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-bar-chart-fill text-warning"></i> Bảng xếp hạng</h3>
    <ul class="nav nav-pills">
        <?php foreach ($labels as $k => $lb): ?><li class="nav-item"><a class="nav-link py-1 <?= $period === $k ? 'active' : '' ?>" href="<?= url('learn/leaderboard.php?p=' . $k) ?>"><?= $lb ?></a></li><?php endforeach; ?>
    </ul>
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <?php if ($me && !$inTop): ?>
            <div class="alert alert-primary">Hạng của bạn: <strong>#<?= $me['rank'] ?></strong> · <?= $me['pts'] ?> điểm</div>
        <?php elseif (is_learner() && !$me): ?>
            <div class="alert alert-info">Bạn chưa có điểm trong kỳ này. Hoàn thành một bài học để lên bảng xếp hạng!</div>
        <?php endif; ?>
        <div class="card shadow-sm"><table class="table align-middle mb-0">
            <thead><tr><th style="width:70px">Hạng</th><th>Học viên</th><th class="text-center">Chuỗi</th><th class="text-center">Huy hiệu</th><th class="text-end">Điểm</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $mine = (int) $r['id'] === $uid; ?>
                <tr class="<?= $mine ? 'table-primary' : '' ?>">
                    <td class="fs-5"><?= $medal[$r['rank']] ?? '#' . $r['rank'] ?></td>
                    <td><img src="<?= avatar_url($r) ?>" width="32" height="32" class="rounded-circle me-2"><?= e($r['full_name']) ?><?= $mine ? ' <span class="badge bg-primary">Bạn</span>' : '' ?></td>
                    <td class="text-center"><?= $r['streak'] ? '🔥 ' . $r['streak'] : '<span class="text-muted">—</span>' ?></td>
                    <td class="text-center"><i class="bi bi-award-fill text-success"></i> <?= (int) $r['badges'] ?></td>
                    <td class="text-end fw-bold"><?= $r['pts'] ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">Chưa có dữ liệu xếp hạng.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
    <div class="col-lg-4">
        <div class="card shadow-sm"><div class="card-body">
            <h6>Cách tính điểm</h6>
            <ul class="small mb-2">
                <li>Hoàn thành 1 bài học: <strong>+<?= POINTS['lesson'] ?></strong></li>
                <li>Học trong ngày (1 lần/ngày): <strong>+<?= POINTS['daily'] ?></strong></li>
                <li>Bài kiểm tra: tối đa <strong>+<?= POINTS['quiz_max'] ?></strong> theo điểm đạt</li>
                <li>Hoàn thành khóa học: <strong>+<?= POINTS['course'] ?></strong> và nhận chứng chỉ</li>
            </ul>
            <?php if (is_learner()): ?><a href="<?= url('learn/achievements.php') ?>" class="btn btn-outline-primary btn-sm">Xem thành tích &amp; huy hiệu của tôi</a><?php endif; ?>
        </div></div>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
