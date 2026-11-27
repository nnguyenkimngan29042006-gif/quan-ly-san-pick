(() => {
  'use strict';
  const form = document.querySelector('.auth-register-form');
  if (!form) return;

  const fields = {
    fullName: document.getElementById('full_name'),
    email: document.getElementById('email'),
    phone: document.getElementById('phone'),
    username: document.getElementById('username'),
    password: document.getElementById('password'),
    confirmation: document.getElementById('password_confirmation')
  };
  const interacted = new Set();
  const phonePattern = /^(09|08|03|07|05)[0-9]{8}$/;
  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  function errorFor(key) {
    const el = fields[key];
    if (!el) return '';
    const value = el.value;
    switch (key) {
      case 'fullName':
        return !value.trim() ? 'Vui lòng nhập họ và tên.' : '';
      case 'email':
        return !value.trim() ? 'Vui lòng nhập email.' :
          !emailPattern.test(value.trim()) ? 'Email không đúng định dạng.' : '';
      case 'phone':
        return !value.trim() ? 'Vui lòng nhập số điện thoại.' :
          !phonePattern.test(value.trim()) ? 'Số điện thoại không hợp lệ. Vui lòng nhập đúng 10 chữ số và bắt đầu bằng 09, 08, 03, 07 hoặc 05.' : '';
      case 'username':
        return !value.trim() ? 'Vui lòng nhập Username.' :
          !/^[A-Za-z0-9._-]{3,60}$/.test(value.trim()) ? 'Username gồm 3–60 ký tự: chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.' : '';
      case 'password':
        return !value ? 'Vui lòng nhập mật khẩu.' :
          value.length < 6 || value.length > 20 ? 'Mật khẩu phải có độ dài từ 6 đến 20 ký tự.' : '';
      case 'confirmation':
        return !value ? 'Vui lòng xác nhận mật khẩu.' :
          value !== fields.password.value ? 'Mật khẩu không khớp!' : '';
      default: return '';
    }
  }

  function render(key, force = false) {
    const input = fields[key];
    if (!input) return true;
    const field = input.closest('.auth-field');
    if (!field) return true;

    let message = field.querySelector('.auth-inline-error');
    if (!message) {
      message = document.createElement('div');
      message.className = 'auth-inline-error';
      message.setAttribute('role', 'alert');
      message.setAttribute('aria-live', 'polite');
      field.appendChild(message);
    }
    const error = errorFor(key);
    const shouldShow = Boolean(error) && (force || interacted.has(key));
    message.textContent = shouldShow ? error : '';
    message.hidden = !shouldShow;
    input.classList.toggle('is-invalid', shouldShow);
    input.classList.toggle('is-valid', !error && interacted.has(key) && input.value.length > 0);
    input.setCustomValidity(error);
    return !error;
  }

  Object.entries(fields).forEach(([key, input]) => {
    if (!input) return;
    // Handle typing, paste, browser autofill/change, and leaving a field.
    ['input', 'change', 'keyup', 'paste'].forEach(type => {
      input.addEventListener(type, () => {
        interacted.add(key);
        render(key);
        if (key === 'password' && interacted.has('confirmation')) render('confirmation');
      });
    });
    ['blur', 'focusout'].forEach(type => {
      input.addEventListener(type, () => {
        interacted.add(key);
        render(key);
      });
    });
  });

  form.addEventListener('submit', event => {
    let ok = true;
    Object.keys(fields).forEach(key => {
      interacted.add(key);
      if (!render(key, true)) ok = false;
    });
    if (!ok) {
      event.preventDefault();
      form.querySelector('.is-invalid')?.focus();
    }
  });
})();