/** Chuông thông báo: danh sách thả xuống + số chưa đọc cập nhật mỗi 30 giây + popup khi có thông báo mới */
(function () {
    const badge = document.getElementById('bellBadge'), list = document.getElementById('bellList');
    if (!badge) return;
    let last = parseInt(badge.dataset.count || '0', 10);

    const setBadge = n => { badge.textContent = n > 99 ? '99+' : n; badge.classList.toggle('d-none', !n); };
    const item = n => `
        <a href="${escapeHtml(n.href)}" class="d-flex gap-2 px-3 py-2 border-bottom text-decoration-none text-body ${n.is_read ? '' : 'bg-primary-subtle'}">
            <i class="bi ${n.icon} ${n.color} fs-5"></i>
            <div class="flex-grow-1 small"><div class="${n.is_read ? '' : 'fw-semibold'}">${escapeHtml(n.title)}</div><div class="text-muted">${escapeHtml(n.time)}</div></div>
        </a>`;

    async function loadList() {
        const r = await apiGet('api/notifications.php', { action: 'list' });
        if (!r.ok) return null;
        list.innerHTML = r.items.map(item).join('') || '<div class="p-4 text-center text-muted small"><i class="bi bi-bell-slash fs-3 d-block mb-1"></i>Chưa có thông báo nào.</div>';
        setBadge(r.count); last = r.count;
        return r;
    }

    async function check() {
        const r = await apiGet('api/notifications.php', { action: 'count' });
        if (r.ok) {
            if (r.count > last) {                                   // có thông báo mới -> popup
                const l = await apiGet('api/notifications.php', { action: 'list' });
                const n = l.ok && l.items.find(x => !x.is_read);
                if (n) appToast(`<i class="bi ${n.icon} ${n.color}"></i> ${escapeHtml(n.title)}`, n.href);
            }
            last = r.count; setBadge(r.count);
        }
        setTimeout(check, document.hidden ? 120000 : 30000);
    }

    document.getElementById('bellDropdown').addEventListener('show.bs.dropdown', loadList);
    document.getElementById('bellReadAll').addEventListener('click', async () => {
        await apiPost('api/notifications.php', { action: 'read_all' });
        loadList();
    });
    setTimeout(check, 15000);
})();
