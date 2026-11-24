<?php

$specimens = [
    ['Font family', 'p', '<p>Inter · Healthcare Clinic Management System</p>'],
    ['Hero heading', 'p', '<p class="type-display">Better care, smarter management.</p>'],
    ['Page heading', 'p', '<p class="type-page">Appointments</p>'],
    ['Section heading', 'p', '<p class="type-section">Upcoming visits</p>'],
    ['Card heading', 'p', '<p class="type-card">Today’s schedule</p>'],
    ['Body text', 'p', '<p>Review upcoming appointments and clinic availability.</p>'],
    ['Supporting text', 'p', '<p class="type-support">All appointment times are shown in clinic time.</p>'],
    ['Form label', 'label', '<label for="type-email">Email address</label>'],
    ['Input text', 'input', '<input id="type-email" type="email" value="care@example.com">'],
    ['Button text', 'button', renderButton(['text' => 'View appointments', 'variant' => 'primary'])],
    ['Status badge', '.ui-badge', renderBadge(['status' => 'confirmed'])],
    ['Dashboard statistic', '.ui-stat-card__value', renderStatCard(['label' => 'Appointments', 'value' => '1,284'])],
    ['Validation message', 'p', '<p class="auth-error">Enter a valid email address.</p>'],
    ['Caption', 'p', '<p class="type-caption">Updated <time datetime="08:30">08:30</time></p>'],
];

$specimens[] = ['Table heading', 'th', renderTable([
    'columns' => [['key' => 'time', 'label' => 'Appointment time']],
    'rows' => [],
])];
$specimens[] = ['Table content', 'tbody td', renderTable([
    'columns' => [['key' => 'total', 'label' => 'Appointment count', 'type' => 'number', 'alignment' => 'right']],
    'rows' => [['id' => 'type-example', 'total' => 1284]],
])];

$weights = ['regular' => 400, 'medium' => 500, 'semibold' => 600, 'bold' => 700, 'extrabold' => 800];
?>
<section class="showcase-section" aria-labelledby="type-specimens">
    <h2 id="type-specimens">Text styles</h2>
    <p class="type-support">Measurements reflect the current viewport.</p>
    <div class="showcase-type-grid">
        <?php foreach ($specimens as [$name, $selector, $markup]): ?>
            <section class="showcase-type-specimen auth-form" data-type-specimen="<?= $e($selector) ?>">
                <h3><?= $e($name) ?></h3>
                <div class="showcase-type-example"><?= $markup ?></div>
                <p class="type-caption type-numeric" data-type-metrics></p>
            </section>
        <?php endforeach; ?>
    </div>
</section>
<section class="showcase-section" aria-labelledby="type-weights">
    <h2 id="type-weights">Font weights</h2>
    <div class="showcase-type-grid">
        <?php foreach ($weights as $name => $value): ?>
            <div class="showcase-type-specimen" data-type-specimen=".showcase-type-weight">
                <p class="showcase-type-weight" style="font-weight: var(--font-weight-<?= $e($name) ?>)"><?= $e(ucfirst($name)) ?> <?= $value ?></p>
                <p class="type-caption type-numeric" data-type-metrics></p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

