<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Load sample doctor information.
$doctors = require __DIR__ . '/../../app/data/patient-doctors.php';

// Validate doctor ID.
$doctorId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

$selectedDoctor = null;

if ($doctorId !== false && $doctorId !== null) {

    foreach ($doctors as $doctor) {

        if ($doctor['id'] === $doctorId) {

            $selectedDoctor = $doctor;

            break;
        }
    }
}

// Set page information.
$pageTitle = 'Book Appointment';

$pageDescription =
    'Select your preferred consultation date and session.';

if ($selectedDoctor === null) {

    http_response_code(404);

    $pageTitle = 'Doctor Not Found';

    $pageDescription =
        'The selected doctor is unavailable.';
}

// Use the clinic's local timezone.
$timezone = new DateTimeZone('Asia/Colombo');

$today = new DateTimeImmutable('today', $timezone);

$minimumDate = $today->format('Y-m-d');

$maximumDate = $today->modify('+30 days')->format('Y-m-d');

ob_start();

?>

<div class="patient-dashboard">

    <div class="doctor-detail-navigation">

        <a
            href="<?= $selectedDoctor !== null
                ? '/patient/doctor-profile.php?id=' . (int) $selectedDoctor['id']
                : '/patient/doctors.php' ?>"
            class="doctor-back-link"
        >

            <i data-lucide="arrow-left"></i>

            <?= $selectedDoctor !== null
                ? 'Back to Doctor Profile'
                : 'Back to Doctors' ?>

        </a>

    </div>

    <?php if ($selectedDoctor === null): ?>

        <div class="doctor-empty">

            <i data-lucide="user-round-x"></i>

            <h3>Doctor not found</h3>

            <p>
                Please select a valid doctor before booking
                an appointment.
            </p>

            <a
                href="/patient/doctors.php"
                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md"
            >

                <span class="ui-btn__text">
                    Find Doctors
                </span>

            </a>

        </div>

    <?php else: ?>

        <!-- Selected Doctor -->

        <section class="booking-doctor-card">

            <div class="doctor-avatar">

                <i data-lucide="stethoscope"></i>

            </div>

            <div class="booking-doctor-info">

                <h2>
                    <?= dashboardEscape($selectedDoctor['name']) ?>
                </h2>

                <p class="doctor-specialisation">

                    <?= dashboardEscape(
                        $selectedDoctor['specialisation']
                    ) ?>

                </p>

                <p class="booking-clinic">

                    <i data-lucide="map-pin"></i>

                    <?= dashboardEscape($selectedDoctor['clinic']) ?>

                </p>

            </div>

            <div class="booking-doctor-fee">

                <small>Consultation Fee</small>

                <strong>

                    Rs. <?= number_format(
                        $selectedDoctor['fee'],
                        2
                    ) ?>

                </strong>

            </div>

        </section>

        <!-- Appointment Booking Form -->

        <form id="appointment-form">

            <div class="booking-grid">

                <!-- Appointment Details -->

                <section class="booking-card">

                    <h2>Appointment Details</h2>

                    <p class="booking-description">
                        Choose your preferred consultation
                        date and session.
                    </p>

                    <div class="booking-field">

                        <label for="appointment-date">
                            Appointment Date
                            <span class="booking-required">*</span>
                        </label>

                        <input
                            type="date"
                            id="appointment-date"
                            name="appointment_date"
                            min="<?= dashboardEscape($minimumDate) ?>"
                            max="<?= dashboardEscape($maximumDate) ?>"
                            required
                        >

                        <small>
                            Select a date within the next 30 days.
                        </small>

                    </div>

                    <div class="booking-field">

                        <label for="appointment-session">
                            Consultation Session
                            <span class="booking-required">*</span>
                        </label>

                        <select
                            id="appointment-session"
                            name="appointment_session"
                            required
                            disabled
                        >

                            <option value="">
                                Select a date first
                            </option>

                        </select>

                        <small id="session-message"
                               aria-live="polite">

                            Available sessions will be displayed
                            after selecting a date.

                        </small>

                    </div>

                    <div class="booking-field">

                        <label for="visit-reason">
                            Reason for Visit (Optional)
                        </label>

                        <textarea
                            id="visit-reason"
                            name="visit_reason"
                            rows="4"
                            maxlength="500"
                            placeholder="Enter your reason for consultation"
                        ></textarea>

                        <small id="reason-count">
                            0 / 500 characters
                        </small>

                    </div>

                    <!-- Regular Consultation Schedule -->

                    <div class="booking-schedule">

                        <h3>Regular Consultation Schedule</h3>

                        <?php foreach (
                            $selectedDoctor['sessions'] as $session
                        ): ?>

                            <div class="booking-schedule-item">

                                <i data-lucide="calendar-days"></i>

                                <div>

                                    <strong>

                                        <?= dashboardEscape(
                                            $session['day']
                                        ) ?>

                                    </strong>

                                    <p>

                                        <?= dashboardEscape(
                                            $session['time']
                                        ) ?>

                                    </p>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </section>

                <!-- Booking Summary -->

                <section class="booking-card booking-summary">

                    <h2>Booking Summary</h2>

                    <p class="booking-description">
                        Review your appointment information.
                    </p>

                    <div class="booking-summary-item">

                        <span>Doctor</span>

                        <strong>

                            <?= dashboardEscape(
                                $selectedDoctor['name']
                            ) ?>

                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Specialisation</span>

                        <strong>

                            <?= dashboardEscape(
                                $selectedDoctor['specialisation']
                            ) ?>

                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Clinic</span>

                        <strong>

                            <?= dashboardEscape(
                                $selectedDoctor['clinic']
                            ) ?>

                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Appointment Date</span>

                        <strong id="summary-date">
                            Not selected
                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Consultation Session</span>

                        <strong id="summary-session">
                            Not selected
                        </strong>

                    </div>

                    <div class="booking-total">

                        <span>Consultation Fee</span>

                        <strong>

                            Rs. <?= number_format(
                                $selectedDoctor['fee'],
                                2
                            ) ?>

                        </strong>

                    </div>

                    <?= renderButton([
                        'text' => 'Preview Appointment',
                        'id' => 'preview-appointment',
                        'type' => 'submit',
                        'variant' => 'primary',
                        'size' => 'large',
                        'fullWidth' => true,
                        'disabled' => true,
                    ]) ?>

                    <a
                        href="/patient/doctor-profile.php?id=<?= (int) $selectedDoctor['id'] ?>"
                        class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--full"
                    >

                        <span class="ui-btn__text">
                            Cancel
                        </span>

                    </a>

                    <div class="booking-notice">

                        <i data-lucide="info"></i>

                        <p>
                            This is a development preview.
                            No appointment or payment will
                            be processed.
                        </p>

                    </div>

                </section>

            </div>

        </form>

        <!-- Appointment Preview -->

        <section
            id="appointment-preview"
            class="booking-preview"
            hidden
        >

            <div class="booking-preview-icon">

                <i data-lucide="clipboard-check"></i>

            </div>

            <h2>Appointment Preview Ready</h2>

            <p>
                Please review your selected appointment details.
            </p>

            <div class="booking-preview-details">

                <div>

                    <span>Doctor</span>

                    <strong>

                        <?= dashboardEscape(
                            $selectedDoctor['name']
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Appointment Date</span>

                    <strong id="preview-date"></strong>

                </div>

                <div>

                    <span>Consultation Session</span>

                    <strong id="preview-session"></strong>

                </div>

                <div>

                    <span>Reason for Visit</span>

                    <strong id="preview-reason"></strong>

                </div>

                <div>

                    <span>Consultation Fee</span>

                    <strong>

                        Rs. <?= number_format(
                            $selectedDoctor['fee'],
                            2
                        ) ?>

                    </strong>

                </div>

            </div>

            <p class="booking-preview-note">

                Preview only. Your appointment has not
                been saved or confirmed.

            </p>

            <?= renderButton([
                'text' => 'Edit Appointment',
                'id' => 'edit-appointment',
                'type' => 'button',
                'variant' => 'outline',
            ]) ?>

        </section>

        <p class="patient-demo-note">

            Consultation sessions and fees are displayed
            using sample data for development purposes.

        </p>

    <?php endif; ?>

</div>

<?php $content = ob_get_clean(); ?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>
        <?= dashboardEscape($pageTitle) ?> | Healthcare Clinic
    </title>

    <link rel="stylesheet" href="/assets/css/theme.css">

    <link rel="stylesheet" href="/assets/css/components.css">

    <link rel="stylesheet" href="/assets/css/layout.css">

    <link rel="stylesheet" href="/assets/css/patient.css">

    <script defer
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js">
    </script>

    <script defer src="/assets/js/layout.js"></script>

</head>

<body>

<?= renderDashboardLayout([

    'role' => 'patient',

    'navigation' => [
        [
            'label' => 'Patient Portal',

            'children' => [
                [
                    'id' => 'dashboard',
                    'label' => 'Dashboard',
                    'icon' => 'layout-dashboard',
                    'url' => '/patient/index.php',
                ],
                [
                    'id' => 'doctors',
                    'label' => 'Find Doctors',
                    'icon' => 'stethoscope',
                    'url' => '/patient/doctors.php',
                ],
                [
                    'id' => 'appointments',
                    'label' => 'My Appointments',
                    'icon' => 'calendar',
                    'url' => '/patient/appointments.php',
                ],
            ],
        ],
    ],

    'activePage' => 'doctors',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Find Doctors'],
        ['label' => 'Book Appointment'],
    ],

    'user' => [
        'name' => 'Patient',
        'roleLabel' => 'Patient',
    ],

    'showSidebarUser' => true,

    'notifications' => true,

    'content' => $content,

]) ?>

