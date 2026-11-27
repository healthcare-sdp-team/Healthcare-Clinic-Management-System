(() => {
    const confirmation = document.querySelector("[data-appointment-confirm]");
    const dialog = confirmation?.querySelector("dialog");
    if (dialog?.showModal && !document.querySelector(".av-error")) {
        dialog.append(confirmation.querySelector(".appointment-confirm-panel"));
        dialog.addEventListener("cancel", (event) => {
            event.preventDefault();
            window.location.assign(dialog.querySelector("[data-appointment-back]").href);
        });
        dialog.showModal();
    }

    const forms = document.querySelectorAll("[data-appointment-submit]");
    for (const form of forms) {
        const reason = form.querySelector("textarea[name=reason]");
        reason?.addEventListener("input", () => reason.setCustomValidity(""));
        form.addEventListener("submit", (event) => {
            if (form.dataset.submitting) {
                event.preventDefault();
                return;
            }
            if (reason && !reason.value.trim()) {
                event.preventDefault();
                reason.setCustomValidity("Enter a cancellation reason.");
                reason.reportValidity();
                return;
            }
            form.dataset.submitting = "true";
            form.setAttribute("aria-busy", "true");
            const progress = form.querySelector("[data-appointment-progress]");
            if (progress) progress.hidden = false;
        });
    }
    window.addEventListener("pageshow", () => {
        for (const form of forms) {
            delete form.dataset.submitting;
            form.removeAttribute("aria-busy");
            const progress = form.querySelector("[data-appointment-progress]");
            if (progress) progress.hidden = true;
        }
    });

    const calendar = document.querySelector("[data-appointment-calendar]");
    if (!calendar) return;
    let calendarView;
    const chooseDay = (day) => {
        const url = new URL(calendar.dataset.url, window.location.href);
        url.searchParams.set("date", day.slice(0, 10));
        if (calendarView) url.searchParams.set("calendarView", calendarView);
        if (day.slice(0, 7) !== calendar.dataset.day.slice(0, 7)) url.searchParams.delete("month");
        window.location.assign(url);
    };
    calendar.addEventListener("calendar:select", (event) => chooseDay(event.detail.startStr));
    calendar.addEventListener("calendar:event-click", (event) => chooseDay(event.detail.event.startStr));
    calendar.addEventListener("calendar:dates-change", (event) => {
        calendarView = event.detail.view.type;
        calendar.querySelectorAll(".fc-daygrid-day").forEach((cell) => {
            cell.classList.toggle("appointment-calendar-selected", cell.dataset.date === calendar.dataset.day);
        });
    });
})();
