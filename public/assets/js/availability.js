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
        const calendar = event.target.closest("[data-availability-calendar][data-first-day][data-last-day]");
        if (!calendar) return;
        // FullCalendar serializes its Colombo calendar markers as ISO wall-clock dates.
        const pivot = event.detail.view.calendar.formatIso(event.detail.view.currentStart, true);
        if (pivot >= calendar.dataset.firstDay && pivot <= calendar.dataset.lastDay) return;
        const url = new URL(window.location.href);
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
