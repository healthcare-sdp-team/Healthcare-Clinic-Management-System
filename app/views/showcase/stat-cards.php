<!-- Preserved live examples for this library section. -->
    <section class="showcase-section" id="statistics">

        <h2>4. Healthcare Dashboard Statistics</h2>

        <p class="showcase-note">
            Sample healthcare dashboard statistics with
            reusable StatCard components.
        </p>

        <div class="showcase-grid">

            <!-- Total Patients -->

            <?= renderStatCard([
                'icon' => 'users',
                'label' => 'Total Patients',
                'value' => '1,248',
                'color' => 'blue',
                'text' => 'Registered patients',
                'trend' => 12.5,
                'trendLabel' => 'vs last month'
            ]) ?>


            <!-- Total Appointments -->

            <?= renderStatCard([
                'icon' => 'calendar-check',
                'label' => 'Appointments',
                'value' => 326,
                'color' => 'green',
                'text' => 'Total appointments',
                'trend' => 8.2,
                'trendLabel' => 'vs last month'
            ]) ?>


            <!-- Available Doctors -->

            <?= renderStatCard([
                'icon' => 'stethoscope',
                'label' => 'Available Doctors',
                'value' => 24,
                'color' => 'purple',
                'text' => 'Currently available',
                'trend' => 2.4,
                'trendLabel' => 'vs last month'
            ]) ?>


            <!-- Cancellations -->

            <?= renderStatCard([
                'icon' => 'calendar-x',
                'label' => 'Cancellations',
                'value' => 18,
                'color' => 'red',
                'text' => 'Cancelled appointments',
                'trend' => -3.1,
                'trendLabel' => 'vs last month'
            ]) ?>


            <!-- Total Revenue -->

            <?= renderStatCard([
                'icon' => 'wallet',
                'label' => 'Total Revenue',
                'value' => 'Rs. 45,000',
                'color' => 'cyan',
                'text' => 'Sample revenue data',
                'trend' => 15.8,
                'trendLabel' => 'vs last month'
            ]) ?>


            <!-- Patient Satisfaction -->

            <?= renderStatCard([
                'icon' => 'star',
                'label' => 'Patient Satisfaction',
                'value' => '4.5 ⭐',
                'color' => 'orange',
                'text' => 'Average feedback rating'
            ]) ?>

        </div>

    </section>
