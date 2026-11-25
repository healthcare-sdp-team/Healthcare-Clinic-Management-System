/* ==========================================================================
   Dashboard layout — sidebar collapse + mobile drawer + profile menu + a11y
   Breakpoint must match CSS: 760px
   ========================================================================== */

(() => {
    const mobile = window.matchMedia("(max-width: 760px)");
    const STORAGE_KEY = "dashboard-collapsed";

    document.querySelectorAll("[data-dashboard]").forEach((dashboard) => {
        const sidebar = dashboard.querySelector("[data-dashboard-sidebar]");
        const workspace = dashboard.querySelector("[data-dashboard-workspace]");
        const toggle = dashboard.querySelector("[data-dashboard-toggle]");
        const close = dashboard.querySelector("[data-dashboard-close]");
        const backdrop = dashboard.querySelector("[data-dashboard-backdrop]");
        const skip = dashboard.querySelector(".dashboard-skip");
        const profile = dashboard.querySelector("[data-dashboard-profile]");

        if (!sidebar || !workspace || !toggle) return;

        // Restore desktop collapse state from localStorage (per browser, not per dashboard)
        let collapsed = !mobile.matches && localStorage.getItem(STORAGE_KEY) === "1";
        let drawerOpen = false;

        function update() {
            dashboard.classList.toggle("is-collapsed", !mobile.matches && collapsed);
            dashboard.classList.toggle("is-drawer-open", drawerOpen);
            toggle.setAttribute(
                "aria-expanded",
                String(mobile.matches ? drawerOpen : !collapsed)
            );
            if (backdrop) backdrop.hidden = !drawerOpen;
            sidebar.inert = mobile.matches && !drawerOpen;
            workspace.inert = drawerOpen;
            if (skip) skip.inert = drawerOpen;

            if (drawerOpen) {
                sidebar.setAttribute("role", "dialog");
                sidebar.setAttribute("aria-modal", "true");
            } else {
                sidebar.removeAttribute("role");
                sidebar.removeAttribute("aria-modal");
            }
        }

        function closeDrawer(returnFocus = true) {
            drawerOpen = false;
            update();
            if (returnFocus) toggle.focus();
        }

        toggle.addEventListener("click", () => {
            if (mobile.matches) {
                if (profile) profile.open = false;
                drawerOpen = true;
                update();
                close?.focus();
                return;
            }

            collapsed = !collapsed;
            localStorage.setItem(STORAGE_KEY, collapsed ? "1" : "0");
            update();
        });

        close?.addEventListener("click", () => closeDrawer(true));
        backdrop?.addEventListener("click", () => closeDrawer(true));

        // When breakpoint changes: sync state, return focus safely
        mobile.addEventListener("change", () => {
            const focusInSidebar = sidebar.contains(document.activeElement);
            const returnFocus =
                (drawerOpen && document.activeElement === close) ||
                (mobile.matches && focusInSidebar);

            drawerOpen = false;

            // Restore collapse state when re-entering desktop
            if (!mobile.matches) {
                collapsed = localStorage.getItem(STORAGE_KEY) === "1";
            }

            update();
            if (returnFocus) toggle.focus();
        });

        dashboard.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && drawerOpen) {
                event.preventDefault();
                closeDrawer(true);
                return;
            }

            if (event.key === "Escape" && profile?.open) {
                profile.open = false;
                profile.querySelector("summary")?.focus();
                return;
            }

            if (event.key === "Tab" && drawerOpen) {
                const focusable = sidebar.querySelectorAll(
                    'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                );
                if (focusable.length === 0) return;

                const first = focusable[0];
                const last = focusable[focusable.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });

        // Close profile dropdown on outside click
        if (profile) {
            document.addEventListener("click", (event) => {
                if (!profile.contains(event.target)) profile.open = false;
            });
        }

        // Initial paint
        update();
    });

    // Lucide icon replacement — safe even if already called
    const paintIcons = () => window.lucide?.createIcons?.();
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", paintIcons);
    } else {
        paintIcons();
    }
})();