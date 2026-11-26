/* ==========================================================================
   Doctor profile controller — 2027
   1. Tabs   2. Editor   3. Correction   4. Media   5. Picture   6. Avatar   7. Toast
   ========================================================================== */

const DP_BOOT = () => {
    /* ---------- 1. Tabs ---------- */
    document.querySelectorAll('[data-doctor-profile-tabs]').forEach((root) => {
        const tablist = root.querySelector('[data-doctor-tabs]');
        if (!tablist) return;

        const tabs = Array.from(tablist.querySelectorAll('[data-doctor-tab]'));
        if (tabs.length === 0) return;

        const panels = tabs.map(tab => document.getElementById(tab.getAttribute('aria-controls')));
        const validIds = new Set(tabs.map(t => t.dataset.doctorTab));

        const activate = (id, { focus = false, updateHash = true } = {}) => {
            if (!validIds.has(id)) return;

            tabs.forEach((tab, i) => {
                const isActive = tab.dataset.doctorTab === id;
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                tab.tabIndex = isActive ? 0 : -1;
                if (isActive && focus) tab.focus();

                const panel = panels[i];
                if (!panel) return;
                if (isActive) panel.removeAttribute('hidden');
                else panel.setAttribute('hidden', '');
            });

            if (updateHash) history.replaceState(null, '', `#${id}`);
        };

        const fromHash = () => {
            const hash = window.location.hash.replace(/^#/, '');
            if (validIds.has(hash)) return hash;
            const target = document.getElementById(hash);
            return target ? panels.find(panel => panel?.contains(target))?.id ?? null : null;
        };

        panels.forEach(panel => panel?.removeAttribute('hidden'));

        const query = new URLSearchParams(window.location.search);
        const correctionQuery = ['history', 'request', 'correction_field', 'correction'].some(n => query.has(n));
        const initial = fromHash()
            || (correctionQuery && validIds.has('correction-requests') ? 'correction-requests' : tabs[0].dataset.doctorTab);

        activate(initial, { updateHash: false });

        if (fromHash() && window.location.hash !== `#${initial}`) {
            requestAnimationFrame(() => document.getElementById(window.location.hash.slice(1))?.scrollIntoView());
        }

        tablist.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-doctor-tab]');
            if (!btn) return;
            activate(btn.dataset.doctorTab);
            requestAnimationFrame(() => {
                const panel = root.querySelector('.doctor-profile__panel:not([hidden])');
                panel?.scrollIntoView({
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                    block: 'start',
                });
            });
        });

        tablist.addEventListener('keydown', (event) => {
            const current = document.activeElement?.closest?.('[data-doctor-tab]');
            if (!current) return;

            const index = tabs.indexOf(current);
            let next = null;

            switch (event.key) {
                case 'ArrowRight': next = (index + 1) % tabs.length; break;
                case 'ArrowLeft':  next = (index - 1 + tabs.length) % tabs.length; break;
                case 'Home':       next = 0; break;
                case 'End':        next = tabs.length - 1; break;
                default: return;
            }

            event.preventDefault();
            activate(tabs[next].dataset.doctorTab, { focus: true });
        });

        window.addEventListener('hashchange', () => {
            const id = fromHash();
            if (id) activate(id, { updateHash: false });
        });
    });

    /* ---------- 2. Editor ---------- */
    document.querySelectorAll('[data-doctor-profile-editor]').forEach((form) => {
        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector('[data-doctor-profile-save-status]');

        form.addEventListener('submit', (event) => {
            if (!button) return;
            if (button.disabled) { event.preventDefault(); return; }
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            if (status) status.textContent = 'Saving changes…';
        });

        window.addEventListener('pageshow', () => {
            if (!button) return;
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (status) status.textContent = '';
        });
    });

    /* ---------- 3. Correction confirm ---------- */
    (() => {
        const form = document.querySelector('[data-doctor-correction-confirm]');
        if (!form) return;

        const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
        const status = form.querySelector('[data-correction-save-status]');
        let submitting = false;

        form.addEventListener('submit', (event) => {
            if (submitting) { event.preventDefault(); return; }
            if (event.submitter?.name === 'revise') return;
            submitting = true;
            buttons.forEach(button => { button.disabled = true; });
            if (status) status.textContent = 'Submitting request…';
        });

        window.addEventListener('pageshow', () => {
            submitting = false;
            buttons.forEach(button => { button.disabled = false; });
            if (status) status.textContent = '';
        });
    })();

    /* ---------- 4. Media preview ---------- */
    document.querySelectorAll('[data-doctor-media-preview]').forEach((section) => {
        const picture = section.dataset.doctorMediaPreview === 'picture';
        const input = section.querySelector('input[type="file"]');
        const list = section.querySelector('[data-doctor-media-files]');
        const status = section.querySelector('[data-doctor-media-status]');
        const template = section.querySelector('[data-doctor-media-remove]');
        const image = section.querySelector('.doctor-upload__preview');
        if (!input || !list || !template) return;

        const extensions = picture ? /\.(jpe?g|png|webp)$/i : /\.(pdf|jpe?g|png)$/i;
        const limit = (picture ? 5 : 10) * 1024 * 1024;
        const live = section.hasAttribute('data-media-live');
        if (live && typeof DataTransfer !== 'function') return;

        let files = [];
        let previewUrl;

        function sync() {
            if (!live) { input.value = ''; return; }
            const transfer = new DataTransfer();
            files.forEach(file => transfer.items.add(file));
            input.files = transfer.files;
        }

        function render() {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = undefined;

            if (image) {
                previewUrl = files.length ? URL.createObjectURL(files[0]) : undefined;
                image.hidden = !previewUrl;
                if (previewUrl) image.src = previewUrl;
                else image.removeAttribute('src');
            }

            list.replaceChildren(...files.map((file, index) => {
                const row = document.createElement('li');
                const description = document.createElement('span');
                description.textContent = `${file.name} · ${file.type || 'Type unavailable'} · ${file.size.toLocaleString()} bytes`;

                const remove = template.content.firstElementChild.cloneNode(true);
                remove.setAttribute('aria-label', `Remove ${file.name}`);
                remove.addEventListener('click', () => {
                    files.splice(index, 1);
                    sync();
                    render();
                    if (status) status.textContent = 'File removed from the selection.';
                    input.focus();
                });
                row.append(description, remove);
                return row;
            }));
        }

        input.addEventListener('change', () => {
            const selection = Array.from(input.files || []);
            if (!selection.length) { sync(); return; }

            const next = picture ? selection : [...files, ...selection];

            if (next.length > (picture ? 1 : 3)
                || selection.some(file => !extensions.test(file.name) || file.size === 0 || file.size > limit)) {
                if (status) status.textContent = 'Check the file type, size and number of selected files.';
                sync();
                return;
            }

            files = next;
            sync();
            render();
            if (status) {
                status.textContent = files.length === 1
                    ? 'One file selected.'
                    : `${files.length} files selected.`;
            }
        });

        image?.addEventListener('error', () => {
            if (!previewUrl || image.getAttribute('src') !== previewUrl) return;
            image.hidden = true;
            if (status) status.textContent = 'This image could not be previewed. Select another file.';
        });

        window.addEventListener('pagehide', (event) => {
            if (!event.persisted && previewUrl) URL.revokeObjectURL(previewUrl);
        });
    });

    /* ---------- 5. Picture forms ---------- */
    document.querySelectorAll('[data-doctor-picture-form]').forEach((form) => {
        const action = form.dataset.pictureAction || 'upload';
        const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
        const status = form.querySelector('[data-doctor-picture-status]');
        let submitting = false;

        form.addEventListener('submit', (event) => {
            if (submitting) { event.preventDefault(); return; }
            submitting = true;
            buttons.forEach(button => {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            });
            if (status) {
                status.textContent = action === 'remove' ? 'Removing picture…' : 'Uploading picture…';
            }
        });

        window.addEventListener('pageshow', () => {
            submitting = false;
            buttons.forEach(button => {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            });
            if (status) status.textContent = '';
        });
    });

    /* ---------- 6. Avatar image fallback ---------- */
    document.querySelectorAll('[data-doctor-avatar]').forEach((wrap) => {
        const img = wrap.querySelector('[data-doctor-saved-picture]');
        const initials = wrap.querySelector('.doctor-hero__initials');
        if (!img) return;

        const showImage = () => {
            img.removeAttribute('hidden');
            if (initials) initials.setAttribute('hidden', '');
        };
        const showInitials = () => {
            img.setAttribute('hidden', '');
            if (initials) initials.removeAttribute('hidden');
        };

        if (img.complete && img.naturalWidth > 0) showImage();
        else {
            img.addEventListener('load', showImage, { once: true });
            img.addEventListener('error', showInitials, { once: true });
        }
    });

    /* ---------- 7. Auto-hide success toasts ---------- */
    document.querySelectorAll('.doctor-toast--success[data-doctor-toast]').forEach((toast) => {
        setTimeout(() => {
            toast.style.transition = 'opacity .3s ease';
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 350);
        }, 5000);
    });
};

/* ---------- Boot ---------- */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', DP_BOOT, { once: true });
} else {
    DP_BOOT();
}