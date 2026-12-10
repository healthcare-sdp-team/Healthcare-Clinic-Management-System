(() => {
    if (!window.Swal) return;

    const modal = Swal.mixin({
        customClass: { popup: "clinic-alert" },
        confirmButtonColor: "#2563eb",
        cancelButtonColor: "#475569",
        confirmButtonText: "Close",
        allowOutsideClick: false,
        heightAuto: false
    });
    const toast = modal.mixin({
        toast: true,
        position: "top-end",
        showConfirmButton: false,
        showCloseButton: true,
        timer: 4500,
        timerProgressBar: true,
        didOpen: (popup) => {
            popup.addEventListener("pointerenter", Swal.stopTimer);
            popup.addEventListener("pointerleave", Swal.resumeTimer);
            popup.addEventListener("focusin", Swal.stopTimer);
            popup.addEventListener("focusout", Swal.resumeTimer);
        }
    });

    let active = false;
    let navigating = false;
    const replaying = new WeakSet();
    const pending = new WeakSet();

    async function show(options, notification = false) {
        if (active || navigating) return { isConfirmed: false };
        active = !notification;
        try {
            return await (notification ? toast : modal).fire(options);
        } finally {
            if (!notification) active = false;
        }
    }

    function notify(options) {
        return show({
            ...options,
            showCloseButton: false,
            allowEscapeKey: false,
            didOpen: () => {}
        }, true);
    }

    function confirm(title, label, options = {}) {
        return show({
            titleText: title,
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: label,
            cancelButtonText: "Cancel",
            focusCancel: true,
            ...options
        });
    }

    function loading(title) {
        modal.fire({
            titleText: title,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
        });
    }

    function reasonOptions(field) {
        if (!field) return {};
        return {
            input: field.tagName === "TEXTAREA" ? "textarea" : "text",
            inputLabel: field.dataset.alertInput,
            inputValue: field.value,
            inputAttributes: { maxlength: String(field.maxLength) },
            focusCancel: false,
            inputValidator: (value) => {
                if ((field.required || field.dataset.alertRequired === "true") && !value.trim()) {
                    return "Enter a reason to continue.";
                }
            }
        };
    }

    function submit(form, button) {
        replaying.add(form);
        try {
            form.requestSubmit(button || undefined);
        } finally {
            replaying.delete(form);
        }
    }

    function confirmationSource(form, button) {
        if (button?.dataset.confirm) return button;
        if (form.dataset.confirm) return form;
        return null;
    }

    function prepareReason(field) {
        field.closest("[data-alert-input-wrap]").hidden = true;
        // Validate required reasons in the dialog before the form is replayed.
        field.addEventListener("invalid", (event) => event.preventDefault());
    }

    document.addEventListener("submit", async (event) => {
        const form = event.target;
        const button = event.submitter;
        if (navigating || pending.has(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        if (replaying.has(form)) return;

        const source = confirmationSource(form, button);
        const logout = form.matches('form[action="/auth/logout.php"][method="post"]');
        if (!source && !logout) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        pending.add(form);
        const field = form.querySelector("[data-alert-input]");
        const result = await confirm(logout ? "Log out of your account?" : source.dataset.confirm,
            logout ? "Log out" : (source.dataset.confirmLabel || button?.textContent.trim() || "Continue"), {
                ...reasonOptions(field),
                ...(source?.hasAttribute("data-confirm-danger") ? { confirmButtonColor: "#b91c1c" } : {})
            });
        pending.delete(form);
        if (!result.isConfirmed) return;
        if (field) {
            field.value = result.value;
            if (field.dataset.alertRequired === "true") field.required = true;
        }
        const checkbox = form.dataset.alertCheck && form.elements.namedItem(form.dataset.alertCheck);
        if (checkbox) checkbox.checked = true;
        submit(form, button);
        if (field?.dataset.alertRequired === "true") field.required = false;
        if (checkbox && !navigating) checkbox.checked = false;
    }, true);

    document.addEventListener("submit", (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.hasAttribute("data-alert-inline-loading")
            || (form.method !== "post" && !form.dataset.alertLoading)) return;
        navigating = true;
        const title = form.dataset.alertLoading
            || (form.matches('form[action="/auth/logout.php"]') ? "Logging out…" : "Saving changes…");
        loading(title);
    });

    window.addEventListener("pageshow", (event) => {
        if (!event.persisted) return;
        if (navigating) Swal.close();
        navigating = false;
    });

    window.ClinicAlerts = { confirm, notify };

    document.addEventListener("DOMContentLoaded", async () => {
        for (const field of document.querySelectorAll("form[data-confirm] [data-alert-input]")) {
            if (field.required) {
                field.dataset.alertRequired = "true";
                field.required = false;
            }
            prepareReason(field);
        }
        for (const form of document.querySelectorAll("form[data-alert-check]")) {
            form.elements.namedItem(form.dataset.alertCheck).required = false;
            form.querySelector("[data-alert-check-wrap]").hidden = true;
        }

        const messages = [...document.querySelectorAll("[data-alert-feedback]")];
        for (const message of messages) message.hidden = true;
        const routine = [];
        for (const message of messages) {
            if (message.dataset.alertFeedback === "toast") {
                routine.push(message.textContent.trim());
                continue;
            }
            if (message.dataset.alertDuration) {
                notify({
                    icon: message.dataset.alertFeedback,
                    titleText: message.dataset.alertTitle || "",
                    text: message.textContent.trim(),
                    timer: Number(message.dataset.alertDuration)
                });
                continue;
            }
            await show({
                icon: message.dataset.alertFeedback,
                titleText: message.dataset.alertTitle || "",
                text: message.textContent.trim(),
                confirmButtonText: message.dataset.alertClose || "Close"
            });
        }

        const panel = document.querySelector("[data-alert-panel]");
        if (panel) {
            const form = panel.querySelector("form");
            const field = form.querySelector("[data-alert-input]");
            const back = form.querySelector("[data-alert-back]");
            const button = form.querySelector('[type="submit"]');
            panel.hidden = true;
            const result = await confirm(panel.querySelector("h2").textContent.trim(), button.textContent.trim(), {
                text: [...panel.querySelectorAll("[data-alert-description]")]
                    .map((description) => description.textContent.trim()).join("\n"),
                cancelButtonText: back.textContent.trim(),
                ...(panel.hasAttribute("data-confirm-danger") ? { confirmButtonColor: "#b91c1c" } : {}),
                ...reasonOptions(field)
            });
            if (result.isConfirmed) {
                if (field) field.value = result.value;
                submit(form, button);
                if (!navigating) panel.hidden = false;
            } else {
                window.location.assign(back.href);
            }
        } else if (routine.length) {
            show({ icon: "success", text: [...new Set(routine)].join("\n") }, true);
        }
    });
})();