<script>

document.addEventListener('DOMContentLoaded', () => {

    window.lucide?.createIcons();

});

</script>

<?php if ($selectedDoctor !== null): ?>

<script>

document.addEventListener('DOMContentLoaded', () => {

    const sessions = <?= json_encode(
        $selectedDoctor['sessions'],
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_THROW_ON_ERROR
    ) ?>;

    const form = document.getElementById(
        'appointment-form'
    );

    const dateInput = document.getElementById(
        'appointment-date'
    );

    const sessionInput = document.getElementById(
        'appointment-session'
    );

    const sessionMessage = document.getElementById(
        'session-message'
    );

    const reasonInput = document.getElementById(
        'visit-reason'
    );

    const previewButton = document.getElementById(
        'preview-appointment'
    );

    const preview = document.getElementById(
        'appointment-preview'
    );

    const summaryDate = document.getElementById(
        'summary-date'
    );

    const summarySession = document.getElementById(
        'summary-session'
    );

    const days = [
        'Sunday',
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday'
    ];

    function formatDate(value) {

        if (!value) {

            return 'Not selected';
        }

        const date = new Date(value + 'T00:00:00');

        return date.toLocaleDateString('en-GB', {
            day: '2-digit',
            month: 'long',
            year: 'numeric'
        });
    }

    function updatePreviewButton() {

        previewButton.disabled =
            !dateInput.value ||
            !dateInput.validity.valid ||
            !sessionInput.value ||
            sessionInput.disabled;
    }

    function updateSessions() {

        sessionInput.innerHTML = '';

        sessionInput.disabled = true;

        summaryDate.textContent = formatDate(
            dateInput.value
        );

        summarySession.textContent = 'Not selected';

        preview.hidden = true;

        if (!dateInput.value || !dateInput.validity.valid) {

            sessionInput.add(
                new Option('Select a valid date', '')
            );

            sessionMessage.textContent =
                'Please select a valid appointment date.';

            updatePreviewButton();

            return;
        }

        const selectedDate = new Date(
            dateInput.value + 'T00:00:00'
        );

        const selectedDay = days[selectedDate.getDay()];

        const availableSessions = sessions.filter(
            session => session.day === selectedDay
        );

        if (availableSessions.length === 0) {

            sessionInput.add(
                new Option('No sessions available', '')
            );

            sessionMessage.textContent =
                'The doctor has no regular consultation sessions on ' +
                selectedDay + '.';

            sessionMessage.classList.add(
                'booking-error-text'
            );

            updatePreviewButton();

            return;
        }

        sessionInput.add(
            new Option('Select consultation session', '')
        );

        availableSessions.forEach(session => {

            sessionInput.add(
                new Option(session.time, session.time)
            );

        });

        sessionInput.disabled = false;

        sessionMessage.classList.remove(
            'booking-error-text'
        );

        sessionMessage.textContent =
            'Regular consultation sessions for ' +
            selectedDay + '.';

        updatePreviewButton();
    }

    dateInput.addEventListener('change', updateSessions);

    sessionInput.addEventListener('change', () => {

        summarySession.textContent =
            sessionInput.value || 'Not selected';

        preview.hidden = true;

        updatePreviewButton();

    });

    reasonInput.addEventListener('input', () => {

        document.getElementById(
            'reason-count'
        ).textContent =
            reasonInput.value.length + ' / 500 characters';

        preview.hidden = true;

    });

    form.addEventListener('submit', event => {

        event.preventDefault();

        if (!form.checkValidity() ||
            !dateInput.value ||
            !sessionInput.value ||
            sessionInput.disabled) {

            form.reportValidity();

            return;
        }

        const selectedDate = new Date(
            dateInput.value + 'T00:00:00'
        );

        const selectedDay = days[selectedDate.getDay()];

        const validSession = sessions.some(
            session =>
                session.day === selectedDay &&
                session.time === sessionInput.value
        );

        if (!validSession) {

            updateSessions();

            return;
        }

        document.getElementById(
            'preview-date'
        ).textContent = formatDate(dateInput.value);

        document.getElementById(
            'preview-session'
        ).textContent = sessionInput.value;

        document.getElementById(
            'preview-reason'
        ).textContent =
            reasonInput.value.trim() || 'Not provided';

        preview.hidden = false;

        preview.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });

    });

    document.getElementById(
        'edit-appointment'
    ).addEventListener('click', () => {

        preview.hidden = true;

        dateInput.focus();

        form.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });

    });

    // Initialise the form, including restored browser values.
    updateSessions();

});

</script>

<?php endif; ?>

</body>
</html>