<?php
require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/_common.php';
require_login();                                  // mọi người dùng xem được thống kê khảo sát do MÌNH tạo (can_manage_survey kiểm tra bên dưới)

$s = survey_or_deny(input_int('id'));
if (!can_manage_survey($s)) deny();
$questions = survey_questions((int) $s['id']);
$totalResponses = (int) q_val('SELECT COUNT(*) FROM survey_responses WHERE survey_id = ?', [$s['id']]);

foreach ($questions as &$qs) {
    $t = $qs['type']; $st = $qs['settings']; $qid = (int) $qs['id'];
    $qs['view'] = 'none';
    if ($t === 'section') continue;
    $qs['answered'] = (int) q_val('SELECT COUNT(DISTINCT response_id) FROM survey_answers WHERE question_id = ?', [$qid]);

    if (in_array($t, SURVEY_CHOICE, true)) {
        $counts = array_column(q_all('SELECT option_id, COUNT(*) n FROM survey_answers WHERE question_id = ? AND option_id IS NOT NULL GROUP BY option_id', [$qid]), 'n', 'option_id');
        $qs['view'] = 'chart'; $qs['chart'] = $t === 'checkbox' ? 'bar' : 'pie';
        $qs['labels'] = array_column($qs['options'], 'option_text');
        $qs['data'] = array_map(fn($o) => (int) ($counts[$o['id']] ?? 0), $qs['options']);
        $qs['others'] = array_column(q_all('SELECT answer_text FROM survey_answers WHERE question_id = ? AND option_id IS NULL AND answer_text IS NOT NULL', [$qid]), 'answer_text');
    } elseif ($t === 'rating') {
        $L = (int) ($st['levels'] ?? 5);
        $counts = array_column(q_all('SELECT answer_text, COUNT(*) n FROM survey_answers WHERE question_id = ? GROUP BY answer_text', [$qid]), 'n', 'answer_text');
        $qs['view'] = 'chart'; $qs['chart'] = 'bar';
        $qs['labels'] = array_map(fn($n) => ($st['symbol'] ?? 'star') === 'star' ? $n . ' ★' : (string) $n, range(1, $L));
        $qs['data'] = array_map(fn($n) => (int) ($counts[$n] ?? 0), range(1, $L));
        $qs['summary'] = 'Điểm trung bình: ' . ($qs['answered'] ? round((float) q_val('SELECT AVG(CAST(answer_text AS DECIMAL(10,2))) FROM survey_answers WHERE question_id = ?', [$qid]), 2) : '—') . ' / ' . $L;
    } elseif ($t === 'nps') {
        $counts = array_column(q_all('SELECT answer_text, COUNT(*) n FROM survey_answers WHERE question_id = ? GROUP BY answer_text', [$qid]), 'n', 'answer_text');
        $data = array_map(fn($n) => (int) ($counts[$n] ?? 0), range(0, 10));
        $tot = array_sum($data); $prom = $data[9] + $data[10]; $det = array_sum(array_slice($data, 0, 7));
        $qs['view'] = 'chart'; $qs['chart'] = 'bar'; $qs['labels'] = range(0, 10); $qs['data'] = $data;
        $qs['colors'] = array_merge(array_fill(0, 7, '#dc3545'), ['#ffc107', '#ffc107', '#198754', '#198754']);
        $qs['summary'] = $tot ? 'NPS = ' . round(($prom - $det) * 100 / $tot) . '  (Người ủng hộ ' . $prom . ' · Trung lập ' . ($data[7] + $data[8]) . ' · Người phản đối ' . $det . ')' : 'Chưa có câu trả lời.';
    } elseif ($t === 'ranking') {
        $map = [];
        foreach (q_all('SELECT option_id, AVG(CAST(answer_text AS DECIMAL(10,2))) a, COUNT(*) c FROM survey_answers WHERE question_id = ? GROUP BY option_id', [$qid]) as $r) $map[(int) $r['option_id']] = $r;
        $list = [];
        foreach ($qs['options'] as $o) { $r = $map[(int) $o['id']] ?? null; $list[] = ['text' => $o['option_text'], 'avg' => $r ? round((float) $r['a'], 2) : null, 'c' => $r ? (int) $r['c'] : 0]; }
        usort($list, fn($a, $b) => ($a['avg'] ?? 99) <=> ($b['avg'] ?? 99));
        $qs['view'] = 'ranking'; $qs['rank'] = $list;
    } elseif ($t === 'likert') {
        $m = [];
        foreach (q_all('SELECT option_id, answer_text, COUNT(*) n FROM survey_answers WHERE question_id = ? GROUP BY option_id, answer_text', [$qid]) as $r) $m[(int) $r['option_id']][(int) $r['answer_text']] = (int) $r['n'];
        $qs['view'] = 'likert'; $qs['matrix'] = $m;
    } else {
        $qs['view'] = 'texts';
        $qs['texts'] = q_all('SELECT sa.answer_text, u.full_name FROM survey_answers sa JOIN survey_responses r ON r.id = sa.response_id
                              JOIN users u ON u.id = r.user_id WHERE sa.question_id = ? ORDER BY sa.id DESC', [$qid]);
    }
}
unset($qs);

$fmt = function (string $type, string $v): string {
    if ($type === 'date' && strtotime($v)) return date('d/m/Y', strtotime($v));
    if ($type === 'datetime' && strtotime($v)) return date('d/m/Y H:i', strtotime($v));
    return $v;
};
$pageTitle = 'Thống kê: ' . $s['title'];
$extraScripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js'];
require BASE_PATH . '/includes/header.php';
?>
<nav class="mb-2"><a href="<?= url('learn/survey/index.php') ?>">&larr; Khảo sát</a></nav>
<?php $audN = count(survey_audience_ids($s)); [$scLabel, $scColor] = survey_scope_label($s); ?>
<h3><?= e($s['title']) ?> <small class="text-muted fs-6"><?= $totalResponses ?> phản hồi</small></h3>
<p class="mb-3"><span class="badge bg-<?= $scColor ?>"><?= e($scLabel) ?></span>
    <?= $s['is_published'] ? '<span class="badge bg-success">Đã phát hành</span>' : '<span class="badge bg-warning text-dark">Bản nháp</span>' ?>
    <span class="small text-muted ms-1">Đối tượng: <?= $audN ?> người<?= $audN ? ' · tỉ lệ phản hồi ' . min(100, round($totalResponses * 100 / $audN)) . '%' : '' ?></span></p>
<div class="row g-3">
<?php $num = 0; foreach ($questions as $qs): if ($qs['type'] === 'section'): ?>
    <div class="col-12"><h5 class="border-bottom pb-1 mt-2"><?= e($qs['question_text']) ?></h5></div>
<?php continue; endif; $num++; ?>
    <div class="<?= $qs['view'] === 'likert' ? 'col-12' : 'col-lg-6' ?>"><div class="card card-body shadow-sm h-100">
        <h6><?= $num ?>. <?= e($qs['question_text']) ?> <small class="text-muted">(<?= e(SURVEY_TYPES[$qs['type']] ?? $qs['type']) ?> · <?= $qs['answered'] ?> trả lời)</small></h6>
        <?php if (!empty($qs['summary'])): ?><p class="mb-1 fw-semibold"><?= e($qs['summary']) ?></p><?php endif; ?>
        <?php if ($qs['view'] === 'chart'): ?>
            <canvas class="survey-chart" data-type="<?= $qs['chart'] ?>" data-axis="<?= in_array($qs['type'], ['rating', 'nps'], true) ? 'x' : 'y' ?>" data-labels='<?= e(json_encode($qs['labels'], JSON_UNESCAPED_UNICODE)) ?>'
                    data-values='<?= e(json_encode($qs['data'])) ?>' data-colors='<?= e(json_encode($qs['colors'] ?? [])) ?>'></canvas>
            <?php if (!empty($qs['others'])): ?><div class="small mt-2"><strong>Câu trả lời "Khác":</strong><ul class="mb-0"><?php foreach ($qs['others'] as $o): ?><li><?= e($o) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php elseif ($qs['view'] === 'ranking'): ?>
            <ol class="mb-0"><?php foreach ($qs['rank'] as $r): ?><li><?= e($r['text']) ?> <span class="text-muted small">— thứ hạng TB <?= $r['avg'] ?? '—' ?> (<?= $r['c'] ?> lượt)</span></li><?php endforeach; ?></ol>
            <div class="small text-muted mt-1">Thứ hạng trung bình càng nhỏ càng được ưu tiên.</div>
        <?php elseif ($qs['view'] === 'likert'): $scale = $qs['settings']['scale'] ?? []; ?>
            <div class="table-responsive"><table class="table table-sm text-center mb-0">
                <thead><tr><th class="text-start">Phát biểu</th><?php foreach ($scale as $lb): ?><th class="small fw-normal"><?= e($lb) ?></th><?php endforeach; ?><th class="small">TB</th></tr></thead>
                <tbody><?php foreach ($qs['options'] as $o): $row = $qs['matrix'][(int) $o['id']] ?? []; $n = array_sum($row); $sum = 0; foreach ($row as $k => $c) $sum += $k * $c; ?>
                    <tr><td class="text-start"><?= e($o['option_text']) ?></td>
                        <?php foreach ($scale as $k => $lb): ?><td><?= $row[$k + 1] ?? 0 ?></td><?php endforeach; ?>
                        <td class="fw-semibold"><?= $n ? round($sum / $n, 2) : '—' ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php else: ?>
            <ul class="list-unstyled small mb-0" style="max-height:260px;overflow:auto">
                <?php foreach ($qs['texts'] as $t): ?>
                    <li class="border-bottom py-1"><?= nl2br(e($fmt($qs['type'], (string) $t['answer_text']))) ?><?php if (!$s['is_anonymous']): ?> <span class="text-muted">— <?= e($t['full_name']) ?></span><?php endif; ?></li>
                <?php endforeach; ?>
                <?php if (!$qs['texts']): ?><li class="text-muted">Chưa có câu trả lời.</li><?php endif; ?>
            </ul>
        <?php endif; ?>
    </div></div>
<?php endforeach; ?>
</div>
<script>
window.addEventListener('load', () => {
    document.querySelectorAll('.survey-chart').forEach(c => {
        const type = c.dataset.type, colors = JSON.parse(c.dataset.colors || '[]');
        new Chart(c, {
            type,
            data: { labels: JSON.parse(c.dataset.labels), datasets: [{ label: 'Số lượt chọn', data: JSON.parse(c.dataset.values),
                    backgroundColor: colors.length ? colors : ['#0d6efd', '#198754', '#ffc107', '#dc3545', '#6f42c1', '#20c997', '#fd7e14'] }] },
            options: type === 'bar' ? { indexAxis: c.dataset.axis || 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } }, y: { beginAtZero: true, ticks: { precision: 0 } } } } : {}
        });
    });
});
</script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
