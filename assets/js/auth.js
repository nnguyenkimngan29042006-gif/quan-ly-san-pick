(() => {
    'use strict';
    const field = document.getElementById('password');
    const toggle = document.querySelector('.auth-password-toggle');
    if (!field || !toggle) return;

    const eyeOpen = '<svg class="eye-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
    const eyeClosed = '<svg class="eye-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 3 18 18M10.6 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3.1 3.8M6.2 6.3C3.5 8.1 2 12 2 12s3.6 7 10 7c1.2 0 2.3-.2 3.3-.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

    const update = (visible) => {
        field.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(visible));
        toggle.setAttribute('aria-label', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        toggle.setAttribute('title', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        toggle.innerHTML = visible ? eyeClosed : eyeOpen;
    };

    toggle.hidden = false;
    update(false);
    toggle.addEventListener('click', () => update(field.type === 'password'));
})();
