<?php

declare(strict_types=1);

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../services/patient-service.php';
require_once __DIR__ . '/../../services/patient-flash.php';

function renderPatientDocument(string $title, string $body, string $head = ''): string
{
    return renderDashboardDocument('patient', $title, $body, [
        'patient-css', 'feedback-css', 'feedback-js', 'patient-dirty-forms-js',
    ], $head);
}

function renderPatientLayout(
    array $account,
    array $page,
    ?string $patientName = null,
    ?PatientService $service = null
): string {
    if ($patientName === null) {
        try {
            $service ??= new PatientService($account);
            $patientName = $service->getProfile()['full_name'] ?? null;
        } catch (Exception) {
            // The portal stays usable if the header identity cannot be loaded.
        }
    }

    if (!array_key_exists('unreadNotifications', $page)) {
        try {
            $service ??= new PatientService($account);
            $page['unreadNotifications'] = $service->getUnreadNotificationCount();
        } catch (Exception) {
            // An unavailable count leaves the inbox link usable without a badge.
        }
    }

    $name = trim($patientName ?? '') ?: 'Patient';
    $words = preg_split('/\s+/u', $name, 3, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = mb_strtoupper(implode('', array_map(
        static fn(string $word): string => mb_substr($word, 0, 1),
        array_slice($words, 0, 2)
    )));

    $flashHtml = PatientFlash::renderContainer((string) ($account['id'] ?? ''));

    return '<div class="patient-nav-progress" id="patient-nav-progress" aria-hidden="true"></div>' . "\n"
        . '<span class="patient-sr-only" id="patient-nav-live" role="status" aria-live="polite"></span>' . "\n"
        . renderDashboardLayout([
            'role' => 'patient',
            'className' => 'patient-shell',
            'navigation' => require __DIR__ . '/../../config/patient-navigation.php',
            'user' => ['name' => $name, 'roleLabel' => 'Patient', 'initials' => $initials],
            'profileUrl' => '/patient/profile.php',
            'notificationUrl' => '/patient/notifications.php',
            'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
        ] + $page)
        . "\n" . $flashHtml . "\n"
        . <<<'HTML'
<script>
{
    const shell = document.querySelector('.patient-shell');
    // The shared layout also puts its logout form in the sidebar. Remove it
    // from the drawer's keyboard focus list while keeping the topbar form.
    shell?.querySelector('.dashboard-sidebar-utility')?.remove();
    const profileLink = shell?.querySelector('.dashboard-profile-links a[href="/patient/profile.php"]');
    if (profileLink) profileLink.textContent = 'My Profile';
    const logoutForm = shell?.querySelector('form[action="/auth/logout.php"]');
    if (logoutForm && !logoutForm.hasAttribute('data-patient-confirm')) {
        logoutForm.setAttribute('data-patient-confirm', 'Are you sure you want to sign out of your Patient Portal session?');
        logoutForm.setAttribute('data-patient-confirm-title', 'Sign Out');
        logoutForm.setAttribute('data-patient-confirm-type', 'info');
        logoutForm.setAttribute('data-patient-confirm-button', 'Log out');
        logoutForm.setAttribute('data-patient-loading', 'Signing out...');
    }

    const navBar = document.getElementById('patient-nav-progress');
    const navLive = document.getElementById('patient-nav-live');
    let navTimer = 0;
    let activeNavController = null;
    let activeNavUrl = '';
    let navSeq = 0;
    const announceNav = (msg) => {
        if (navLive) navLive.textContent = msg;
    };
    const dirtyForms = window.createPatientDirtyForms();
    dirtyForms.mount(shell?.querySelector('.dashboard-main'));
    shell?.addEventListener('focusin', (event) => dirtyForms.prepare(event.target));
    for (const type of ['input', 'change']) {
        shell?.addEventListener(type, (event) => {
            if (event.isTrusted) dirtyForms.changed(event.target);
        });
    }
    let leaveDialogOpen = false;
    const confirmLeave = (proceed) => {
        if (!dirtyForms.isDirty()) {
            proceed();
        } else if (!leaveDialogOpen && window.PatientFeedback) {
            leaveDialogOpen = true;
            window.PatientFeedback.showModal({
                type: 'warning',
                title: 'Unsaved Changes',
                message: 'You have unsaved changes. If you leave this page, your changes will be lost.',
                cancelText: 'Stay on Page',
                confirmText: 'Discard Changes',
                destructive: true,
                onCancel: () => { leaveDialogOpen = false; },
                onConfirm: () => {
                    leaveDialogOpen = false;
                    proceed();
                }
            });
        }
    };
    let historyIndex = window.history.state?.patientIndex ?? 0;
    window.history.replaceState({ ...window.history.state, patientIndex: historyIndex }, '', window.location.href);
    let restoreHistory = null;
    let discardHistory = false;
    const getDestinationSkeleton = (pathname) => {
        const header = '<div class="patient-skel-header"><div class="patient-skel-bar patient-skel-title"></div><div class="patient-skel-bar patient-skel-subtitle"></div></div>';
        if (pathname === '/patient/index.php') {
            return `<div class="patient-pjax-skeleton" aria-hidden="true">${header}<div class="patient-skel-grid-4"><div class="patient-skel-card"></div><div class="patient-skel-card"></div><div class="patient-skel-card"></div><div class="patient-skel-card"></div></div><div class="patient-skel-grid-2"><div class="patient-skel-card patient-skel-card--tall"></div><div class="patient-skel-card patient-skel-card--tall"></div></div></div>`;
        }
        if (pathname === '/patient/doctors.php') {
            return `<div class="patient-pjax-skeleton" aria-hidden="true">${header}<div class="patient-skel-bar patient-skel-row"></div><div class="patient-skel-grid-3"><div class="patient-skel-card patient-skel-card--tall"></div><div class="patient-skel-card patient-skel-card--tall"></div><div class="patient-skel-card patient-skel-card--tall"></div></div></div>`;
        }
        if (pathname === '/patient/appointments.php' || pathname === '/patient/consultations.php' || pathname === '/patient/notifications.php') {
            return `<div class="patient-pjax-skeleton" aria-hidden="true">${header}<div class="patient-skel-list"><div class="patient-skel-card patient-skel-row"></div><div class="patient-skel-card patient-skel-row"></div><div class="patient-skel-card patient-skel-row"></div><div class="patient-skel-card patient-skel-row"></div></div></div>`;
        }
        return `<div class="patient-pjax-skeleton" aria-hidden="true">${header}<div class="patient-skel-grid-2"><div class="patient-skel-card patient-skel-card--tall"></div><div class="patient-skel-card patient-skel-card--tall"></div></div></div>`;
    };
    const startProgress = () => {
        if (!navBar) return;
        window.clearTimeout(navTimer);
        navBar.classList.remove('is-done');
        navBar.classList.add('is-active');
        navTimer = window.setTimeout(() => {
            navBar.classList.remove('is-active');
        }, 8000);
    };
    const finishProgress = () => {
        if (!navBar) return;
        window.clearTimeout(navTimer);
        navBar.classList.remove('is-active');
        navBar.classList.add('is-done');
        navTimer = window.setTimeout(() => {
            navBar.classList.remove('is-done');
        }, 180);
    };
    const clearProgress = () => {
        if (!navBar) return;
        window.clearTimeout(navTimer);
        navBar.classList.remove('is-active', 'is-done');
    };
    const setSidebarActive = (pathname) => {
        if (!shell) return;
        const navLinks = shell.querySelectorAll('.dashboard-sidebar a.dashboard-nav-link[href]');
        navLinks.forEach((navLink) => {
            try {
                const navUrl = new URL(navLink.href, window.location.origin);
                const isMatch = navUrl.pathname === pathname
                    || (pathname === '/patient/doctor-profile.php' && navUrl.pathname === '/patient/doctors.php')
                    || (pathname === '/patient/book-appointment.php' && navUrl.pathname === '/patient/doctors.php')
                    || (pathname === '/patient/appointment-details.php' && navUrl.pathname === '/patient/appointments.php')
                    || (pathname === '/patient/reschedule-appointment.php' && navUrl.pathname === '/patient/appointments.php')
                    || (pathname === '/patient/consultation-details.php' && navUrl.pathname === '/patient/consultations.php')
                    || (pathname === '/patient/support-request-details.php' && navUrl.pathname === '/patient/my-support-requests.php');
                navLink.classList.toggle('is-active', isMatch);
                navLink.classList.toggle('active', isMatch);
                if (isMatch) {
                    navLink.setAttribute('aria-current', 'page');
                } else {
                    navLink.removeAttribute('aria-current');
                }
            } catch {}
        });
        if (shell.classList.contains('is-drawer-open')) {
            shell.querySelector('[data-dashboard-close]')?.click();
        }
    };
    const runInlineScripts = (container) => {
        if (!container) return;
        const scripts = container.querySelectorAll('script');
        scripts.forEach((oldScript) => {
            if (oldScript.src || (oldScript.type && oldScript.type !== 'text/javascript' && oldScript.type !== 'application/javascript')) {
                return;
            }
            const fresh = document.createElement('script');
            fresh.textContent = oldScript.textContent;
            oldScript.replaceWith(fresh);
        });
    };
    const navigatePjax = async (targetHref, pushHistory) => {
        let targetUrl;
        try {
            targetUrl = new URL(targetHref, window.location.origin);
        } catch {
            window.location.href = targetHref;
            return;
        }
        if (activeNavController && activeNavUrl === targetUrl.href) {
            return;
        }
        const currentMain = shell?.querySelector('.dashboard-main');
        if (activeNavController) {
            activeNavController.abort();
        }
        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        activeNavController = controller;
        activeNavUrl = targetUrl.href;
        const mySeq = ++navSeq;
        const previousFragment = document.createDocumentFragment();
        if (currentMain) {
            while (currentMain.firstChild) {
                previousFragment.appendChild(currentMain.firstChild);
            }
        }
        const previousTitle = document.title;
        const previousPathname = window.location.pathname;
        startProgress();
        setSidebarActive(targetUrl.pathname);
        if (currentMain) {
            currentMain.setAttribute('aria-busy', 'true');
            currentMain.innerHTML = getDestinationSkeleton(targetUrl.pathname);
        }
        announceNav('Loading page...');
        try {
            const response = await fetch(targetUrl.href, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'patient-shell' },
                signal: controller ? controller.signal : undefined,
            });
            if (mySeq !== navSeq) {
                return;
            }
            const resolvedUrl = new URL(response.url || targetUrl.href, window.location.origin);
            if (!resolvedUrl.pathname.startsWith('/patient/')) {
                window.location.href = resolvedUrl.href;
                return;
            }
            if (!response.ok) {
                if (response.status >= 500 && currentMain && previousFragment.hasChildNodes()) {
                    currentMain.replaceChildren(previousFragment);
                    currentMain.removeAttribute('aria-busy');
                    document.title = previousTitle;
                    setSidebarActive(previousPathname);
                    clearProgress();
                    announceNav('Failed to load page. Restored previous view.');
                    return;
                }
                window.location.href = resolvedUrl.href;
                return;
            }
            const html = await response.text();
            if (mySeq !== navSeq) {
                return;
            }
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const nextShell = parsed.querySelector('.patient-shell');
            const nextMain = nextShell?.querySelector('.dashboard-main');
            if (!nextShell || !nextMain || !currentMain) {
                window.location.href = resolvedUrl.href;
                return;
            }
            document.head.querySelectorAll('style[data-pjax-style]').forEach((el) => el.remove());
            parsed.head.querySelectorAll('style').forEach((styleNode) => {
                const clone = document.createElement('style');
                clone.setAttribute('data-pjax-style', '1');
                clone.textContent = styleNode.textContent;
                document.head.appendChild(clone);
            });
            document.title = parsed.title || document.title;
            currentMain.innerHTML = nextMain.innerHTML;
            currentMain.removeAttribute('aria-busy');
            const currentTopbar = shell?.querySelector('.dashboard-topbar');
            const nextTopbar = nextShell.querySelector('.dashboard-topbar');
            if (currentTopbar && nextTopbar) {
                const syncSelectors = ['.dashboard-topbar-heading', '.dashboard-topbar-actions'];
                syncSelectors.forEach((sel) => {
                    const curEl = currentTopbar.querySelector(sel);
                    const nxtEl = nextTopbar.querySelector(sel);
                    if (curEl && nxtEl) {
                        curEl.innerHTML = nxtEl.innerHTML;
                    }
                });
                const curNotif = currentTopbar.querySelector('a[href="/patient/notifications.php"]');
                const nxtNotif = nextTopbar.querySelector('a[href="/patient/notifications.php"]');
                if (curNotif && nxtNotif) {
                    curNotif.innerHTML = nxtNotif.innerHTML;
                    const aria = nxtNotif.getAttribute('aria-label');
                    if (aria) curNotif.setAttribute('aria-label', aria);
                }
                const curCsrf = currentTopbar.querySelector('form[action="/auth/logout.php"] input[name="csrf"]');
                const nxtCsrf = nextTopbar.querySelector('form[action="/auth/logout.php"] input[name="csrf"]');
                if (curCsrf instanceof HTMLInputElement && nxtCsrf instanceof HTMLInputElement) {
                    curCsrf.value = nxtCsrf.value;
                }
            }
            setSidebarActive(resolvedUrl.pathname);
            runInlineScripts(currentMain);
            dirtyForms.mount(currentMain);
            window.lucide?.createIcons();
            if (pushHistory && window.history && typeof window.history.pushState === 'function') {
                window.history.pushState({ pjax: true, patientIndex: ++historyIndex }, '', resolvedUrl.href);
            }
            window.scrollTo({ top: 0, behavior: 'auto' });
            const heading = currentMain.querySelector('h1');
            if (heading instanceof HTMLElement) {
                heading.setAttribute('tabindex', '-1');
                heading.focus({ preventScroll: true });
                announceNav((heading.textContent || 'Page').trim() + ' loaded.');
            } else {
                announceNav('Page loaded.');
            }
            finishProgress();
        } catch (err) {
            if ((err && err.name === 'AbortError') || mySeq !== navSeq) {
                return;
            }
            if (currentMain && previousFragment.hasChildNodes()) {
                currentMain.replaceChildren(previousFragment);
                currentMain.removeAttribute('aria-busy');
                document.title = previousTitle;
                setSidebarActive(previousPathname);
                clearProgress();
                announceNav('Navigation failed. Restored previous view.');
                return;
            }
            window.location.href = targetUrl.href;
        } finally {
            if (activeNavController === controller) {
                activeNavController = null;
                activeNavUrl = '';
            }
        }
    };
    window.addEventListener('pageshow', () => {
        clearProgress();
        dirtyForms.setSubmitting(false);
        shell?.querySelectorAll('form[data-patient-submitting]').forEach((form) => {
            delete form.dataset.patientSubmitting;
        });
    });
    window.addEventListener('pagehide', clearProgress);
    window.addEventListener('popstate', (event) => {
        const nextIndex = event.state?.patientIndex;
        if (restoreHistory !== null && nextIndex === historyIndex) {
            const offset = restoreHistory;
            restoreHistory = null;
            confirmLeave(() => {
                discardHistory = true;
                window.history.go(offset);
            });
            return;
        }
        if (dirtyForms.isDirty() && !discardHistory && Number.isInteger(nextIndex) && nextIndex !== historyIndex) {
            restoreHistory = nextIndex - historyIndex;
            window.history.go(-restoreHistory);
            return;
        }
        discardHistory = false;
        if (Number.isInteger(nextIndex)) historyIndex = nextIndex;
        if (window.location.pathname.startsWith('/patient/')) navigatePjax(window.location.href, false);
    });
    shell?.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (event.target instanceof Element && event.target.closest('[data-dashboard-toggle]')) {
            if (shell.classList.contains('is-drawer-open')) {
                const sidebar = shell.querySelector('.dashboard-sidebar');
                const closeButton = sidebar?.querySelector('[data-dashboard-close]');
                const focusDrawer = () => {
                    if (shell.classList.contains('is-drawer-open') && !sidebar?.contains(document.activeElement)) {
                        closeButton?.focus();
                    }
                };
                requestAnimationFrame(focusDrawer);
                if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    sidebar?.addEventListener('transitionend', focusDrawer, { once: true });
                }
            }
            return;
        }
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-pjax')) return;
        const href = link.getAttribute('href') || '';
        if (href === '' || href.startsWith('#') || href.startsWith('javascript:')) return;
        try {
            const url = new URL(link.href, window.location.origin);
            if (url.origin !== window.location.origin) return;
            if (url.href === window.location.href) {
                event.preventDefault();
                setSidebarActive(url.pathname);
                return;
            }
            if (
                url.pathname.startsWith('/patient/')
                && url.pathname.endsWith('.php')
                && typeof window.fetch === 'function'
                && typeof window.DOMParser === 'function'
                && window.history
                && typeof window.history.pushState === 'function'
            ) {
                event.preventDefault();
                confirmLeave(() => navigatePjax(url.href, true));
                return;
            }
            startProgress();
        } catch {}
    });
    window.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !shell?.contains(form)) return;
        if (form.dataset.patientSubmitting) {
            event.preventDefault();
            return;
        }
        if (form.method.toLowerCase() === 'post') {
            form.dataset.patientSubmitting = '1';
            dirtyForms.setSubmitting(true);
        }
        if (!form.hasAttribute('data-patient-confirm')) {
            startProgress();
        }
    });
}
</script>
HTML;
}
