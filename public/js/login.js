(function () {
    'use strict';

    const input  = document.getElementById('password');
    const toggle = document.getElementById('togglePassword');
    if (!input || !toggle) return;

    toggle.addEventListener('click', function () {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        toggle.querySelector('img').hidden = show;
        toggle.querySelector('i').hidden = !show;
        input.focus();
    });
})();
