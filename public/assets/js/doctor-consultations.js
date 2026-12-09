(() => {
    const startDialog = document.querySelector("[data-start-dialog]");
    if (startDialog?.showModal) {
        const panel = document.querySelector("[data-start-panel]");
        startDialog.append(panel);
        startDialog.addEventListener("cancel", event => {
            event.preventDefault();
            window.location.assign(panel.querySelector("[data-start-cancel]").href);
        });
        startDialog.showModal();
    }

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

    medicines.addEventListener("click", event => {
        const remove = event.target.closest("[data-remove-medicine]");
        if (!remove) return;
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
    window.addEventListener("pageshow", () => {
        submitting = false;
        form.querySelector("[data-consultation-status]").textContent = "";
    });
    window.addEventListener("beforeunload", event => {
        if (submitting || (!form.hasAttribute("data-unsaved") && snapshot() === initial)) return;
        event.preventDefault();
        event.returnValue = "";
    });
    updateMedicineLimit();
})();
