(() => {
    'use strict';
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const storageKey = 'picklehub.campaign.motion';
    let preference = null;
    try {
        const saved = localStorage.getItem(storageKey);
        if (saved === 'on' || saved === 'off') preference = saved;
    } catch { /* Motion controls also work when browser storage is unavailable. */ }

    document.querySelectorAll('[data-sports-campaign]').forEach(banner => {
        const card = banner.querySelector('[data-sports-tilt]');
        const button = banner.querySelector('[data-motion-toggle]');
        const label = banner.querySelector('[data-motion-label]');
        const status = banner.querySelector('[data-motion-status]');
        if (!card || !button || !label) return;
        let enabled = preference === 'on' || (preference === null && !reduced.matches);
        let frame = 0;

        function resetPointer() {
            if (frame) cancelAnimationFrame(frame);
            frame = 0;
            card.style.removeProperty('--tilt-x');
            card.style.removeProperty('--tilt-y');
            banner.style.removeProperty('--glow-x');
            banner.style.removeProperty('--glow-y');
        }

        function update() {
            banner.classList.toggle('is-motion-enabled', enabled);
            banner.classList.toggle('is-motion-paused', !enabled);
            button.setAttribute('aria-pressed', String(enabled));
            button.setAttribute('aria-label', (enabled ? 'Tắt' : 'Bật') + ' hiệu ứng chuyển động 3D');
            label.textContent = enabled ? 'Tắt hiệu ứng' : 'Bật hiệu ứng';
            if (status) status.textContent = enabled ? 'Chuyển động 3D đang bật' : 'Hiệu ứng đang tắt';
            if (!enabled) resetPointer();
        }

        button.addEventListener('click', () => {
            enabled = !enabled;
            preference = enabled ? 'on' : 'off';
            try { localStorage.setItem(storageKey, preference); } catch { /* Keep the choice for this page if storage is blocked. */ }
            update();
        });
        banner.addEventListener('pointermove', event => {
            if (!enabled || event.pointerType !== 'mouse') return;
            if (frame) cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                frame = 0;
                const bounds = banner.getBoundingClientRect();
                const x = Math.max(0, Math.min(1, (event.clientX - bounds.left) / bounds.width));
                const y = Math.max(0, Math.min(1, (event.clientY - bounds.top) / bounds.height));
                card.style.setProperty('--tilt-x', ((y - .5) * -16).toFixed(2) + 'deg');
                card.style.setProperty('--tilt-y', ((x - .5) * 22).toFixed(2) + 'deg');
                banner.style.setProperty('--glow-x', (x * 100).toFixed(1) + '%');
                banner.style.setProperty('--glow-y', (y * 100).toFixed(1) + '%');
            });
        });
        banner.addEventListener('pointerleave', resetPointer);
        reduced.addEventListener('change', () => {
            if (preference === null) {
                enabled = !reduced.matches;
                update();
            }
        });
        update();
    });
})();
