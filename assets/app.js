import './bootstrap.js';

if (window.Turbo) {
    window.Turbo.setProgressBarDelay(120);
}

const initPageChrome = () => {
    document.documentElement.classList.add('app-ready');
};

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('.reply-toggle, .report-toggle');

    if (!toggle) {
        return;
    }

    const form = toggle.nextElementSibling;

    if (form) {
        form.classList.toggle('hidden');
    }
});

document.addEventListener('DOMContentLoaded', initPageChrome);
document.addEventListener('turbo:load', initPageChrome);
initPageChrome();
