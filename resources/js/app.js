import './bootstrap.js';
import './theme.js';
import '../assets/vendor/libs/jquery/jquery.js';
import '../assets/vendor/libs/popper/popper.js';
import '../assets/vendor/js/bootstrap.js';
import '../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js';
import '../assets/vendor/js/helpers.js';
import '../assets/vendor/js/menu.js';
import '../assets/js/main.js';

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-password-toggle]');
    if (toggle) {
        const input = document.getElementById(toggle.dataset.passwordToggle);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
        const icon = toggle.querySelector('i');
        icon?.classList.toggle('bx-show', !show);
        icon?.classList.toggle('bx-hide', show);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelector('.is-invalid')?.focus({ preventScroll: false });
});
