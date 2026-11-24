<!-- Preserved live examples for this library section. -->
    <section class="showcase-section" id="badges">
        <h2>5. Reusable Badges</h2>

        <h3>Semantic Colours</h3>
        <div class="showcase-row">
            <?php foreach (['success', 'primary', 'info', 'warning', 'danger', 'neutral', 'purple'] as $color): ?>
                <?= renderBadge(['label' => ucfirst($color), 'color' => $color]) ?>
            <?php endforeach; ?>
        </div>

        <?php
        $badgeGroups = [
            'Appointment Statuses' => ['confirmed', 'completed', 'pending', 'cancelled', 'rescheduled', 'no show'],
            'Payment Statuses' => ['paid', 'unpaid', 'pending', 'refunded'],
            'Availability Statuses' => ['available', 'unavailable', 'busy', 'on leave'],
            'Account Statuses' => ['active', 'inactive', 'suspended', 'verified'],
        ];
        $badgeIcons = [
            'confirmed' => 'circle-check',
            'completed' => 'check-check',
            'pending' => 'clock',
            'cancelled' => 'circle-x',
            'available' => 'check',
            'rescheduled' => 'calendar-clock',
        ];
        ?>
        <?php foreach ($badgeGroups as $heading => $statuses): ?>
            <h3><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h3>
            <div class="showcase-row">
                <?php foreach ($statuses as $status): ?>
                    <?= renderBadge(['status' => $status, 'icon' => $badgeIcons[$status] ?? '']) ?>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <h3>Variants</h3>
        <div class="showcase-row">
            <?php foreach (['soft', 'solid', 'outline'] as $variant): ?>
                <?= renderBadge(['label' => ucfirst($variant), 'color' => 'primary', 'variant' => $variant]) ?>
            <?php endforeach; ?>
        </div>

        <h3>Sizes</h3>
        <div class="showcase-row">
            <?php foreach (['small', 'medium', 'large'] as $size): ?>
                <?= renderBadge(['label' => ucfirst($size), 'size' => $size, 'icon' => 'check', 'dot' => true]) ?>
            <?php endforeach; ?>
        </div>

        <h3>Corner Radius</h3>
        <div class="showcase-row">
            <?php foreach (['small', 'medium', 'full'] as $rounded): ?>
                <?= renderBadge(['label' => ucfirst($rounded), 'rounded' => $rounded, 'color' => 'info']) ?>
            <?php endforeach; ?>
        </div>

        <h3>Custom, Icon and Dot Examples</h3>
        <div class="showcase-row">
            <?= renderBadge(['label' => 'New patient', 'color' => 'info', 'icon' => 'user-round', 'iconPosition' => 'right']) ?>
            <?= renderBadge(['status' => 'available', 'dot' => true]) ?>
            <?= renderBadge(['status' => 'confirmed', 'label' => 'Needs review', 'color' => 'warning']) ?>
            <?= renderBadge(['status' => 'awaiting review']) ?>
        </div>

        <h3>Badges in a Table</h3>
        <?php ob_start(); ?>
        <!-- Sample badges inside table cells within the shared Card. -->
        <table class="showcase-badge-table">
            <caption>Sample appointment and payment statuses</caption>
            <thead>
                <tr><th scope="col">Appointment</th><th scope="col">Status</th><th scope="col">Payment</th></tr>
            </thead>
            <tbody>
                <tr>
                    <th scope="row">General consultation</th>
                    <td><?= renderBadge(['status' => 'confirmed', 'size' => 'small']) ?></td>
                    <td><?= renderBadge(['status' => 'paid', 'size' => 'small']) ?></td>
                </tr>
                <tr>
                    <th scope="row">Follow-up visit</th>
                    <td><?= renderBadge(['status' => 'rescheduled', 'size' => 'small']) ?></td>
                    <td><?= renderBadge(['status' => 'pending', 'size' => 'small']) ?></td>
                </tr>
            </tbody>
        </table>
        <?= renderCard(['content' => ob_get_clean()]) ?>
    </section>
