// Receptionist module: confirmation before destructive form posts, and opening a booking from the schedule calendar.
document.addEventListener("submit", (event) => {
    const message = event.target.closest("form[data-confirm]")?.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});

document.addEventListener("calendar:event-click", (event) => {
    const url = event.detail?.event?.extendedProps?.info?.url;
    // Only follow links inside this module.
    if (typeof url === "string" && url.startsWith("/receptionist/")) window.location.assign(url);
});
