(() => {
    'use strict';
    const panel = document.querySelector('[data-booking-watch]');
    if (!panel) return;
    const deadline = Number(panel.dataset.deadline);
    let serverNow = Number(panel.dataset.serverNow);
    let syncedAt = performance.now();
    let submitting = false;
    let polling = false;
    const clock = panel.querySelector('[data-hold-clock]');
    document.querySelectorAll('form[method="post"]').forEach(form => {
        form.addEventListener('submit', () => { submitting = true; });
    });
    async function sync() {
        if (polling || submitting) return;
        polling = true;
        try {
            const response = await fetch('booking_state.php?id=' + encodeURIComponent(panel.dataset.bookingId), { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) return;
            const state = await response.json();
            if (submitting) return;
            serverNow = Number(state.server_now);
            syncedAt = performance.now();
            if (state.status !== panel.dataset.bookingStatus || Number(state.deadline || 0) !== deadline) {
                window.location.replace(panel.dataset.reloadUrl);
            }
        } catch (_) { /* Keep the server-side deadline; retry on the next poll. */ }
        finally { polling = false; }
    }
    function tick() {
        if (!clock || !deadline || submitting) return;
        const remaining = Math.max(0, Math.ceil(deadline - serverNow - (performance.now() - syncedAt) / 1000));
        clock.textContent = String(Math.floor(remaining / 60)).padStart(2, '0') + ':' + String(remaining % 60).padStart(2, '0');
        if (remaining === 0) {
            document.querySelectorAll('[data-hold-payment-ui]').forEach(el => { el.hidden = true; });
            panel.querySelector('[data-hold-message]').textContent = 'Thời hạn giữ sân đã hết. Đang kiểm tra trạng thái; vui lòng chưa chuyển tiền.';
        }
    }
    tick();
    setInterval(tick, 1000);
    setInterval(() => { if (!document.hidden) sync(); }, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) sync(); });
    sync();
})();
