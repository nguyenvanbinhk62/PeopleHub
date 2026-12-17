/** Biểu tượng chat nổi góc dưới bên trái: hiện tổng số tin chưa đọc, bấm để vào chat */
(function () {
    const fab = document.getElementById('chatFab'), badge = document.getElementById('chatFabBadge');
    if (!fab) return;
    async function check() {
        try {
            const r = await apiGet('learn/api/chat.php', { action: 'unread' });
            if (r && r.ok) {
                badge.textContent = r.total > 99 ? '99+' : r.total;
                badge.classList.toggle('d-none', !r.total);
                fab.classList.toggle('has-unread', r.total > 0);
                fab.href = APP.baseUrl + '/learn/chat/index.php' + (r.total && r.room_id ? '?room_id=' + r.room_id : '');
            }
        } catch (e) {}
        setTimeout(check, document.hidden ? 20000 : 5000);
    }
    check();
})();
