<?php
/** LỊCH HỌC: lớp trực tuyến + hạn nộp bài + hạn khảo sát (dạng lịch tháng) */
require_once __DIR__ . '/../includes/init.php';
require_login();

$m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', input('m')) ? input('m') : date('Y-m');
$first = strtotime($m . '-01');
$daysIn = (int) date('t', $first);
$lead = (int) date('N', $first) - 1;                       // số ô trống đầu tháng (T2 = 0)
$events = upcoming_events($first, strtotime($m . '-' . $daysIn . ' 23:59:59'));
$byDay = [];
foreach ($events as $e) $byDay[date('Y-m-d', $e['start'])][] = $e;

$sel = preg_match('/^\d{4}-\d{2}-\d{2}$/', input('day')) ? input('day') : (date('Y-m') === $m ? date('Y-m-d') : $m . '-01');
if (input_int('session')) {                                // mở từ thông báo: nhảy tới ngày của buổi học
    $d = q_val('SELECT start_at FROM live_sessions WHERE id = ?', [input_int('session')]);
    if ($d) { $sel = date('Y-m-d', strtotime($d)); $m = date('Y-m', strtotime($d)); header('Location: ' . url('learn/schedule.php?m=' . $m . '&day=' . $sel)); exit; }
}
$soon = upcoming_events(time(), time() + 7 * 86400);
$soon = array_values(array_filter($soon, fn($e) => !($e['kind'] !== 'live' && $e['done'])));

$manage = [];
if (has_role('teacher') || has_role('admin')) {
    $manage = has_role('admin') ? q_all('SELECT id, title FROM courses ORDER BY title') : q_all('SELECT id, title FROM courses WHERE teacher_id = ? ORDER BY title', [current_user_id()]);
}
$prev = date('Y-m', strtotime($m . '-01 -1 month')); $next = date('Y-m', strtotime($m . '-01 +1 month'));
$wd = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
$colors = ['live' => '#198754', 'quiz' => '#dc3545', 'survey' => '#fd7e14'];

$pageTitle = 'Lịch học';
require BASE_PATH . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><i class="bi bi-calendar-event"></i> Lịch học</h3>
    <?php if ($manage): ?>
        <div class="dropdown">
            <button class="btn btn-success dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-plus-circle"></i> Lên lịch lớp trực tuyến</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php foreach ($manage as $c): ?><li><a class="dropdown-item" href="<?= url('learn/teacher/live.php?course_id=' . $c['id']) ?>"><?= e($c['title']) ?></a></li><?php endforeach; ?>
                <?php if (!$manage): ?><li><span class="dropdown-item-text text-muted">Chưa có khóa học</span></li><?php endif; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>
<div class="row g-4">
    <div class="col-xl-8">
        <div class="card shadow-sm"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <a class="btn btn-outline-secondary btn-sm" href="<?= url('learn/schedule.php?m=' . $prev) ?>"><i class="bi bi-chevron-left"></i></a>
                <strong class="fs-5">Tháng <?= date('m/Y', $first) ?></strong>
                <span><a class="btn btn-outline-secondary btn-sm" href="<?= url('learn/schedule.php') ?>">Hôm nay</a>
                      <a class="btn btn-outline-secondary btn-sm" href="<?= url('learn/schedule.php?m=' . $next) ?>"><i class="bi bi-chevron-right"></i></a></span>
            </div>
            <table class="table table-bordered cal mb-2">
                <thead><tr><?php foreach ($wd as $w): ?><th class="text-center small"><?= $w ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php $cell = 0; echo '<tr>';
                for ($i = 0; $i < $lead; $i++) { echo '<td class="bg-body-tertiary"></td>'; $cell++; }
                for ($d = 1; $d <= $daysIn; $d++) {
                    $key = sprintf('%s-%02d', $m, $d); $list = $byDay[$key] ?? [];
                    $cls = ($key === date('Y-m-d') ? 'cal-today ' : '') . ($key === $sel ? 'cal-sel' : '');
                    echo '<td class="' . $cls . '"><a class="cal-day" href="' . url('learn/schedule.php?m=' . $m . '&day=' . $key) . '">' . $d . '</a>';
                    foreach (array_slice($list, 0, 3) as $e) {
                        echo '<a class="cal-chip" style="background:' . $colors[$e['kind']] . '" href="' . url('learn/schedule.php?m=' . $m . '&day=' . $key) . '" title="' . e($e['title']) . '">' . date('H:i', $e['start']) . ' ' . e($e['title']) . '</a>';
                    }
                    if (count($list) > 3) echo '<small class="text-muted">+' . (count($list) - 3) . ' nữa</small>';
                    echo '</td>';
                    if (++$cell % 7 === 0 && $d < $daysIn) echo '</tr><tr>';
                }
                while ($cell % 7) { echo '<td class="bg-body-tertiary"></td>'; $cell++; }
                echo '</tr>'; ?>
                </tbody>
            </table>
            <div class="small text-muted d-flex gap-3 flex-wrap">
                <span><span class="cal-dot" style="background:#198754"></span> Lớp trực tuyến</span>
                <span><span class="cal-dot" style="background:#dc3545"></span> Hạn nộp bài kiểm tra</span>
                <span><span class="cal-dot" style="background:#fd7e14"></span> Khảo sát đóng</span>
            </div>
        </div></div>
    </div>
    <div class="col-xl-4">
        <h5>Ngày <?= date('d/m/Y', strtotime($sel)) ?></h5>
        <div class="list-group mb-4 shadow-sm">
            <?php foreach ($byDay[$sel] ?? [] as $e) echo event_html($e); ?>
            <?php if (empty($byDay[$sel])): ?><div class="list-group-item text-muted">Không có lịch trong ngày này.</div><?php endif; ?>
        </div>
        <h5>Sắp tới (7 ngày)</h5>
        <div class="list-group shadow-sm">
            <?php foreach (array_slice($soon, 0, 8) as $e) echo event_html($e); ?>
            <?php if (!$soon): ?><div class="list-group-item text-muted">Không có sự kiện nào trong 7 ngày tới.</div><?php endif; ?>
        </div>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
