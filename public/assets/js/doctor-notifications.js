const doctorNotificationLoading = document.querySelector('[data-doctor-notification-loading]');

document.querySelectorAll('[data-doctor-notification-link]').forEach((link) => {
    link.addEventListener('click', (event) => {
        if (!event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            doctorNotificationLoading.hidden = false;
        }
    });
});

window.addEventListener('pageshow', () => {
    doctorNotificationLoading.hidden = true;
});
