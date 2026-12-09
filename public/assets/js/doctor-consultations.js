(() => {
    const form = document.querySelector("[data-consultation-editor]");
    if (!form) return;

    const medicines = form.querySelector("[data-medicines]");
    const add = form.querySelector("[data-add-medicine]");
    const medicineStatus = form.querySelector("[data-medicine-status]");
    let index = medicines.children.length;
    const snapshot = () => JSON.stringify([...new FormData(form)].filter(([name]) => name !== "publish"));
    const initial = snapshot();
    let submitting = false;

    function updateMedicineLimit() {
        add.disabled = medicines.children.length >= 30;
        medicineStatus.textContent = add.disabled ? "Maximum of 30 medicines reached." : "";
    }

    add.addEventListener("click", () => {
        const row = form.querySelector("template").content.cloneNode(true);
        const inputs = row.querySelectorAll("input");
        inputs.forEach(input => { input.name = input.name.replace("[new]", "[" + index + "]"); });
        index++;
        medicines.append(row);
        window.lucide?.createIcons();
        inputs[0].focus();
        updateMedicineLimit();
    });

    medicines.addEventListener("click", async event => {
        const remove = event.target.closest("[data-remove-medicine]");
        if (!remove) return;
        if (window.ClinicAlerts && !(await ClinicAlerts.confirm(
            "Remove this medicine from the draft?", "Remove medicine"
        )).isConfirmed) return;
        remove.closest("[data-medicine]").remove();
        updateMedicineLimit();
        add.focus();
    });

    form.addEventListener("submit", event => {
        queueMicrotask(() => {
            if (event.defaultPrevented) return;
            submitting = true;
            form.querySelector("[data-consultation-status]").textContent = "Saving…";
        });
    });
    document.addEventListener("submit", (event) => {
        if (!event.defaultPrevented && event.target.matches('form[action="/auth/logout.php"]')) {
            submitting = true;
        }
    });
    window.addEventListener("pageshow", () => {
        submitting = false;
        form.querySelector("[data-consultation-status]").textContent = "";
    });
    const hasUnsavedChanges = () => form.hasAttribute("data-unsaved") || snapshot() !== initial;
    document.addEventListener("click", async (event) => {
        const link = event.target.closest("a[href]");
        if (!window.ClinicAlerts || !link || link.origin !== location.origin || link.target || link.hasAttribute("download")
            || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || (link.pathname === location.pathname && link.search === location.search)
            || submitting || !hasUnsavedChanges()) return;
        event.preventDefault();
        const result = await ClinicAlerts.confirm("Discard unsaved consultation changes?", "Discard changes", {
            cancelButtonText: "Keep editing"
        });
        if (!result.isConfirmed) return;
        submitting = true;
        location.assign(link.href);
    });
    window.addEventListener("beforeunload", event => {
        if (submitting || !hasUnsavedChanges()) return;
        event.preventDefault();
        event.returnValue = "";
    });
    updateMedicineLimit();
})();
