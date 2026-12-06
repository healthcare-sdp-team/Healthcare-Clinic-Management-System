// My Profile: pencil buttons open/close the matching edit form (keyboard accessible).
document.addEventListener('DOMContentLoaded', () => {
    const buttons = document.querySelectorAll('[data-ap-edit]');
    const formOf = (button) => document.getElementById(button.getAttribute('aria-controls'));
    const close = (button) => {
        const form = formOf(button);
        if (form) form.hidden = true;
        button.setAttribute('aria-expanded', 'false');
    };
    const open = (button) => {
        document.querySelectorAll('[data-ap-edit][aria-expanded="true"]').forEach(close);
        const form = formOf(button);
        if (!form) return;
        const panel = form.closest('[role="tabpanel"]');
        if (panel && panel.hidden) document.querySelector('[data-doctor-tab="' + panel.id + '"]')?.click();
        form.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        form.querySelector('input:not([type=hidden]), textarea')?.focus();
    };
    buttons.forEach((button) => button.addEventListener('click', () => (button.getAttribute('aria-expanded') === 'true' ? close(button) : open(button))));
    document.querySelectorAll('[data-ap-cancel]').forEach((cancel) => cancel.addEventListener('click', () => {
        const button = document.querySelector('[aria-controls="' + cancel.dataset.apCancel + '"]');
        if (button) { close(button); button.focus(); }
    }));
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const button = document.querySelector('[data-ap-edit][aria-expanded="true"]');
        if (button) { close(button); button.focus(); }
    });
    document.querySelectorAll('form[data-ap-form]').forEach((form) => form.addEventListener('submit', () => {
        form.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; });
    }));
    const target = new URLSearchParams(window.location.search).get('edit');
    if (target) {
        const button = Array.from(buttons).find((b) => b.dataset.apEdit === target);
        if (button) window.setTimeout(() => open(button), 0);
    }
});