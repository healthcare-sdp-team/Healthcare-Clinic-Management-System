<!-- Preserved live examples for this library section. -->
    <section class="showcase-section" id="cards">

        <h2>3. Reusable Card Components</h2>


        <!-- 3.1 Default Card -->

        <h3>3.1 Default Card</h3>

        <?= renderCard([
            'content' => '
                <h3>Patient Information</h3>
                <p>
                    Manage patient details and appointments.
                </p>
            ',
            'variant' => 'default',
            'padding' => 'medium',
            'rounded' => 'lg',
            'shadow' => 'md',
            'glow' => false
        ]) ?>


        <!-- 3.2 Gradient Card -->

        <h3>3.2 Gradient Card</h3>

        <?= renderCard([
            'content' => '
                <h3>Upcoming Appointments</h3>
                <p>
                    View and manage scheduled consultations.
                </p>
            ',
            'variant' => 'gradient',
            'padding' => 'medium',
            'rounded' => 'xl',
            'shadow' => 'lg',
            'glow' => true,
            'accentTop' => true
        ]) ?>


        <!-- 3.3 Minimal Card -->

        <h3>3.3 Minimal Card</h3>

        <?= renderCard([
            'content' => '
                <h3>Clinic Services</h3>
                <p>
                    Explore available healthcare services.
                </p>
            ',
            'variant' => 'minimal',
            'padding' => 'small',
            'rounded' => 'md',
            'shadow' => 'none',
            'glow' => false,
            'hover' => false
        ]) ?>


        <!-- 3.4 Statistics Example Card -->

        <h3>3.4 Statistics Example Card</h3>

        <?= renderCard([
            'content' => '
                <p>Total Appointments</p>
                <h2 style="color: var(--primary);">128</h2>
                <p>Sample dashboard data</p>
            ',
            'variant' => 'gradient',
            'padding' => 'medium',
            'rounded' => 'xl',
            'shadow' => 'md',
            'glow' => false,
            'accentTop' => true,
            'accentBottom' => true
        ]) ?>


        <!-- 3.5 Card with Button -->

        <h3>3.5 Card with Shared Button</h3>

        <?php
        $cardContent = '
            <h3>Appointment Management</h3>
            <p>Manage clinic appointments.</p>
        ';

        $cardContent .= renderButton([
            'text' => 'Book Appointment',
            'variant' => 'primary'
        ]);

        echo renderCard([
            'content' => $cardContent,
            'variant' => 'default',
            'padding' => 'medium',
            'rounded' => 'lg',
            'glow' => false
        ]);
        ?>

    </section>
