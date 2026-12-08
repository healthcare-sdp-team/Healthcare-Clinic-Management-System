<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';

$account = requireAccount('patient');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD', true, 405);
    exit('Method not allowed.');
}
if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['patient_ui_flash'])) {
    AuthService::csrf();
    session_write_close();
}

// Each answer can link to an existing Patient workflow.
$topics = [
    'support' => ['Support & Contact', [
        ['How do I submit a support request?', 'Use the Submit Support Request page to send a general inquiry, complaint, feedback, or appointment-related request. You will receive a unique reference number.', 'Submit Support Request', '/patient/submit-support-request.php'],
        ['How do I view my support requests?', 'Open My Support Requests to see all your submitted requests, their status, and any clinic responses.', 'My Support Requests', '/patient/my-support-requests.php'],
        ['What types of support requests can I submit?', 'You can submit General Inquiries, Complaints, Feedback, and Appointment-related Requests. Select the appropriate type when submitting.', 'Submit Support Request', '/patient/submit-support-request.php'],
    ]],
    'account' => ['Account & Profile', [
        ['Where can I see my profile?', 'Open My Profile to view your personal details and appointment preferences.', 'My Profile', '/patient/profile.php'],
        ['How do I change my contact details?', 'If profile editing is available, use Edit Profile to update supported fields such as your phone number and address. Your account identity is managed separately.', 'My Profile', '/patient/profile.php'],
        ['Do saved appointment preferences limit what I can book?', 'No. A preferred clinic or service is an optional starting point. You can still book another eligible clinic or service.', 'My Profile', '/patient/profile.php'],
    ]],
    'appointments' => ['Appointments', [
        ['How do I book an appointment?', 'Find a doctor, open the booking page, and choose an available clinic, service, date and time. Review the booking before confirming.', 'Find Doctors', '/patient/doctors.php'],
        ['How do I find an existing appointment?', 'In My Appointments, search by reference, doctor, service or clinic. You can also filter by status or dates, then open the matching appointment details.', 'My Appointments', '/patient/appointments.php'],
        ['How do I reschedule or cancel an appointment?', 'Open the appointment details. If the appointment is eligible, use the available reschedule or cancellation action. If there is an active doctor proposal, review it before trying to reschedule yourself.', 'My Appointments', '/patient/appointments.php'],
    ]],
    'doctors' => ['Doctors & Healthcare Services', [
        ['Where can I browse healthcare services?', 'Healthcare Services lists eligible services and clinics. Use its filters to narrow the list and follow a service link to find matching doctors.', 'Healthcare Services', '/patient/services.php'],
        ['How can I find a doctor by specialty?', 'Use the specialisation filter in Find Doctors. You can combine it with clinic and service filters.', 'Find Doctors', '/patient/doctors.php'],
        ['Why do I see no available times?', 'Availability depends on the doctor, clinic, service and date. If no slot is listed, try another eligible date or doctor. If availability is unavailable, try again later.', 'Find Doctors', '/patient/doctors.php'],
    ]],
    'notifications' => ['Notifications & Reminders', [
        ['Where do I see my notifications?', 'Open Notifications from the sidebar or the bell in the topbar. Use All, Unread or Read to change the list.', 'Notifications', '/patient/notifications.php'],
        ['Can I open an appointment from a notification?', 'When a notification links to an appointment you can access, select View Appointment Details. You can also find the appointment under My Appointments.', 'Notifications', '/patient/notifications.php'],
        ['Where do I set my reminder preferences?', 'Automatic reminders are enabled for eligible upcoming appointments that are pending or confirmed. If you have reminders turned on, your saved lead time in My Profile determines when an appointment becomes eligible for a reminder. Use the appointment preferences editor to change those settings. Generated reminders appear in Notifications.', 'My Profile', '/patient/profile.php'],
    ]],
    'consultations' => ['Consultations', [
        ['Where can I find my consultation history?', 'Open Consultations to see records that have been made available to you. Select a consultation to read its details.', 'Consultations', '/patient/consultations.php'],
        ['Where can I read a consultation summary?', 'Open the consultation details to see the published summary and any advice or follow-up information included in that record.', 'Consultations', '/patient/consultations.php'],
        ['Where do I see prescriptions from a consultation?', 'Open the consultation details. If prescription information is available for that record, it appears there.', 'Consultations', '/patient/consultations.php'],
    ]],
    'privacy' => ['Privacy & Security', [
        ['Who can see my records in the Patient Portal?', 'Your Patient Portal session shows records associated with your account. Signing in with your own account is required to view them.', null, null],
        ['How do I sign out on a shared device?', 'Open the profile menu in the topbar and choose Log out when you finish. Close the browser window on a shared device.', null, null],
        ['Why was I asked to sign in again?', 'A Patient session can expire. Sign in again before reopening your account or appointment details.', null, null],
    ]],
];

