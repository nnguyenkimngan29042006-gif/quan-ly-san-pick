(() => {
    'use strict';

    const table = document.getElementById('courtTimeline');
    const scroll = document.getElementById('timelineScroll');
    const title = document.getElementById('timelineSelectionTitle');
    const detail = document.getElementById('timelineSelectionDetail');
    const price = document.getElementById('timelineSelectionPrice');
    const discountDetail = document.getElementById('timelineSelectionDiscount');
    const continueLink = document.getElementById('timelineContinue');
    if (!table || !scroll || !title || !detail || !price || !continueLink) return;

    const date = table.dataset.date;
    const firstMinute = Number(table.dataset.gridStart);
    const action = table.dataset.action;
    const readOnly = table.dataset.readOnly === '1';
    const discountPercent = Number(table.dataset.discountPercent || 0);
    const membershipLabel = table.dataset.membershipLabel || 'Khách thường';
    const money = value => new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
    let selection = null;

    const clock = minutes =>
        String(Math.floor(minutes / 60)).padStart(2, '0') + ':' +
        String(minutes % 60).padStart(2, '0');

    const dateTime = minutes => {
        const [year, month, day] = date.split('-').map(Number);
        const boundary = new Date(Date.UTC(year, month - 1, day, 0, minutes));
        return boundary.toISOString().slice(0, 16);
    };

    const available = (row, start, end) => {
        for (let index = start; index < end; index++) {
            if (!row.querySelector('.timeline-slot[data-slot-index="' + index + '"]')) return false;
        }
        return true;
    };

    function clearHighlight() {
        table.querySelectorAll('.timeline-slot.is-selected').forEach(button => {
            button.classList.remove('is-selected');
            button.setAttribute('aria-pressed', 'false');
        });
    }

    function disableContinue() {
        continueLink.removeAttribute('href');
        continueLink.classList.add('disabled');
        continueLink.setAttribute('aria-disabled', 'true');
        continueLink.setAttribute('tabindex', '-1');
    }

    function render() {
        clearHighlight();
        if (discountDetail) discountDetail.textContent = '';
        if (!selection) {
            title.textContent = 'Chạm vào ô trống trên bảng';
            detail.textContent = 'Mỗi ô là 30 phút. Chạm để chọn, chạm lại để bỏ; có thể đặt từ 1 ô hoặc nhiều ô liền nhau.';
            price.textContent = '—';
            disableContinue();
            return;
        }

        const { row, indices } = selection;
        const selected = Array.from(indices).sort((a, b) => a - b);
        for (const index of selected) {
            const button = row.querySelector('.timeline-slot[data-slot-index="' + index + '"]');
            if (button) {
                button.classList.add('is-selected');
                button.setAttribute('aria-pressed', 'true');
            }
        }

        const start = selected[0];
        const end = selected[selected.length - 1] + 1;
        const courtName = row.dataset.courtName;
        if (selected.length !== end - start || !available(row, start, end)) {
            title.textContent = courtName + ' · ' + selected.length + ' ô đang chọn';
            detail.textContent = 'Các ô đang chọn chưa liền nhau. Chọn thêm ô trống ở giữa hoặc bỏ bớt ô để có một khoảng giờ liên tục.';
            price.textContent = '—';
            disableContinue();
            return;
        }

        const startMinutes = firstMinute + start * 30;
        const endMinutes = firstMinute + end * 30;
        const duration = selected.length / 2;
        title.textContent = courtName + ' · ' + clock(startMinutes) + '–' + clock(endMinutes);
        detail.textContent = new Intl.NumberFormat('vi-VN', {
            maximumFractionDigits: 1
        }).format(duration) + ' giờ · ' + date.split('-').reverse().join('/');
        const hourlyRate = Number(row.dataset.rate);
        if (Number.isFinite(hourlyRate)) {
            const subtotal = Math.round(hourlyRate * duration);
            const discount = Math.round(subtotal * discountPercent / 100);
            price.textContent = money(subtotal - discount);
            if (discountDetail) {
                discountDetail.textContent = discountPercent > 0
                    ? 'Giá gốc ' + money(subtotal) + ' · ' + membershipLabel + ' giảm ' + discountPercent + '%: −' + money(discount)
                    : 'Giá niêm yết. Ưu đãi thành viên được kiểm tra khi gửi yêu cầu đặt sân.';
            }
        } else {
            price.textContent = 'Giá tại bước xác nhận';
        }

        if (readOnly) {
            disableContinue();
            if (discountDetail) discountDetail.textContent = 'Nhân viên được xem lịch; quản trị viên xử lý đặt sân.';
            return;
        }

        const query = new URLSearchParams({
            court_id: row.dataset.courtId,
            date,
            start_at: dateTime(startMinutes),
            end_at: dateTime(endMinutes)
        });
        continueLink.href = action + '?' + query.toString();
        continueLink.classList.remove('disabled');
        continueLink.setAttribute('aria-disabled', 'false');
        continueLink.removeAttribute('tabindex');
    }

    table.addEventListener('click', event => {
        const target = event.target instanceof Element ? event.target : null;
        const button = target?.closest('.timeline-slot');
        if (!button || !table.contains(button) || button.disabled) return;
        const cell = button.closest('.timeline-cell--free');
        if (!cell) return;
        const row = cell.closest('tr[data-court-id]');
        const index = Number(button.dataset.slotIndex);
        if (!row || !Number.isInteger(index)) return;

        if (!selection || selection.row !== row) {
            selection = { row, indices: new Set([index]) };
        } else if (selection.indices.has(index)) {
            selection.indices.delete(index);
            if (selection.indices.size === 0) selection = null;
        } else {
            selection.indices.add(index);
        }
        render();
    });

    scroll.addEventListener('wheel', event => {
        if (event.shiftKey && scroll.scrollWidth > scroll.clientWidth) {
            event.preventDefault();
            scroll.scrollLeft += event.deltaY || event.deltaX;
        }
    }, { passive: false });

    const scrollToIndex = (index, smooth = false) => {
        if (scroll.scrollWidth <= scroll.clientWidth) return;
        const heading = table.querySelectorAll('.timeline-time-heading')[index];
        const courtHeading = table.querySelector('.timeline-court-heading');
        if (!heading) return;
        const tableLeft = table.getBoundingClientRect().left;
        const offset = heading.getBoundingClientRect().left - tableLeft;
        const courtWidth = courtHeading?.getBoundingClientRect().width || 74;
        scroll.scrollTo({
            left: Math.max(0, offset - courtWidth),
            behavior: smooth && !window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto'
        });
    };
    document.querySelectorAll('.timeline-jumps [data-jump-minute]').forEach(button => {
        button.addEventListener('click', () => {
            const targetMinute = Number(button.dataset.jumpMinute);
            const index = Math.max(0, Math.round((targetMinute - firstMinute) / 30));
            scrollToIndex(index, true);
        });
    });

    if (date === new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh' })) {
        const firstFreeIndex = Math.min(
            ...Array.from(table.querySelectorAll('.timeline-slot'), button => Number(button.dataset.slotIndex))
        );
        if (Number.isFinite(firstFreeIndex)) {
            scrollToIndex(firstFreeIndex);
        }
    }
    let refreshing = false;
    async function refreshSlots() {
        if (refreshing || document.hidden) return;
        refreshing = true;
        try {
            const query = new URLSearchParams(window.location.search);
            query.set('date', date);
            query.set('slots', '1');
            const response = await fetch('explore.php?' + query, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) return;
            const data = await response.json();
            if (typeof data.html !== 'string') return;
            const body = table.querySelector('tbody');
            const selectedCourt = selection?.row.dataset.courtId;
            const selectedIndices = selection ? [...selection.indices] : [];
            const focus = document.activeElement;
            const focusCourt = focus?.closest('tr[data-court-id]')?.dataset.courtId;
            const focusIndex = focus?.dataset?.slotIndex;
            body.innerHTML = data.html;
            selection = null;
            if (selectedCourt) {
                const row = Array.from(body.querySelectorAll('tr[data-court-id]')).find(r => r.dataset.courtId === selectedCourt);
                const valid = row ? selectedIndices.filter(index => available(row, index, index + 1)) : [];
                if (valid.length) selection = { row, indices: new Set(valid) };
            }
            if (focusCourt && focusIndex !== undefined) {
                const row = Array.from(body.querySelectorAll('tr[data-court-id]')).find(r => r.dataset.courtId === focusCourt);
                row?.querySelector('.timeline-slot[data-slot-index="' + Number(focusIndex) + '"]')?.focus({ preventScroll: true });
            }
            render();
        } catch (_) { /* Existing cells remain usable; the server checks again on booking. */ }
        finally { refreshing = false; }
    }
    setInterval(refreshSlots, 10000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshSlots(); });
})();
