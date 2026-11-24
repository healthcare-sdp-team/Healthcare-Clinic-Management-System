<?php

// Dates are fixed so every demonstration opens on the same week.
$events = [
    ['id' => 'demo-1', 'title' => 'Routine consultation', 'start' => '2026-11-24T09:00', 'end' => '2026-11-24T10:00', 'status' => 'confirmed'],
    ['id' => 'demo-2', 'title' => 'Follow-up visit', 'start' => '2026-11-24T11:00', 'end' => '2026-11-24T12:00', 'status' => 'completed'],
    ['id' => 'demo-3', 'title' => 'Initial assessment', 'start' => '2026-11-25T10:00', 'end' => '2026-11-25T11:00', 'status' => 'pending'],
    ['id' => 'demo-4', 'title' => 'Cancelled clinic visit', 'start' => '2026-11-26T09:00', 'end' => '2026-11-26T10:00', 'status' => 'cancelled'],
    ['id' => 'demo-5', 'title' => 'Rescheduled review', 'start' => '2026-11-27T10:00', 'end' => '2026-11-27T11:00', 'status' => 'rescheduled'],
    ['id' => 'demo-6', 'title' => 'Missed appointment', 'start' => '2026-11-27T13:00', 'end' => '2026-11-27T14:00', 'status' => 'no show'],
];
$base = ['initialDate' => '2026-11-24', 'events' => $events];
?>
<!-- Independent calendars share one Standard bundle and stylesheet. -->
<section class="showcase-preview">
    <h2>Monthly appointments · Read only</h2>
    <p>Switch between Month, Week, Day and List. In narrow containers, the calendar starts in List view.</p>
    <?= renderCalendar(['title' => 'Monthly appointments', 'eventClickable' => false] + $base) ?>
</section>
<section class="showcase-preview" data-calendar-demo>
    <h2>Weekly appointments · Interactive</h2>
    <p>Select a time range, open an event, or drag or resize an appointment. Changes stay in this preview.</p>
    <?= renderCalendar([
        'title' => 'Interactive weekly appointments',
        'initialView' => 'timeGridWeek',
        'mobileView' => 'timeGridDay',
        'height' => 560,
        'interactive' => true,
        'draggable' => true,
        'resizable' => true,
        'businessHours' => true,
    ] + $base) ?>
    <p role="status" data-calendar-demo-status>Try selecting a time or clicking an appointment.</p>
</section>
<section class="showcase-preview">
    <h2>Daily doctor availability</h2>
    <p>The shaded grid distinguishes working hours. Green blocks represent fictional availability.</p>
    <?= renderCalendar([
        'title' => 'Daily doctor availability',
        'initialDate' => '2026-11-24',
        'views' => ['timeGridDay'],
        'height' => 440,
        'businessHours' => ['daysOfWeek' => [1, 2, 3, 4, 5], 'startTime' => '09:00', 'endTime' => '17:00'],
        'events' => [
            ['id' => 'availability-am', 'title' => 'Available for consultations', 'start' => '2026-11-24T09:00', 'end' => '2026-11-24T12:00', 'status' => 'available'],
            ['id' => 'availability-pm', 'title' => 'Available for follow-ups', 'start' => '2026-11-24T14:00', 'end' => '2026-11-24T17:00', 'status' => 'available'],
        ],
    ]) ?>
</section>
<section class="showcase-preview">
    <h2>List view</h2>
    <?= renderCalendar(['title' => 'Appointment list', 'views' => ['listWeek']] + $base) ?>
</section>
<section class="showcase-preview">
    <h2>Empty schedule</h2>
    <?= renderCalendar(['title' => 'Empty schedule', 'initialDate' => '2026-11-24', 'views' => ['listWeek']]) ?>
</section>
<script>
    // Show interaction details as text. The demonstration keeps no stored records.
    const calendarDemo = document.querySelector("[data-calendar-demo]");
    const calendarFeedback = calendarDemo.querySelector("[data-calendar-demo-status]");
    calendarDemo.addEventListener("calendar:select", ({ detail }) => {
        calendarFeedback.textContent = "Selected: " + detail.startStr + " to " + detail.endStr;
    });
    ["event-click", "event-drop", "event-resize"].forEach((name) => {
        calendarDemo.addEventListener("calendar:" + name, ({ detail }) => {
            calendarFeedback.textContent = detail.event.title + " (" + detail.event.extendedProps.status
                + ") · " + detail.event.startStr + (detail.event.endStr ? " to " + detail.event.endStr : "");
        });
    });
</script>
