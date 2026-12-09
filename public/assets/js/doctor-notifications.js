const doctorNotificationLoading = document.querySelector('[data-doctor-notification-loading]');

document.addEventListener('submit', (event) => {
    if (event.target.matches('[data-doctor-notification-action]')) {
        doctorNotificationLoading.hidden = false;
    }
});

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
