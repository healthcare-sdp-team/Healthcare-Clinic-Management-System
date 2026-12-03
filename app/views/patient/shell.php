<?php

declare(strict_types=1);

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../services/patient-service.php';
require_once __DIR__ . '/../../services/patient-flash.php';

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

    return '<link rel="stylesheet" href="/assets/css/patient-feedback.css">' . "\n"
        . '<div class="patient-nav-progress" id="patient-nav-progress" aria-hidden="true"></div>' . "\n"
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
        . '<script defer src="/assets/js/patient-feedback.js"></script>' . "\n"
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
    let navTimer = 0;
    let activeNavController = null;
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
                    || (pathname === '/patient/consultation-details.php' && navUrl.pathname === '/patient/consultations.php');
                navLink.classList.toggle('is-active', isMatch);
                navLink.classList.toggle('active', isMatch);
                if (isMatch) {
                    navLink.setAttribute('aria-current', 'page');
                } else {
                    navLink.removeAttribute('aria-current');
                }
            } catch {}
        });
        const dashboardRoot = shell.querySelector('[data-dashboard]');
        if (dashboardRoot?.classList.contains('is-drawer-open')) {
            const closeBtn = shell.querySelector('[data-dashboard-close]');
            if (closeBtn instanceof HTMLElement) {
                closeBtn.click();
            } else {
                dashboardRoot.classList.remove('is-drawer-open');
                const backdrop = shell.querySelector('[data-dashboard-backdrop]');
                if (backdrop instanceof HTMLElement) backdrop.hidden = true;
            }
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
        if (activeNavController) {
            activeNavController.abort();
        }
        activeNavController = typeof AbortController === 'function' ? new AbortController() : null;
        startProgress();
        setSidebarActive(targetUrl.pathname);
        try {
            const response = await fetch(targetUrl.href, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'patient-shell' },
                signal: activeNavController ? activeNavController.signal : undefined,
            });
            const resolvedUrl = new URL(response.url || targetUrl.href, window.location.origin);
            if (!response.ok || !resolvedUrl.pathname.startsWith('/patient/')) {
                window.location.href = resolvedUrl.href;
                return;
            }
            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const nextShell = parsed.querySelector('.patient-shell');
            const nextMain = nextShell?.querySelector('.dashboard-main');
            const currentMain = shell?.querySelector('.dashboard-main');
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
            const currentTopbar = shell?.querySelector('.dashboard-topbar');
            const nextTopbar = nextShell.querySelector('.dashboard-topbar');
            if (currentTopbar && nextTopbar) {
                const syncSelectors = ['.dashboard-breadcrumbs', '.dashboard-topbar-title', '.dashboard-notification-link', '.dashboard-topbar-actions'];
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
            window.lucide?.createIcons();
            if (pushHistory && window.history && typeof window.history.pushState === 'function') {
                window.history.pushState({ pjax: true, url: resolvedUrl.href }, '', resolvedUrl.href);
            }
            window.scrollTo({ top: 0, behavior: 'auto' });
            const heading = currentMain.querySelector('h1');
            if (heading instanceof HTMLElement) {
                heading.setAttribute('tabindex', '-1');
                heading.focus({ preventScroll: true });
            }
            finishProgress();
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            window.location.href = targetUrl.href;
        }
    };
    window.addEventListener('pageshow', clearProgress);
    window.addEventListener('pagehide', clearProgress);
    window.addEventListener('popstate', () => {
        if (window.location.pathname.startsWith('/patient/')) {
            navigatePjax(window.location.href, false);
        }
    });
    shell?.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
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
                navigatePjax(url.href, true);
                return;
            }
            startProgress();
        } catch {}
    });
    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (form instanceof HTMLFormElement && !form.hasAttribute('data-patient-confirm')) {
            startProgress();
        }
    });
}
</script>
HTML;
}
