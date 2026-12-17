<?php
/** Hiển thị "luồng duyệt dự kiến" trên form tạo đơn: render_flow_preview(preview_flow($type, $user)) */
function render_flow_preview(?array $flow): void
{
    echo '<div><div class="small fw-semibold mb-1"><i class="bi bi-diagram-2"></i> Luồng phê duyệt dự kiến</div>';
    if (!$flow) {
        echo '<div class="alert alert-warning py-2 small mb-0">Chưa có quy trình phê duyệt nào áp dụng cho chức vụ của bạn. Hãy báo quản trị viên cấu hình.</div></div>';
        return;
    }
    echo '<div class="flow-preview">';
    $first = true;
    foreach ($flow['steps'] as $s) {
        if (!$first) echo '<span class="flow-arrow"><i class="bi bi-chevron-right"></i></span>';
        $first = false;
        $cls = $s['action_type'] === 'NOTIFY' ? ' notify' : '';
        echo '<div class="flow-step' . $cls . '"><div class="fw-semibold">' . ($s['action_type'] === 'NOTIFY' ? '<i class="bi bi-megaphone"></i> ' : '') . e($s['position_name']) . '</div>';
        if (!empty($s['skip']))        echo '<div class="text-muted">Bạn giữ chức vụ này — bỏ qua</div>';
        elseif (!empty($s['missing'])) echo '<div class="text-danger">⚠ Chưa có người giữ chức vụ</div>';
        else                           echo '<div class="text-muted">' . e($s['people'] ? implode(', ', $s['people']) : '—') . '</div>';
        echo '<span class="badge bg-' . ($s['action_type'] === 'NOTIFY' ? 'info text-dark' : 'primary') . '">' . ($s['action_type'] === 'NOTIFY' ? 'Nhận thông tin' : 'Duyệt') . '</span></div>';
    }
    echo '</div><div class="form-text">Quy trình: ' . e($flow['workflow']['name']) . '</div></div>';
}
