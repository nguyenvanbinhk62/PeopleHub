/**
 * GỌI THOẠI / VIDEO bằng WebRTC (mesh: mỗi người nối trực tiếp với từng người còn lại — phù hợp nhóm nhỏ ≤ 5 người).
 * Tín hiệu (offer/answer/ice) gửi qua api/call.php bằng polling 1 giây.
 * Quy ước chống "đụng độ": người có user_id LỚN HƠN là bên tạo offer.
 */
(function () {
    const ov = document.getElementById('callOverlay');
    if (!ov) return;
    const grid = document.getElementById('callGrid'), info = document.getElementById('callInfo');
    const API = 'learn/api/call.php';
    let st = null;
    window.inCall = () => !!st;

    function addTile(id, name, local) {
        const d = document.createElement('div');
        d.className = 'call-tile'; d.id = 'tile' + id;
        d.innerHTML = `<video autoplay playsinline></video><span>${escapeHtml(name)}</span>`;
        grid.appendChild(d);
        const v = d.querySelector('video'); v.muted = !!local;
        return v;
    }
    const send = (s, to, type, payload) => apiPost(API, { action: 'signal', room_id: s.room, to_user: to, type, payload: JSON.stringify(payload) });

    function makePeer(s, uid, initiator) {
        const pc = new RTCPeerConnection({ iceServers: s.ice });
        const p = { pc, q: [], ready: false, video: addTile(uid, s.names[uid] || 'Người dùng ' + uid, false) };
        s.peers[uid] = p;
        s.stream.getTracks().forEach(t => pc.addTrack(t, s.stream));
        if (initiator && !s.stream.getVideoTracks().length) pc.addTransceiver('video', { direction: 'recvonly' });
        pc.ontrack = e => { if (p.video.srcObject !== e.streams[0]) p.video.srcObject = e.streams[0]; };
        pc.onnegotiationneeded = () => { if (p.ready) renegotiate(s, uid, p); };   // khi bật video giữa cuộc gọi
        pc.onicecandidate = e => { if (e.candidate) send(s, uid, 'ice', e.candidate); };
        if (s.sharing && initiator) { const sn = videoSender(pc); if (sn) sn.replaceTrack(s.sharing.track); }   // người mới vào giữa lúc đang chia sẻ
        if (initiator) pc.createOffer().then(o => pc.setLocalDescription(o)).then(() => send(s, uid, 'offer', pc.localDescription));
        return p;
    }
    function closePeer(s, uid) {
        const p = s.peers[uid]; if (!p) return;
        p.pc.close(); const t = document.getElementById('tile' + uid); if (t) t.remove();
        delete s.peers[uid];
    }
    async function renegotiate(s, uid, p) {
        try {
            const o = await p.pc.createOffer();
            if (p.pc.signalingState !== 'stable') return;
            await p.pc.setLocalDescription(o);
            send(s, uid, 'reneg', p.pc.localDescription);
        } catch (e) { console.warn(e); }
    }
    const flush = p => { p.q.forEach(c => p.pc.addIceCandidate(c).catch(() => {})); p.q = []; };

    async function handle(s, sig) {
        const u = sig.from_user, d = JSON.parse(sig.payload);
        if (sig.type === 'offer') {
            closePeer(s, u);
            const p = makePeer(s, u, false);
            await p.pc.setRemoteDescription(d); flush(p);
            const a = await p.pc.createAnswer(); await p.pc.setLocalDescription(a);
            send(s, u, 'answer', p.pc.localDescription);
            p.ready = true;
            if (s.sharing) { const sn = videoSender(p.pc); if (sn) sn.replaceTrack(s.sharing.track); }
        } else if (sig.type === 'reneg') {
            const p = s.peers[u]; if (!p) return;
            if (p.pc.signalingState !== 'stable') {              // 2 bên cùng đổi một lúc: bên user_id nhỏ nhường
                if (s.me > u) return;
                await p.pc.setLocalDescription({ type: 'rollback' });
            }
            await p.pc.setRemoteDescription(d);
            const a = await p.pc.createAnswer(); await p.pc.setLocalDescription(a);
            send(s, u, 'answer', p.pc.localDescription);
        } else if (sig.type === 'answer') {
            const p = s.peers[u];
            if (p && p.pc.signalingState === 'have-local-offer') { await p.pc.setRemoteDescription(d); flush(p); p.ready = true; }
        } else if (sig.type === 'ice') {
            const p = s.peers[u]; if (!p) return;
            if (p.pc.remoteDescription) p.pc.addIceCandidate(d).catch(() => {}); else p.q.push(d);
        }
    }

    async function tick() {
        const s = st; if (!s) return;
        const r = await apiGet(API, { action: 'poll', room_id: s.room, after_id: s.after });
        if (st !== s) return;
        if (r.ok) {
            const ids = new Set(r.members.map(m => m.id));
            r.members.forEach(m => {
                s.names[m.id] = m.full_name;
                if (m.id !== s.me && !s.peers[m.id] && s.me > m.id) makePeer(s, m.id, true);
            });
            for (const sig of r.signals) { s.after = Math.max(s.after, sig.id); try { await handle(s, sig); } catch (e) { console.warn(e); } }
            Object.keys(s.peers).forEach(id => { if (!ids.has(parseInt(id, 10))) closePeer(s, id); });
            info.textContent = 'Đang trong cuộc gọi · ' + (Object.keys(s.peers).length + 1) + ' người';
        }
        if (st === s) s.timer = setTimeout(tick, 1000);
    }

    window.startCall = async (room, mode) => {
        if (st) return;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('Trình duyệt chặn micro/camera. Hãy mở trang bằng https:// hoặc http://localhost (không dùng http://IP-máy).');
            return;
        }
        let stream;
        try { stream = await navigator.mediaDevices.getUserMedia({ audio: true, video: mode === 'video' }); }
        catch (e) { alert('Không mở được micro/camera: ' + e.message); return; }
        const r = await apiPost(API, { action: 'join', room_id: room, mode });
        if (!r.ok) { stream.getTracks().forEach(t => t.stop()); alert(r.error || 'Không vào được cuộc gọi.'); return; }
        st = { room, mode, stream, me: r.me, ice: r.ice, peers: {}, after: 0, names: {}, timer: null };
        addTile(0, 'Bạn', true).srcObject = stream;
        ['btnMic', 'btnCam'].forEach(id => { const b = document.getElementById(id); b.classList.add('btn-light'); b.classList.remove('btn-secondary'); });
        updateButtons();
        ov.classList.remove('d-none'); ov.classList.add('d-flex');
        tick();
    };

    async function leave() {
        const s = st; if (!s) return;
        if (s.sharing) s.sharing.track.stop();
        st = null; clearTimeout(s.timer);
        Object.keys(s.peers).forEach(id => closePeer(s, id));
        s.stream.getTracks().forEach(t => t.stop());
        grid.innerHTML = ''; ov.classList.add('d-none'); ov.classList.remove('d-flex');
        await apiPost(API, { action: 'leave', room_id: s.room });
    }
    /* ---------- Chuyển sang video & chia sẻ màn hình ---------- */
    const canShare = !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);
    function updateButtons() {
        const video = st && st.mode === 'video';
        document.getElementById('btnCam').classList.toggle('d-none', !video);
        document.getElementById('btnVideo').classList.toggle('d-none', !st || video);
        document.getElementById('btnShare').classList.toggle('d-none', !(video && canShare));
    }
    const videoSender = pc => { const t = pc.getTransceivers().find(x => x.receiver.track && x.receiver.track.kind === 'video'); return t ? t.sender : null; };
    const localVideo = () => document.querySelector('#tile0 video');

    async function enableVideo() {
        const s = st; if (!s || s.mode === 'video') return;
        let cam;
        try { cam = (await navigator.mediaDevices.getUserMedia({ video: true })).getVideoTracks()[0]; }
        catch (e) { alert('Không mở được camera: ' + e.message); return; }
        s.stream.addTrack(cam);
        Object.values(s.peers).forEach(p => p.pc.addTrack(cam, s.stream));   // kích hoạt đàm phán lại (onnegotiationneeded)
        s.mode = 'video';
        localVideo().srcObject = s.stream;
        updateButtons();
    }
    async function startShare() {
        const s = st; if (!s || s.sharing) return;
        let track;
        try { track = (await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false })).getVideoTracks()[0]; }
        catch (e) { return; }                                                  // người dùng bấm Hủy
        s.sharing = { track };
        for (const p of Object.values(s.peers)) { const snd = videoSender(p.pc); if (snd) await snd.replaceTrack(track); }
        localVideo().srcObject = new MediaStream([track]);
        const b = document.getElementById('btnShare');
        b.classList.replace('btn-light', 'btn-danger'); b.querySelector('span').textContent = 'Dừng chia sẻ';
        track.onended = stopShare;                                              // bấm "Stop sharing" của trình duyệt
    }
    async function stopShare() {
        const s = st; if (!s || !s.sharing) return;
        const { track } = s.sharing; s.sharing = null; track.onended = null; track.stop();
        const cam = s.stream.getVideoTracks()[0] || null;
        for (const p of Object.values(s.peers)) { const snd = videoSender(p.pc); if (snd) await snd.replaceTrack(cam); }
        localVideo().srcObject = s.stream;
        const b = document.getElementById('btnShare');
        b.classList.replace('btn-danger', 'btn-light'); b.querySelector('span').textContent = 'Chia sẻ màn hình';
    }
    document.getElementById('btnVideo').addEventListener('click', enableVideo);
    document.getElementById('btnShare').addEventListener('click', () => (st && st.sharing ? stopShare() : startShare()));

    const toggle = (kind, btn) => {
        if (!st) return;
        const tracks = kind === 'audio' ? st.stream.getAudioTracks() : st.stream.getVideoTracks();
        tracks.forEach(t => { t.enabled = !t.enabled; });
        btn.classList.toggle('btn-light', tracks[0] ? tracks[0].enabled : true);
        btn.classList.toggle('btn-secondary', tracks[0] ? !tracks[0].enabled : false);
    };
    document.getElementById('btnMic').addEventListener('click', e => toggle('audio', e.currentTarget));
    document.getElementById('btnCam').addEventListener('click', e => toggle('video', e.currentTarget));
    document.getElementById('btnHang').addEventListener('click', leave);
    window.addEventListener('pagehide', () => {
        if (!st) return;
        const fd = new FormData(); fd.append('action', 'leave'); fd.append('room_id', st.room);
        fetch(APP.baseUrl + '/' + API, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin',
            headers: { 'X-CSRF-Token': APP.csrf, 'X-Requested-With': 'XMLHttpRequest' } });
    });
})();
