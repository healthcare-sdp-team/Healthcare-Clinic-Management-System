(() => {
    document.addEventListener("click", (event) => {
        const control = event.target.closest("button");
        if (!control) return;
        if (control.hasAttribute("data-remove-period")) {
            const editor = control.closest("[data-period-editor]");
            control.closest("[data-period]").remove();
            editor.querySelector("[data-add-period]").focus();
        }
        if (control.hasAttribute("data-add-period")) {
            const editor = control.closest("[data-period-editor]");
            const row = editor.querySelector("template").content.cloneNode(true);
            const input = row.querySelector("input");
            editor.querySelector("[data-period-list]").append(row);
            input.focus();
        }
    });

    document.addEventListener("submit", (event) => {
        const form = event.target;
        const message = event.submitter?.dataset.confirm || form.dataset.confirm;
        if (form.dataset.submitting || (message && !window.confirm(message))) {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = "true";
    });
    window.addEventListener("pageshow", () => {
        document.querySelectorAll("[data-submitting]").forEach((form) => delete form.dataset.submitting);
    });

    document.querySelectorAll("[data-working-editor]").forEach((form) => {
        const working = form.querySelector("input[name=working]");
        if (!working) return;
        const hours = form.querySelector("[data-working-hours]");
        const update = () => { hours.hidden = !working.checked; };
        working.addEventListener("change", update);
        update();
    });

    document.addEventListener("calendar:event-click", (event) => {
        if (!event.target.closest("[data-availability-calendar]")) return;
        const day = event.detail.event.extendedProps.info?.day;
        if (!day) return;
        const url = new URL(window.location.href);
        url.searchParams.set("day", day);
        url.hash = "daily";
        window.location.assign(url);
    });

    document.addEventListener("calendar:dates-change", (event) => {
        if (!event.target.closest("[data-availability-calendar]")) return;
        const start = event.detail.view.currentStart;
        const pivot = new Date(Date.UTC(start.getFullYear(), start.getMonth(), start.getDate())).toISOString().slice(0, 10);
        const url = new URL(window.location.href);
        const selected = url.searchParams.get("day") || new Intl.DateTimeFormat("sv-SE", {
            timeZone: "Asia/Colombo", year: "numeric", month: "2-digit", day: "2-digit",
        }).format(new Date());
        const margin = new Date(selected + "T12:00:00Z");
        const first = new Date(Date.UTC(margin.getUTCFullYear(), margin.getUTCMonth() - 1, 1)).toISOString().slice(0, 10);
        const last = new Date(Date.UTC(margin.getUTCFullYear(), margin.getUTCMonth() + 2, 0)).toISOString().slice(0, 10);
        if (pivot >= first && pivot <= last) return;
        url.searchParams.set("day", pivot);
        url.hash = "";
        window.location.assign(url);
    });

    document.querySelectorAll("[data-booking-filter]").forEach((form) => {
        const doctor = form.querySelector("[name=doctor]");
        const clinic = form.querySelector("[name=clinic]");
        const service = form.querySelector("[name=service]");
        if (!doctor || !clinic || !service) return;
        const filter = (select, predicate) => {
            for (const option of select.options) {
                option.hidden = option.disabled = !predicate(option);
            }
            if (select.selectedOptions[0]?.disabled) {
                select.selectedIndex = [...select.options].findIndex((option) => !option.disabled);
            }
        };
        const update = () => {
            filter(clinic, (option) => option.dataset.doctors.split(" ").includes(doctor.value));
            filter(service, (option) => option.dataset.clinic === clinic.value
                && option.dataset.doctors.split(" ").includes(doctor.value));
        };
        form.addEventListener("change", update);
        update();
    });
})();
