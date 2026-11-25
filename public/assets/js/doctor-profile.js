/* ==========================================================================
   Doctor profile — full page controller
   --------------------------------------------------------------------------
   Blocks (each self-contained, fail-safe):
     1. Tabs          — WAI-ARIA tabs + deep-link + keyboard + hash sync
     2. Editor        — submit lock + pageshow restore
     3. Correction    — submit lock + pageshow restore
     4. History fetch — async fragment loader
     5. Clinics fetch — async fragment loader
     6. Media preview — client-side file preview
   ========================================================================== */

/* --------------------------------------------------------------------------
   0. Bootstrap
   -------------------------------------------------------------------------- */

const DP_BOOT = () => {
    /* ---------------------------------------------------------------------
       1. Tabs — WAI-ARIA pattern + deep links + back/forward + keyboard
       --------------------------------------------------------------------- */
    (() => {
        document.querySelectorAll('[data-doctor-profile-tabs]').forEach((root) => {
            const tablist = root.querySelector('[data-doctor-tabs]');
            if (!tablist) return;

            const tabs = Array.from(tablist.querySelectorAll('[data-doctor-tab]'));
            if (tabs.length === 0) return;

            const panels = tabs.map(tab =>
                document.getElementById(tab.getAttribute('aria-controls'))
            );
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

                if (updateHash) {
                    history.replaceState(null, '', `#${id}`);
                }
            };

            const fromHash = () => {
                const hash = window.location.hash.replace(/^#/, '');
                return validIds.has(hash) ? hash : null;
            };

            // Progressive enhancement: if JS runs, panels start hidden in HTML.
            // Unhide everything first, then re-hide via activate() — so no-JS
            // users keep seeing all panels, but JS users get the tab UX.
            panels.forEach(panel => panel?.removeAttribute('hidden'));

            const initial = fromHash() || tabs[0].dataset.doctorTab;
            activate(initial, { updateHash: false });

            if (fromHash()) {
                history.replaceState(null, '', `#${initial}`);
            }

            // Click
            tablist.addEventListener('click', (event) => {
                const btn = event.target.closest('[data-doctor-tab]');
                if (!btn) return;
                activate(btn.dataset.doctorTab);
                requestAnimationFrame(() => {
                    const panel = root.querySelector('.doctor-profile__panel:not([hidden])');
                    panel?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            });

            // Keyboard (WAI-ARIA tabs)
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
                const target = tabs[next];
                activate(target.dataset.doctorTab, { focus: true });
            });

            // Browser back/forward
            window.addEventListener('hashchange', () => {
                const id = fromHash();
                if (id) activate(id, { updateHash: false });
            });
        });
    })();

    /* ---------------------------------------------------------------------
       2. Edit-profile editor — submit lock
       --------------------------------------------------------------------- */
    (() => {
        const form = document.querySelector('[data-doctor-profile-editor]');
        if (!form) return;

        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector('[data-doctor-profile-save-status]');

        form.addEventListener('submit', (event) => {
            if (!button) return;
            if (button.disabled) {
                event.preventDefault();
                return;
            }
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
    })();

    /* ---------------------------------------------------------------------
       3. Correction-confirm form — submit lock
       --------------------------------------------------------------------- */
    (() => {
        const form = document.querySelector('[data-doctor-correction-confirm]');
        if (!form) return;

        const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
        const status = form.querySelector('[data-correction-save-status]');
        let submitting = false;

        form.addEventListener('submit', (event) => {
            if (submitting) {
                event.preventDefault();
                return;
            }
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

    /* ---------------------------------------------------------------------
       4. Correction history — async fragment loader
       --------------------------------------------------------------------- */
    (() => {
        const history = document.querySelector('[data-doctor-correction-history]');
        if (!history) return;

        const fallback = history.querySelector('[data-correction-history-fallback]');
        if (!fallback?.href) return;

        const loading = history.querySelector('[data-correction-history-loading]');
        const status = document.querySelector('[data-correction-history-status]');
        const error = document.querySelector('[data-correction-history-error]');

        let url;
        try {
            url = new URL(fallback.href);
        } catch {
            return;
        }
        url.searchParams.set('history', 'fragment');
        url.hash = '';

        fallback.hidden = true;
        if (loading) loading.hidden = false;
        history.setAttribute('aria-busy', 'true');
        if (status) status.textContent = 'Loading correction requests…';

        fetch(url, {
            credentials: 'same-origin',
            mode: 'same-origin',
            redirect: 'error',
            cache: 'no-store',
        })
            .then((response) => {
                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('text/html')) {
                    throw new Error('Correction requests are unavailable.');
                }
                return response.text();
            })
            .then((html) => {
                history.innerHTML = html;
                window.lucide?.createIcons?.();
                if (status) status.textContent = 'Correction request history loaded.';
            })
            .catch(() => {
                if (error) history.replaceChildren(error.content.cloneNode(true));
                if (status) status.textContent = '';
            })
            .finally(() => history.setAttribute('aria-busy', 'false'));
    })();

    /* ---------------------------------------------------------------------
       5. Clinics & services — async fragment loader
       --------------------------------------------------------------------- */
    (() => {
        const section = document.querySelector('[data-doctor-clinics]');
        if (!section) return;

        const status = document.querySelector('[data-doctor-clinics-status]');
        const error = document.querySelector('[data-doctor-clinics-error]');
        const fallback = section.querySelector('[data-doctor-clinics-fallback]');
        if (!fallback?.href) return;

        let url;
        try {
            url = new URL(fallback.href);
        } catch {
            return;
        }
        url.searchParams.set('clinics', 'fragment');
        url.hash = '';

        fallback.hidden = true;
        section.setAttribute('aria-busy', 'true');
        if (status) status.textContent = 'Loading clinic assignments…';

        fetch(url, {
            credentials: 'same-origin',
            mode: 'same-origin',
            redirect: 'error',
            cache: 'no-store',
        })
            .then((response) => {
                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('text/html')) {
                    throw new Error('Assignments are unavailable.');
                }
                return response.text();
            })
            .then((html) => {
                section.innerHTML = html;
                window.lucide?.createIcons?.();
                if (status) {
                    status.textContent = 'Clinic assignments loaded.';
                    status.classList.add('doctor-profile-sr-only');
                }
            })
            .catch(() => {
                if (error) section.replaceChildren(error.content.cloneNode(true));
                if (status) {
                    status.textContent = 'Could not load clinic assignments.';
                    status.classList.add('doctor-profile-sr-only');
                }
            })
            .finally(() => section.setAttribute('aria-busy', 'false'));
    })();

    /* ---------------------------------------------------------------------
       6. Media preview — client-side file picker
       --------------------------------------------------------------------- */
    document.querySelectorAll('[data-doctor-media-preview]').forEach((section) => {
        const picture = section.dataset.doctorMediaPreview === 'picture';
        const input = section.querySelector('input[type="file"]');
        const list = section.querySelector('[data-doctor-media-files]');
        const status = section.querySelector('[data-doctor-media-status]');
        const template = section.querySelector('[data-doctor-media-remove]');
        const image = section.querySelector('img');
        if (!input || !list || !template) return;

        const extensions = picture ? /\.(jpe?g|png|webp)$/i : /\.(pdf|jpe?g|png)$/i;
        const limit = (picture ? 5 : 10) * 1024 * 1024;
        let files = [];
        let previewUrl;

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
            input.value = '';
            if (!selection.length) return;

            const next = picture ? selection : [...files, ...selection];

            if (next.length > (picture ? 1 : 3)
                || selection.some(file => !extensions.test(file.name) || file.size === 0 || file.size > limit)) {
                if (status) status.textContent = 'Check the file type, size and number of selected files.';
                return;
            }

            files = next;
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
};

/* --------------------------------------------------------------------------
   Kick off — DOMContentLoaded safe (handles defer + late injection)
   -------------------------------------------------------------------------- */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', DP_BOOT, { once: true });
} else {
    DP_BOOT();
}