ob_start();
?>
<section class="patient-support" aria-label="Patient support resources">
    <div class="patient-support__header">
        <p class="patient-support__lead">Find answers, submit requests, or view your support history.</p>

        <nav class="patient-support__actions" aria-label="Support actions">
            <a href="/patient/submit-support-request.php" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                <i data-lucide="message-square-plus" aria-hidden="true"></i>
                <span>Submit Support Request</span>
            </a>
            <a href="/patient/my-support-requests.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                <i data-lucide="folder-open" aria-hidden="true"></i>
                <span>My Support Requests</span>
            </a>
        </nav>
    </div>

    <h2 id="support-faq-heading">Frequently Asked Questions</h2>
    <div id="support-filters" class="patient-support__filters" hidden>
        <label for="support-search">Search FAQs
            <input type="search" id="support-search" maxlength="200" placeholder="Search questions and answers">
        </label>
        <label for="support-category">Category
            <select id="support-category">
                <option value="">All categories</option>
                <?php foreach ($topics as $key => [$label]): ?>
                    <option value="<?= dashboardEscape($key) ?>"><?= dashboardEscape($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="button" id="support-clear" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Clear Filters</button>
    </div>
    <p id="support-count" role="status" aria-atomic="true"></p>
    <p id="support-empty" hidden>No matching FAQs. Try another keyword or clear the filters.</p>
    <?php foreach ($topics as $key => [$label, $entries]): ?>
        <section class="patient-support__topic" data-support-category="<?= dashboardEscape($key) ?>" aria-labelledby="support-topic-<?= dashboardEscape($key) ?>">
            <h3 id="support-topic-<?= dashboardEscape($key) ?>"><?= dashboardEscape($label) ?></h3>
            <?php foreach ($entries as [$question, $answer, $linkLabel, $url]): ?>
                <details class="patient-support__faq">
                    <summary><?= dashboardEscape($question) ?></summary>
                    <div>
                        <p><?= dashboardEscape($answer) ?></p>
                        <?php if ($url !== null): ?>
                            <a href="<?= dashboardEscape($url) ?>"><?= dashboardEscape($linkLabel) ?></a>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</section>
<script>
(() => {
    const filters = document.getElementById('support-filters');
    const search = document.getElementById('support-search');
    const category = document.getElementById('support-category');
    const count = document.getElementById('support-count');
    const empty = document.getElementById('support-empty');
    const topics = Array.from(document.querySelectorAll('[data-support-category]'), topic => ({
        topic,
        entries: Array.from(topic.querySelectorAll('details'), entry => ({
            entry,
            text: entry.textContent.toLowerCase(),
        })),
    }));

    function update() {
        const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        let total = 0;
        for (const { topic, entries } of topics) {
            const inCategory = category.value === '' || topic.dataset.supportCategory === category.value;
            let matches = 0;
            for (const { entry, text } of entries) {
                const visible = inCategory && words.every(word => text.includes(word));
                entry.hidden = !visible;
                if (visible) matches++;
            }
            topic.hidden = matches === 0;
            total += matches;
        }
        count.textContent = total + (total === 1 ? ' matching FAQ' : ' matching FAQs');
        empty.hidden = total !== 0;
    }

    search.addEventListener('input', update);
    category.addEventListener('change', update);
    document.getElementById('support-clear').addEventListener('click', () => {
        search.value = '';
        category.value = '';
        update();
        search.focus();
    });
    filters.hidden = false;
    update();
})();
</script>
<?php $content = ob_get_clean(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Support Centre | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'support',
    'pageTitle' => 'Support Centre',
    'pageDescription' => 'Find answers about using the Patient Portal.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Support Centre'],
    ],
    'content' => $content,
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
