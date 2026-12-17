/**
 * Helper AJAX dùng chung — tự gắn CSRF token & header X-Requested-With
 *   apiGet('api/chat.php', { action: 'poll', room_id: 1 })
 *   apiPost('api/mark_complete.php', { lesson_id: 5 })   // hoặc truyền FormData
 */
async function apiRequest(method, path, data) {
    let url = APP.baseUrl + '/' + path.replace(/^\//, '');
    const opts = {
        method,
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': APP.csrf },
        credentials: 'same-origin',
    };
    if (method === 'GET' && data) {
        url += (url.includes('?') ? '&' : '?') + new URLSearchParams(data);
    } else if (data) {
        if (data instanceof FormData) {
            opts.body = data;
        } else {
            const fd = new FormData();
            Object.entries(data).forEach(([k, v]) => Array.isArray(v) ? v.forEach(x => fd.append(k + '[]', x)) : fd.append(k, v));
            opts.body = fd;
        }
    }
    try {
        const res = await fetch(url, opts);
        return await res.json();
    } catch (e) {
        return { ok: false, error: 'Lỗi kết nối máy chủ.' };
    }
}
const apiGet  = (path, data) => apiRequest('GET', path, data);
const apiPost = (path, data) => apiRequest('POST', path, data);

/** Escape text trước khi chèn vào HTML (chống XSS phía client) */
function escapeHtml(str) {
    // Phải escape cả " ' ` vì giá trị này còn được chèn vào THUỘC TÍNH HTML (href="...", data-...="...").
    // (cách cũ dùng textContent->innerHTML KHÔNG escape dấu nháy => XSS)
    return String(str ?? '').replace(/[&<>"'`]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;', '`': '&#96;' }[c]));
}

/** Đổi nền giao diện (lưu trong trình duyệt) */
document.addEventListener('click', e => {
    const b = e.target.closest('[data-bg-set]');
    if (!b) return;
    const v = b.dataset.bgSet;
    try { localStorage.setItem('bg', v); } catch (_) {}
    document.documentElement.dataset.bg = v;
    document.documentElement.dataset.bsTheme = v === 'dark' ? 'dark' : 'light';
});

/** Popup thông báo nhỏ góc trên phải. `html` phải được escape sẵn; `href` (tùy chọn) để bấm vào. */
function appToast(html, href) {
    let box = document.getElementById('toastBox');
    if (!box) {
        box = document.createElement('div');
        box.id = 'toastBox'; box.className = 'toast-container position-fixed top-0 end-0 p-3 mt-5'; box.style.zIndex = 2100;
        document.body.appendChild(box);
    }
    const el = document.createElement('div');
    el.className = 'toast align-items-center border-0 shadow'; el.setAttribute('role', 'alert');
    el.innerHTML = `<div class="d-flex"><div class="toast-body">${href ? `<a href="${escapeHtml(href)}" class="text-decoration-none text-body">${html}</a>` : html}</div>
                    <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
    box.appendChild(el);
    el.addEventListener('hidden.bs.toast', () => el.remove());
    new bootstrap.Toast(el, { delay: 8000 }).show();
}
