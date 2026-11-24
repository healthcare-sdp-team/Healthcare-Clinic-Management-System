(() => {
    const mobile = window.matchMedia("(max-width: 760px)");

    document.querySelectorAll("[data-dashboard]").forEach((dashboard) => {
        const sidebar = dashboard.querySelector("[data-dashboard-sidebar]");
        const workspace = dashboard.querySelector("[data-dashboard-workspace]");
        const toggle = dashboard.querySelector("[data-dashboard-toggle]");
        const close = dashboard.querySelector("[data-dashboard-close]");
        const backdrop = dashboard.querySelector("[data-dashboard-backdrop]");
        const skip = dashboard.querySelector(".dashboard-skip");
        const profile = dashboard.querySelector("[data-dashboard-profile]");
        let collapsed = false;
        let drawerOpen = false;

        function update() {
            dashboard.classList.toggle("is-collapsed", !mobile.matches && collapsed);
            dashboard.classList.toggle("is-drawer-open", drawerOpen);
            toggle.setAttribute("aria-expanded", String(mobile.matches ? drawerOpen : !collapsed));
            backdrop.hidden = !drawerOpen;
            sidebar.inert = mobile.matches && !drawerOpen;
            workspace.inert = drawerOpen;
            skip.inert = drawerOpen;

            if (drawerOpen) {
                sidebar.setAttribute("role", "dialog");
                sidebar.setAttribute("aria-modal", "true");
            } else {
                sidebar.removeAttribute("role");
                sidebar.removeAttribute("aria-modal");
            }
        }

        function closeDrawer() {
            drawerOpen = false;
            update();
            toggle.focus();
        }

        toggle.addEventListener("click", () => {
            if (mobile.matches) {
                if (profile) profile.open = false;
                drawerOpen = true;
                update();
                close.focus();
                return;
            }
            collapsed = !collapsed;
            update();
        });

        close.addEventListener("click", closeDrawer);
        backdrop.addEventListener("click", closeDrawer);

        mobile.addEventListener("change", () => {
            const focusInSidebar = sidebar.contains(document.activeElement);
            const returnFocus = drawerOpen && document.activeElement === close
                || mobile.matches && focusInSidebar;
            drawerOpen = false;
            update();
            if (returnFocus) toggle.focus();
        });

        dashboard.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && drawerOpen) {
                event.preventDefault();
                closeDrawer();
            } else if (event.key === "Escape" && profile?.open) {
                profile.open = false;
                profile.querySelector("summary").focus();
            } else if (event.key === "Tab" && drawerOpen) {
                const focusable = sidebar.querySelectorAll("button, a[href]");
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

        if (profile) {
            document.addEventListener("click", (event) => {
                if (!profile.contains(event.target)) profile.open = false;
            });
        }

        update();
    });
})();
