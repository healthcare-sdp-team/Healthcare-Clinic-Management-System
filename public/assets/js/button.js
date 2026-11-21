function setButtonLoading(button, loading = true) {
    if (!button) return;

    button.setAttribute(
        "aria-busy",
        loading ? "true" : "false"
    );

    button.disabled = loading;
}

// Make function available to other scripts
window.setButtonLoading = setButtonLoading;