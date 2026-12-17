/**
 * CHAT CLIENT — AJAX Polling
 *
 * Cách hoạt động:
 *   1. Mỗi CHAT_POLL_INTERVAL ms gọi api/chat.php?action=poll&room_id=X&after_id=Y
 *   2. Server trả về các tin có id > Y (tin mới) + danh sách phòng kèm số tin chưa đọc
 *   3. Client nối tin mới vào khung chat, cập nhật lastId = id tin cuối
 *   4. Gửi tin = POST action=send, rồi poll ngay để thấy tin của mình
 *   Tab bị ẩn -> poll chậm lại (10s) để giảm tải server.
 */
(function () {
    const app = document.querySelector('.chat-app');
    if (!app) return;

    const BASE_INTERVAL = parseInt(app.dataset.interval, 10) || 2000;
    const els = {
        rooms: document.getElementById('roomList'),
        messages: document.getElementById('messages'),
        title: document.getElementById('roomTitle'),
        form: document.getElementById('sendForm'),
        input: document.getElementById('msgInput'),
        file: document.getElementById('fileInput'),
        fileName: document.getElementById('fileName'),
        search: document.getElementById('userSearch'),
        results: document.getElementById('userResults'),
        tools: document.getElementById('roomTools'),
    };

    let activeRoom = parseInt(app.dataset.room, 10) || 0;
    let lastId = 0;
    let busy = false;            // tránh 2 request poll chồng nhau
    let timer = null;
    let roomsCache = [];

    /* ---------- Polling ---------- */
    async function poll() {
        if (busy) return;
        busy = true;
        const roomAtRequest = activeRoom;
        const res = await apiGet('learn/api/chat.php', { action: 'poll', room_id: activeRoom, after_id: lastId, visible: document.hidden ? 0 : 1 });
        busy = false;
        if (!res.ok) return;
        if (roomAtRequest === activeRoom) {                               // bỏ kết quả nếu đã đổi phòng
            appendMessages(res.messages);
            renderSeen(res.seen || []);
            renderCall(res.call);
        }
        renderRooms(res.rooms);
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(async () => { await poll(); schedule(); }, document.hidden ? 10000 : BASE_INTERVAL);
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden) { poll(); schedule(); } });

    // Nhận vào chuỗi ĐÃ escapeHtml. Chỉ tạo link http(s); rel="noopener noreferrer nofollow" để trang đích không điều khiển được tab này.
    const linkify = s => s.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer nofollow">$1</a>');

    /* ---------- Hiển thị ---------- */
    function renderRooms(rooms) {
        roomsCache = rooms;
        els.rooms.innerHTML = rooms.map(r => `
            <a href="#" class="list-group-item list-group-item-action ${r.id === activeRoom ? 'active' : ''}" data-room="${r.id}">
                <div class="d-flex justify-content-between">
                    <span class="fw-semibold text-truncate">
                        <i class="bi ${r.type === 'private' ? 'bi-person' : r.type === 'course' ? 'bi-mortarboard' : 'bi-people'}"></i>
                        ${escapeHtml(r.name)} ${r.online ? '<span class="online-dot"></span>' : ''}
                    </span>
                    ${r.unread && r.id !== activeRoom ? `<span class="badge bg-danger rounded-pill">${r.unread}</span>` : ''}
                </div>
                <small class="text-truncate d-block ${r.id === activeRoom ? '' : 'text-muted'}">${escapeHtml(r.last_message || 'Chưa có tin nhắn')}</small>
            </a>`).join('') || '<div class="p-3 text-muted small">Chưa có cuộc trò chuyện nào.</div>';

        const current = rooms.find(r => r.id === activeRoom);
        if (current) els.title.innerHTML = escapeHtml(current.name) + (current.online ? ' <small class="text-success">● online</small>' : '');
    }

    function appendMessages(list) {
        if (!list.length) return;
        const nearBottom = els.messages.scrollHeight - els.messages.scrollTop - els.messages.clientHeight < 80;
        list.forEach(m => {
            if (m.id <= lastId) return;                       // chống trùng
            const fname = m.file_name || (m.file_url || '').split('/').pop();
            const file = m.file_url
                ? (/\.(jpe?g|png|gif|webp)$/i.test(m.file_url)
                    ? `<a href="${escapeHtml(m.file_url)}" target="_blank"><img src="${escapeHtml(m.file_url)}" class="chat-img"></a><div class="small chat-file mt-1"><i class="bi bi-image"></i> ${escapeHtml(fname)}</div>`
                    : `<a href="${escapeHtml(m.file_url)}" target="_blank" download="${escapeHtml(fname)}" class="chat-file"><i class="bi bi-file-earmark-arrow-down"></i> ${escapeHtml(fname)}</a>`)
                : '';
            els.messages.insertAdjacentHTML('beforeend', `
                <div class="msg ${m.is_mine ? 'mine' : ''}" data-id="${m.id}">
                    ${m.is_mine ? '' : `<div class="msg-author">${escapeHtml(m.full_name)}</div>`}
                    <div class="msg-bubble">${m.message ? linkify(escapeHtml(m.message)).replace(/\n/g, '<br>') : ''}${file}</div>
                    <div class="msg-time">${escapeHtml(m.time)}</div><div class="msg-seen"></div>
                </div>`);
            lastId = m.id;
        });
        if (nearBottom || list.some(m => m.is_mine)) els.messages.scrollTop = els.messages.scrollHeight;
    }

    function openRoom(id) {
        activeRoom = id;
        lastId = 0;
        busy = false;                                     // request cũ (phòng khác) sẽ bị bỏ qua
        els.messages.innerHTML = '';
        els.form.hidden = false;
        els.tools.hidden = false;
        closeSearch();
        renderCall(null);
        els.input.focus();
        history.replaceState(null, '', '?room_id=' + id);
        renderRooms(roomsCache);
        poll();
    }

    /* ---------- Sự kiện ---------- */
    els.rooms.addEventListener('click', e => {
        const a = e.target.closest('[data-room]');
        if (a) { e.preventDefault(); openRoom(parseInt(a.dataset.room, 10)); }
    });

    els.form.addEventListener('submit', async e => {
        e.preventDefault();
        const text = els.input.value.trim();
        if (!text && !els.file.files.length) return;
        const fd = new FormData(els.form);
        fd.append('action', 'send');
        fd.append('room_id', activeRoom);
        els.input.value = '';
        const res = await apiPost('learn/api/chat.php', fd);
        if (!res.ok) { alert(res.error); els.input.value = text; return; }
        els.file.value = ''; els.fileName.textContent = '';
        poll();                                               // lấy ngay tin vừa gửi
    });

    els.file.addEventListener('change', () => {
        els.fileName.textContent = els.file.files.length ? '📎 ' + els.file.files[0].name : '';
    });

    // Tìm người để chat 1-1
    let searchTimer;
    els.search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const q = els.search.value.trim();
        if (!q) { els.results.innerHTML = ''; return; }
        searchTimer = setTimeout(async () => {
            const res = await apiGet('learn/api/chat.php', { action: 'users', q });
            els.results.innerHTML = (res.users || []).map(u => `
                <a href="#" class="list-group-item list-group-item-action list-group-item-light" data-user="${u.id}">
                    <i class="bi bi-chat-left-text"></i> ${escapeHtml(u.full_name)} <small class="text-muted">${escapeHtml(u.role_label)}</small>
                    ${u.online ? '<span class="online-dot"></span>' : ''}
                </a>`).join('') || '<div class="p-2 small text-muted">Không tìm thấy.</div>';
        }, 300);
    });
    els.results.addEventListener('click', async e => {
        const a = e.target.closest('[data-user]');
        if (!a) return;
        e.preventDefault();
        const res = await apiPost('learn/api/chat.php', { action: 'private', user_id: a.dataset.user });
        if (res.ok) { els.search.value = ''; els.results.innerHTML = ''; openRoom(res.room_id); }
        else alert(res.error);
    });

    // Tạo nhóm
    const groupForm = document.getElementById('groupForm');
    const groupUsers = document.getElementById('groupUsers');
    document.getElementById('groupSearch').addEventListener('input', async e => {
        const res = await apiGet('learn/api/chat.php', { action: 'users', q: e.target.value.trim() });
        const checked = new Set([...groupUsers.querySelectorAll('input:checked')].map(i => i.value));
        groupUsers.innerHTML = (res.users || []).map(u => `
            <label class="list-group-item"><input type="checkbox" class="form-check-input me-2" name="members[]" value="${u.id}" ${checked.has(String(u.id)) ? 'checked' : ''}>
            ${escapeHtml(u.full_name)} <small class="text-muted">${escapeHtml(u.role_label)}</small></label>`).join('');
    });
    groupForm.addEventListener('submit', async e => {
        e.preventDefault();
        const fd = new FormData(groupForm);
        fd.append('action', 'group');
        const res = await apiPost('learn/api/chat.php', fd);
        if (!res.ok) return alert(res.error);
        bootstrap.Modal.getInstance(document.getElementById('groupModal')).hide();
        groupForm.reset(); groupUsers.innerHTML = '';
        openRoom(res.room_id);
    });

    /* ---------- Tìm kiếm trong chat ---------- */
    const sPanel = document.getElementById('searchPanel'), sInput = document.getElementById('searchInput');
    const sList = document.getElementById('searchList'), sAll = document.getElementById('searchAll');
    let sTimer;
    function closeSearch() { sPanel.hidden = true; sInput.value = ''; sList.innerHTML = ''; }
    function highlight(text, kw) {
        const re = new RegExp(escapeHtml(kw).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
        return escapeHtml(text).replace(re, x => `<mark>${x}</mark>`);
    }
    async function doSearch() {
        const kw = sInput.value.trim();
        if (kw.length < 2) { sPanel.hidden = true; return; }
        sPanel.hidden = false;
        const res = await apiGet('learn/api/chat.php', { action: 'search', q: kw, room_id: sAll.checked ? 0 : activeRoom });
        const list = res.results || [];
        sList.innerHTML = list.map(r => `
            <a href="#" class="list-group-item list-group-item-action" data-sroom="${r.room_id}">
                <div class="d-flex justify-content-between small text-muted">
                    <span>${escapeHtml(r.full_name)}${sAll.checked ? ' · ' + escapeHtml(r.room_name || 'Nhóm') : ''}</span><span>${escapeHtml(r.time)}</span>
                </div>
                <div>${r.message ? highlight(r.message, kw) : ''}${r.file_name ? `<div class="small"><i class="bi bi-paperclip"></i> ${highlight(r.file_name, kw)}</div>` : ''}</div>
            </a>`).join('') || '<div class="text-muted small p-2">Không tìm thấy kết quả.</div>';
    }
    sInput.addEventListener('input', () => { clearTimeout(sTimer); sTimer = setTimeout(doSearch, 350); });
    sInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); doSearch(); } });
    document.getElementById('searchBtn').addEventListener('click', doSearch);
    sAll.addEventListener('change', doSearch);
    document.getElementById('searchClose').addEventListener('click', closeSearch);
    sList.addEventListener('click', e => {
        const a = e.target.closest('[data-sroom]');
        if (!a) return;
        e.preventDefault();
        const id = parseInt(a.dataset.sroom, 10);
        if (id !== activeRoom) openRoom(id); else closeSearch();
    });

    /* ---------- Gọi thoại / video (WebRTC — xem call.js) ---------- */
    els.tools.addEventListener('click', e => {
        const b = e.target.closest('[data-call]');
        if (b && activeRoom) window.startCall(activeRoom, b.dataset.call);
    });
    const banner = document.getElementById('callBanner'), bannerText = document.getElementById('callBannerText');
    function renderCall(c) {
        const show = !!c && !(window.inCall && window.inCall());
        banner.classList.toggle('d-none', !show); banner.classList.toggle('d-flex', show);
        if (show) { banner.dataset.mode = c.mode; bannerText.textContent = `Cuộc ${c.mode === 'audio' ? 'gọi thoại' : 'họp video'} đang diễn ra — ${c.names.join(', ')}`; }
    }
    document.getElementById('callJoin').addEventListener('click', () => window.startCall(activeRoom, banner.dataset.mode || 'video'));

    /* ---------- "Đã xem": mỗi người hiện dưới tin cuối cùng của mình mà họ đã đọc ---------- */
    function renderSeen(seen) {
        const mine = [...els.messages.querySelectorAll('.msg.mine')];
        mine.forEach(el => { el.querySelector('.msg-seen').innerHTML = ''; });
        const by = {};
        seen.forEach(s => {
            let tgt = null;
            mine.forEach(el => { if (parseInt(el.dataset.id, 10) <= s.last_read_id) tgt = el; });
            if (tgt) (by[tgt.dataset.id] = by[tgt.dataset.id] || []).push(s.full_name);
        });
        const isPrivate = (roomsCache.find(r => r.id === activeRoom) || {}).type === 'private';
        mine.forEach(el => {
            const n = by[el.dataset.id]; if (!n) return;
            const names = n.length > 4 ? n.slice(0, 4).join(', ') + ' +' + (n.length - 4) : n.join(', ');
            el.querySelector('.msg-seen').innerHTML = `<i class="bi bi-check2-all text-primary"></i> Đã xem${isPrivate ? '' : ': ' + escapeHtml(names)}`;
            el.querySelector('.msg-seen').title = n.join(', ');
        });
    }

    // Khởi động
    if (activeRoom) openRoom(activeRoom); else poll();
    schedule();
})();
