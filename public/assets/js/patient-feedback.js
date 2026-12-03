(() => {
    'use strict';

    const ICONS = {
        success: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        error: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
        warning: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        info: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
    };

    const activeToastKeys = new Set();
    let activeModalBackdrop = null;
    let previousFocus = null;

    function getToastRegion() {
        let region = document.getElementById('patient-toast-region');
        if (!region) {
            region = document.createElement('div');
            region.id = 'patient-toast-region';
            region.className = 'patient-toast-region';
            region.setAttribute('aria-live', 'polite');
            region.setAttribute('aria-atomic', 'false');
            document.body.appendChild(region);
        }
        return region;
    }

    function toast({ type = 'info', title = '', message = '', persistent = false, duration = 5000 } = {}) {
        const safeType = Object.prototype.hasOwnProperty.call(ICONS, type) ? type : 'info';
        const dedupeKey = `${safeType}|${title}|${message}`;
        if (activeToastKeys.has(dedupeKey)) {
            return null;
        }
        activeToastKeys.add(dedupeKey);

        const region = getToastRegion();
        const el = document.createElement('div');
        el.className = `patient-toast patient-toast--${safeType}`;
        el.setAttribute('role', safeType === 'error' ? 'alert' : 'status');

        const iconWrap = document.createElement('span');
        iconWrap.className = 'patient-toast__icon';
        iconWrap.innerHTML = ICONS[safeType];

        const body = document.createElement('div');
        body.className = 'patient-toast__body';

        if (title) {
            const titleEl = document.createElement('p');
            titleEl.className = 'patient-toast__title';
            titleEl.textContent = title;
            body.appendChild(titleEl);
        }

        if (message) {
            const msgEl = document.createElement('p');
            msgEl.className = 'patient-toast__message';
            msgEl.textContent = message;
            body.appendChild(msgEl);
        }

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'patient-toast__close';
        closeBtn.setAttribute('aria-label', 'Dismiss notification');
        closeBtn.textContent = '×';

        const removeToast = () => {
            activeToastKeys.delete(dedupeKey);
            el.remove();
        };

        closeBtn.addEventListener('click', removeToast);

        el.appendChild(iconWrap);
        el.appendChild(body);
        el.appendChild(closeBtn);
        region.appendChild(el);

        if (!persistent && safeType !== 'error') {
            window.setTimeout(removeToast, duration);
        }

        return el;
    }

    function closeModal() {
        if (!activeModalBackdrop) {
            return;
        }
        activeModalBackdrop.remove();
        activeModalBackdrop = null;
        if (previousFocus && typeof previousFocus.focus === 'function') {
            previousFocus.focus();
        }
        previousFocus = null;
    }

    function showModal({
        type = 'info',
        title = 'Notice',
        message = '',
        confirmText = 'OK',
        cancelText = null,
        destructive = false,
        onConfirm = null,
        onCancel = null
    } = {}) {
        closeModal();
        previousFocus = document.activeElement;

        const safeType = Object.prototype.hasOwnProperty.call(ICONS, type) ? type : 'info';
        const backdrop = document.createElement('div');
        backdrop.className = 'patient-modal-backdrop';

        const dialog = document.createElement('div');
        dialog.className = `patient-modal patient-modal--${safeType}`;
        dialog.setAttribute('role', destructive || safeType === 'error' || safeType === 'warning' ? 'alertdialog' : 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'patient-modal-title');
        dialog.setAttribute('aria-describedby', 'patient-modal-message');

        const header = document.createElement('div');
        header.className = 'patient-modal__header';

        const iconWrap = document.createElement('span');
        iconWrap.className = 'patient-modal__icon';
        iconWrap.innerHTML = ICONS[safeType];

        const textWrap = document.createElement('div');
        const heading = document.createElement('h2');
        heading.id = 'patient-modal-title';
        heading.className = 'patient-modal__title';
        heading.textContent = title;

        const body = document.createElement('p');
        body.id = 'patient-modal-message';
        body.className = 'patient-modal__message';
        body.textContent = message;

        textWrap.appendChild(heading);
        textWrap.appendChild(body);
        header.appendChild(iconWrap);
        header.appendChild(textWrap);

        const actions = document.createElement('div');
        actions.className = 'patient-modal__actions';

        if (cancelText) {
            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'patient-modal__btn patient-modal__btn--secondary';
            cancelBtn.textContent = cancelText;
            cancelBtn.addEventListener('click', () => {
                closeModal();
                if (typeof onCancel === 'function') onCancel();
            });
            actions.appendChild(cancelBtn);
        }

        const confirmBtn = document.createElement('button');
        confirmBtn.type = 'button';
        confirmBtn.className = `patient-modal__btn ${destructive ? 'patient-modal__btn--danger' : 'patient-modal__btn--primary'}`;
        confirmBtn.textContent = confirmText;
        confirmBtn.addEventListener('click', () => {
            closeModal();
            if (typeof onConfirm === 'function') onConfirm();
        });
        actions.appendChild(confirmBtn);

        dialog.appendChild(header);
        dialog.appendChild(actions);
        backdrop.appendChild(dialog);
        document.body.appendChild(backdrop);
        activeModalBackdrop = backdrop;

        const focusables = dialog.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
        const firstEl = focusables[0];
        const lastEl = focusables[focusables.length - 1];
        if (firstEl) {
            firstEl.focus();
        }

        backdrop.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal();
                if (typeof onCancel === 'function') onCancel();
                return;
            }
            if (event.key === 'Tab' && focusables.length > 0) {
                if (event.shiftKey && document.activeElement === firstEl) {
                    event.preventDefault();
                    lastEl.focus();
                } else if (!event.shiftKey && document.activeElement === lastEl) {
                    event.preventDefault();
                    firstEl.focus();
                }
            }
        });

        // Never confirm on backdrop click; only close non-destructive dialogs on backdrop click.
        backdrop.addEventListener('click', (event) => {
            if (event.target === backdrop && !destructive) {
                closeModal();
                if (typeof onCancel === 'function') onCancel();
            }
        });
    }

    function setLoading(btn, loading, loadingLabel = 'Processing...') {
        if (!btn) return;
        if (loading) {
            if (!btn.dataset.originalLabel) {
                btn.dataset.originalLabel = btn.textContent;
            }
            btn.disabled = true;
            btn.classList.add('is-loading');
            btn.textContent = loadingLabel;
        } else {
            btn.disabled = false;
            btn.classList.remove('is-loading');
            if (btn.dataset.originalLabel) {
                btn.textContent = btn.dataset.originalLabel;
            }
        }
    }

    function hydrateFlashPayload() {
        const payloadEl = document.getElementById('patient-flash-payload');
        if (!payloadEl) return;
        let items = [];
        try {
            items = JSON.parse(payloadEl.textContent || '[]');
        } catch {
            items = [];
        }
        if (!Array.isArray(items)) return;

        items.forEach((item) => {
            if (!item || typeof item !== 'object') return;
            if (item.mode === 'modal') {
                showModal({
                    type: item.type || 'info',
                    title: item.title || 'Notice',
                    message: item.message || '',
                    confirmText: 'OK'
                });
            } else {
                toast({
                    type: item.type || 'info',
                    title: item.title || '',
                    message: item.message || '',
                    persistent: Boolean(item.persistent)
                });
            }
        });
    }

    let formsBound = false;

    function bindDeclarativeForms() {
        if (formsBound) return;
        formsBound = true;

        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) return;

            if (form.hasAttribute('data-patient-confirm')) {
                if (form.dataset.patientConfirmed === '1') {
                    const submitBtn = form.querySelector('button[type="submit"]');
                    setLoading(submitBtn, true, form.dataset.patientLoading || 'Submitting...');
                    return;
                }
                event.preventDefault();
                showModal({
                    type: form.dataset.patientConfirmType || 'warning',
                    title: form.dataset.patientConfirmTitle || 'Confirm Action',
                    message: form.dataset.patientConfirm || 'Are you sure you want to continue?',
                    confirmText: form.dataset.patientConfirmButton || 'Confirm',
                    cancelText: 'Cancel',
                    destructive: form.dataset.patientDestructive === '1',
                    onConfirm: () => {
                        form.dataset.patientConfirmed = '1';
                        if (typeof form.requestSubmit === 'function') {
                            form.requestSubmit();
                        } else {
                            form.submit();
                        }
                    }
                });
                return;
            }

            if (form.hasAttribute('data-patient-loading')) {
                const submitBtn = form.querySelector('button[type="submit"]');
                setLoading(submitBtn, true, form.dataset.patientLoading || 'Submitting...');
            }
        });

        window.addEventListener('pageshow', () => {
            document.querySelectorAll('button.is-loading').forEach((btn) => setLoading(btn, false));
        });
    }

    window.PatientFeedback = { toast, showModal, closeModal, setLoading };

    document.addEventListener('DOMContentLoaded', () => {
        hydrateFlashPayload();
        bindDeclarativeForms();
    });
})();
