const DP_BOOT = () => {

    /* 
       1. Profile Tabs
        */

    document.querySelectorAll('[data-doctor-profile-tabs]').forEach((root) => {

        const tablist = root.querySelector('[data-doctor-tabs]');

        if (!tablist) return;

        const tabs = Array.from(
            tablist.querySelectorAll('[data-doctor-tab]')
        );

        if (tabs.length === 0) return;

        const panels = tabs.map(tab =>
            document.getElementById(
                tab.getAttribute('aria-controls')
            )
        );

        const validIds = new Set(
            tabs.map(tab => tab.dataset.doctorTab)
        );


        /* ---------- Activate selected tab ---------- */

        const activate = (
            id,
            { focus = false, updateHash = true } = {}
        ) => {

            if (!validIds.has(id)) return;

            tabs.forEach((tab, index) => {

                const isActive = tab.dataset.doctorTab === id;

                tab.setAttribute(
                    'aria-selected',
                    isActive ? 'true' : 'false'
                );

                tab.tabIndex = isActive ? 0 : -1;

                if (isActive && focus) {
                    tab.focus();
                }

                const panel = panels[index];

                if (!panel) return;

                if (isActive) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });

            if (updateHash) {
                history.replaceState(null, '', `#${id}`);
            }
        };


        /* ---------- Read tab from URL hash ---------- */

        const fromHash = () => {

            const hash = window.location.hash.replace(/^#/, '');

            if (validIds.has(hash)) {
                return hash;
            }

            const target = document.getElementById(hash);

            return target
                ? panels.find(
                    panel => panel?.contains(target)
                )?.id ?? null
                : null;
        };


        /* ---------- Initial tab selection ---------- */

        const initial = fromHash()
            || (
                validIds.has('edit-profile')
                    ? 'edit-profile'
                    : tabs[0].dataset.doctorTab
            );

        activate(initial, {
            updateHash: false
        });


        /* ---------- Scroll to nested hash target ---------- */

        if (
            fromHash()
            && window.location.hash !== `#${initial}`
        ) {

            requestAnimationFrame(() => {

                document.getElementById(
                    window.location.hash.slice(1)
                )?.scrollIntoView();
            });
        }


        /* ---------- Tab click navigation ---------- */

        tablist.addEventListener('click', (event) => {

            const button = event.target.closest(
                '[data-doctor-tab]'
            );

            if (!button) return;

            activate(button.dataset.doctorTab);

            requestAnimationFrame(() => {

                const panel = root.querySelector(
                    '.doctor-profile__panel:not([hidden])'
                );

                panel?.scrollIntoView({

                    behavior: window.matchMedia(
                        '(prefers-reduced-motion: reduce)'
                    ).matches
                        ? 'auto'
                        : 'smooth',

                    block: 'start',
                });
            });
        });


        /* ---------- Keyboard navigation ---------- */

        tablist.addEventListener('keydown', (event) => {

            const current = document.activeElement?.closest?.(
                '[data-doctor-tab]'
            );

            if (!current) return;

            const index = tabs.indexOf(current);

            if (index === -1) return;

            let next = null;

            switch (event.key) {

                case 'ArrowRight':

                    next = (index + 1) % tabs.length;
                    break;

                case 'ArrowLeft':

                    next =
                        (index - 1 + tabs.length)
                        % tabs.length;

                    break;

                case 'Home':

                    next = 0;
                    break;

                case 'End':

                    next = tabs.length - 1;
                    break;

                default:

                    return;
            }

            event.preventDefault();

            activate(
                tabs[next].dataset.doctorTab,
                { focus: true }
            );
        });


        /* ---------- URL hash change ---------- */

        window.addEventListener('hashchange', () => {

            const id = fromHash();

            if (id) {

                activate(id, {
                    updateHash: false
                });
            }
        });
    });


    /* 
       2. Profile Editor
        */

    document.querySelectorAll(
        '[data-doctor-profile-editor]'
    ).forEach((form) => {

        const button = form.querySelector(
            'button[type="submit"]'
        );

        const status = form.querySelector(
            '[data-doctor-profile-save-status]'
        );


        /* ---------- Qualification management ---------- */

        const qualificationList = form.querySelector(
            '[data-doctor-qualification-list]'
        );

        const qualificationTemplate = form.querySelector(
            '[data-doctor-qualification-template]'
        );

        const addQualificationButton = form.querySelector(
            '[data-doctor-add-qualification]'
        );

        if (
            qualificationList
            && qualificationTemplate
            && addQualificationButton
        ) {


            /* ---------- Refresh qualification indexes ---------- */

            const refreshQualifications = () => {

                const rows = qualificationList.querySelectorAll(
                    '[data-doctor-qualification-row]'
                );

                rows.forEach((row, index) => {

                    const title = row.querySelector(
                        '[data-qualification-title]'
                    );

                    const institution = row.querySelector(
                        '[data-qualification-institution]'
                    );

                    const heading = row.querySelector(
                        '[data-qualification-heading]'
                    );

                    const titleLabel = row.querySelector(
                        '[data-qualification-title-label]'
                    );

                    const institutionLabel = row.querySelector(
                        '[data-qualification-institution-label]'
                    );

                    const removeButton = row.querySelector(
                        '[data-doctor-remove-qualification]'
                    );

                    if (heading) {

                        heading.textContent =
                            `Qualification ${index + 1}`;
                    }

                    if (title) {

                        title.name =
                            `qualifications[${index}][title]`;

                        title.id =
                            `qualification-${index}-title`;
                    }

                    if (institution) {

                        institution.name =
                            `qualifications[${index}][institution]`;

                        institution.id =
                            `qualification-${index}-institution`;
                    }

                    if (titleLabel && title) {

                        titleLabel.htmlFor = title.id;
                    }

                    if (institutionLabel && institution) {

                        institutionLabel.htmlFor =
                            institution.id;
                    }

                    if (removeButton) {

                        removeButton.setAttribute(
                            'aria-label',
                            `Remove qualification ${index + 1}`
                        );
                    }
                });
            };


            /* ---------- Add qualification ---------- */

            const addQualification = (focus = true) => {

                const source =
                    qualificationTemplate.content.firstElementChild;

                if (!source) return;

                const row = source.cloneNode(true);

                qualificationList.appendChild(row);

                refreshQualifications();

                if (window.lucide?.createIcons) {

                    window.lucide.createIcons();
                }

                if (focus) {

                    row.querySelector(
                        '[data-qualification-title]'
                    )?.focus();
                }
            };

            addQualificationButton.addEventListener(
                'click',
                () => {
                    addQualification();
                }
            );


            /* ---------- Remove qualification ---------- */

            qualificationList.addEventListener(
                'click',
                async (event) => {

                    const removeButton = event.target.closest(
                        '[data-doctor-remove-qualification]'
                    );

                    if (!removeButton) return;

                    const row = removeButton.closest(
                        '[data-doctor-qualification-row]'
                    );

                    if (!row) return;

                    if (window.ClinicAlerts && !(await ClinicAlerts.confirm(
                        'Remove this qualification from the profile draft?', 'Remove qualification'
                    )).isConfirmed) return;

                    row.remove();

                    const remainingRows =
                        qualificationList.querySelectorAll(
                            '[data-doctor-qualification-row]'
                        );

                    // Keep one empty row when all
                    // qualifications are removed.

                    if (remainingRows.length === 0) {

                        addQualification();

                    } else {

                        refreshQualifications();

                        addQualificationButton.focus();
                    }
                }
            );


            /* ---------- Initialise qualification rows ---------- */

            if (
                !qualificationList.querySelector(
                    '[data-doctor-qualification-row]'
                )
            ) {

                addQualification(false);
            }

            refreshQualifications();
        }

        const snapshot = () => JSON.stringify([...new FormData(form)]);
        const initial = snapshot();
        const cancel = form.querySelector('[data-doctor-profile-cancel]');
        cancel?.addEventListener('click', async (event) => {
            if (!window.ClinicAlerts || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
                || (snapshot() === initial && !form.querySelector('[data-alert-feedback="error"]'))) return;
            event.preventDefault();
            const result = await ClinicAlerts.confirm('Discard unsaved profile changes?', 'Discard changes', {
                cancelButtonText: 'Keep editing'
            });
            if (result.isConfirmed) window.location.assign(cancel.href);
        });

        /* ---------- Profile form submission ---------- */

        form.addEventListener('submit', (event) => {

            if (!button) return;

            if (button.disabled) {

                event.preventDefault();
                return;
            }

            button.disabled = true;

            button.setAttribute(
                'aria-busy',
                'true'
            );

            if (status) {

                status.textContent =
                    'Saving changes…';
            }
        });


        /* ---------- Restore form after browser navigation ---------- */

        window.addEventListener('pageshow', () => {

            if (!button) return;

            button.disabled = false;

            button.removeAttribute('aria-busy');

            if (status) {

                status.textContent = '';
            }
        });
    });


    /* 
       3. Profile Picture Media Preview
        */

    document.querySelectorAll(
        '[data-doctor-media-preview="picture"]'
    ).forEach((section) => {

        const input = section.querySelector(
            'input[type="file"]'
        );

        const list = section.querySelector(
            '[data-doctor-media-files]'
        );

        const status = section.querySelector(
            '[data-doctor-media-status]'
        );

        const template = section.querySelector(
            '[data-doctor-media-remove]'
        );

        const image = section.querySelector(
            '.doctor-upload__preview'
        );

        if (!input || !list || !template) return;


        /* ---------- Picture validation settings ---------- */

        const extensions = /\.(jpe?g|png|webp)$/i;
        const allowedTypes = new Set(input.dataset.allowedImageTypes.split(','));

        const limit = 5 * 1024 * 1024;

        const live = section.hasAttribute(
            'data-media-live'
        );

        const canRestoreSelection = live && typeof DataTransfer === 'function';

        let files = [];

        let previewUrl;


        /* ---------- Synchronise selected files ---------- */

        function sync() {

            if (!live || !files.length) {

                input.value = '';
                return;
            }

            if (!canRestoreSelection) return;

            const transfer = new DataTransfer();

            files.forEach(file => {

                transfer.items.add(file);
            });

            input.files = transfer.files;
        }


        /* ---------- Render picture preview ---------- */

        function render() {

            if (previewUrl) {

                URL.revokeObjectURL(previewUrl);
            }

            previewUrl = undefined;

            if (image) {

                previewUrl = files.length

                    ? URL.createObjectURL(files[0])

                    : undefined;

                image.hidden = !previewUrl;

                if (previewUrl) {

                    image.src = previewUrl;

                } else {

                    image.removeAttribute('src');
                }
            }


            /* ---------- Render selected file details ---------- */

            list.replaceChildren(

                ...files.map((file, index) => {

                    const row = document.createElement('li');

                    const description =
                        document.createElement('span');

                    description.textContent =
                        `${file.name} · ${file.type || 'Type unavailable'} · ${file.size.toLocaleString()} bytes`;

                    const remove =
                        template.content.firstElementChild.cloneNode(true);

                    remove.setAttribute(
                        'aria-label',
                        `Remove ${file.name}`
                    );


                    /* ---------- Remove selected picture ---------- */

                    remove.addEventListener('click', async () => {

                        if (window.ClinicAlerts && !(await ClinicAlerts.confirm(
                            'Remove the selected file?', 'Remove file'
                        )).isConfirmed) return;

                        files.splice(index, 1);

                        sync();

                        render();

                        if (status) {

                            status.textContent =
                                'File removed from the selection.';
                        }

                        input.focus();
                    });

                    row.append(
                        description,
                        remove
                    );

                    return row;
                })
            );
        }


        /* ---------- Handle picture selection ---------- */

        input.addEventListener('change', () => {

            const selection = Array.from(
                input.files || []
            );

            if (!selection.length) {

                sync();
                return;
            }

            const invalidType = selection.some(({ name, type }) => {
                const hasSpecificType = type && type !== 'application/octet-stream';
                return !extensions.test(name) || (hasSpecificType && !allowedTypes.has(type));
            });
            if (invalidType) {
                files = [];
                input.value = '';
                render();

                const { invalidFileTitle, invalidFileMessage, invalidFileDuration } = section.dataset;
                if (status) {
                    status.textContent = window.ClinicAlerts ? '' : invalidFileMessage;
                }
                window.ClinicAlerts?.notify({
                    icon: 'error',
                    titleText: invalidFileTitle,
                    text: invalidFileMessage,
                    timer: Number(invalidFileDuration),
                });
                return;
            }

            if (

                selection.length > 1

                || selection.some(file =>

                    file.size === 0

                    || file.size > limit
                )
            ) {

                if (status) {

                    status.textContent =
                        'Select one JPG, JPEG, PNG or WebP image up to 5 MB.';
                }

                if (!canRestoreSelection) {
                    files = [];
                    render();
                }
                sync();

                return;
            }

            files = selection;

            sync();

            render();

            if (status) {

                status.textContent =
                    'One file selected.';
            }
        });


        /* ---------- Picture preview error ---------- */

        image?.addEventListener('error', () => {

            if (
                !previewUrl
                || image.getAttribute('src') !== previewUrl
            ) return;

            image.hidden = true;

            if (status) {

                status.textContent =
                    'This image could not be previewed. Select another file.';
            }
        });


        /* ---------- Release temporary preview URL ---------- */

        window.addEventListener('pagehide', (event) => {

            if (!event.persisted && previewUrl) {

                URL.revokeObjectURL(previewUrl);
            }
        });
    });


    /* 
       4. Profile Picture Forms
        */

    document.querySelectorAll(
        '[data-doctor-picture-form]'
    ).forEach((form) => {

        const action =
            form.dataset.pictureAction || 'upload';

        const buttons = Array.from(
            form.querySelectorAll(
                'button[type="submit"]'
            )
        );

        const status = form.querySelector(
            '[data-doctor-picture-status]'
        );

        let submitting = false;


        /* ---------- Picture upload or removal ---------- */

        form.addEventListener('submit', (event) => {

            if (submitting) {

                event.preventDefault();
                return;
            }

            submitting = true;

            buttons.forEach(button => {

                button.disabled = true;

                button.setAttribute(
                    'aria-busy',
                    'true'
                );
            });

            if (status) {

                status.textContent =
                    action === 'remove'

                        ? 'Removing picture…'

                        : 'Uploading picture…';
            }
        });


        /* ---------- Restore picture form ---------- */

        window.addEventListener('pageshow', () => {

            submitting = false;

            buttons.forEach(button => {

                button.disabled = false;

                button.removeAttribute(
                    'aria-busy'
                );
            });

            if (status) {

                status.textContent = '';
            }
        });
    });


    /* 
       5. Avatar Image Fallback
        */

    document.querySelectorAll(
        '[data-doctor-avatar]'
    ).forEach((wrap) => {

        const img = wrap.querySelector(
            '[data-doctor-saved-picture]'
        );

        const initials = wrap.querySelector(
            '.doctor-hero__initials'
        );

        if (!img) return;


        /* ---------- Display profile picture ---------- */

        const showImage = () => {

            img.removeAttribute('hidden');

            if (initials) {

                initials.setAttribute(
                    'hidden',
                    ''
                );
            }
        };


        /* ---------- Display initials if picture fails ---------- */

        const showInitials = () => {

            img.setAttribute(
                'hidden',
                ''
            );

            if (initials) {

                initials.removeAttribute(
                    'hidden'
                );
            }
        };


        /* ---------- Check image loading status ---------- */

        if (img.complete) {

            if (img.naturalWidth > 0) {

                showImage();

            } else {

                showInitials();
            }

        } else {

            img.addEventListener(
                'load',
                showImage,
                { once: true }
            );

            img.addEventListener(
                'error',
                showInitials,
                { once: true }
            );
        }
    });


};


/* ====
   Initialise Doctor Profile Controller
   ==== */

if (document.readyState === 'loading') {

    document.addEventListener(
        'DOMContentLoaded',
        DP_BOOT,
        { once: true }
    );

} else {

    DP_BOOT();
}
