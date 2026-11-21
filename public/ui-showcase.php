<?php
// Import reusable PHP components
require_once __DIR__ . '/../app/components/ui/button.php';
require_once __DIR__ . '/../app/components/ui/card.php';
require_once __DIR__ . '/../app/components/ui/stat-card.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Healthcare Shared UI Showcase</title>

    <!-- Global Theme -->
    <link rel="stylesheet" href="assets/css/theme.css">

    <!-- Shared UI Components -->
    <link rel="stylesheet" href="assets/css/components.css">

    <!-- Showcase Layout Styles -->
    <style>
        .showcase-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px 60px;
        }

        .showcase-header {
            margin-bottom: 40px;
        }

        .showcase-header h1 {
            margin-bottom: 10px;
            color: var(--primary-dark);
        }

        .showcase-header p {
            color: var(--text-secondary);
        }

        .showcase-section {
            margin-bottom: 50px;
        }

        .showcase-section h2 {
            margin-bottom: 20px;
            color: var(--text-primary);
        }

        .showcase-section h3 {
            margin: 25px 0 15px;
            font-size: 18px;
        }

        .showcase-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
        }

        .showcase-grid {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(min(100%, 260px), 1fr)
            );
            gap: 20px;
        }

        .showcase-demo {
            margin-bottom: 25px;
        }

        .showcase-divider {
            margin: 35px 0;
            border: 0;
            border-top: 1px solid var(--border);
        }

        .theme-box {
            min-width: 130px;
            padding: 25px 15px;
            border-radius: var(--radius-md);
            text-align: center;
            font-size: 14px;
            font-weight: 500;
        }

        .theme-panel {
            padding: 25px;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            margin-bottom: 15px;
        }

        .showcase-note {
            color: var(--text-secondary);
            font-size: 13px;
        }

        @media (max-width: 600px) {
            .showcase-container {
                padding: 20px 15px 40px;
            }

            .showcase-header h1 {
                font-size: 26px;
            }
        }
    </style>
</head>

<body>

<main class="showcase-container">

    <!-- ==========================================
         PAGE HEADER
    ========================================== -->

    <header class="showcase-header">

        <h1>Healthcare Shared UI</h1>

        <p>
            Healthcare Clinic Management System -
            Reusable UI Components & Blue Theme Design System
        </p>

    </header>

    <!-- ==========================================
         SECTION 1: THEME SHOWCASE
    ========================================== -->

    <section class="showcase-section" id="theme">

        <h2>1. Theme Design System</h2>

        <!-- 1.1 Primary Colors -->

        <h3>1.1 Primary Blue Colors</h3>

        <div class="showcase-row">

            <div class="theme-box"
                 style="background: var(--primary); color: white;">
                Primary
            </div>

            <div class="theme-box"
                 style="background: var(--primary-hover); color: white;">
                Primary Hover
            </div>

            <div class="theme-box"
                 style="background: var(--primary-dark); color: white;">
                Primary Dark
            </div>

            <div class="theme-box"
                 style="background: var(--primary-light);">
                Primary Light
            </div>

        </div>


        <!-- 1.2 Background Colors -->

        <h3>1.2 Background Colors</h3>

        <div class="showcase-grid">

            <div class="theme-panel"
                 style="background: var(--background);">
                Background Color
            </div>

            <div class="theme-panel"
                 style="background: var(--surface);">
                Surface Color
            </div>

        </div>


        <!-- 1.3 Typography Colors -->

        <h3>1.3 Typography Colors</h3>

        <p style="color: var(--text-primary);">
            This is Primary Text Color.
        </p>

        <p style="color: var(--text-secondary);">
            This is Secondary Text Color.
        </p>


        <!-- 1.4 Status Colors -->

        <h3>1.4 Status Colors</h3>

        <div class="showcase-row">

            <div class="theme-box"
                 style="background: var(--success); color: white;">
                Success
            </div>

            <div class="theme-box"
                 style="background: var(--warning); color: black;">
                Warning
            </div>

            <div class="theme-box"
                 style="background: var(--danger); color: white;">
                Danger
            </div>

            <div class="theme-box"
                 style="background: var(--info); color: white;">
                Info
            </div>

        </div>


        <!-- 1.5 Border Color -->

        <h3>1.5 Border Color</h3>

        <div class="theme-panel"
             style="border: 3px solid var(--border);">
            Shared Border Color
        </div>


        <!-- 1.6 Layout Variables -->

        <h3>1.6 Layout Variables</h3>

        <div class="showcase-demo">

            <div style="
                width: var(--sidebar-width);
                max-width: 100%;
                background: var(--primary-light);
                padding: 20px;
                border-radius: var(--radius-md);
            ">
                Sidebar Width: 260px
            </div>

            <div style="
                height: var(--topbar-height);
                background: var(--primary);
                color: white;
                padding: 20px;
                margin-top: 15px;
                border-radius: var(--radius-md);
            ">
                Topbar Height: 70px
            </div>

        </div>


        <!-- 1.7 Border Radius -->

        <h3>1.7 Border Radius</h3>

        <div class="showcase-row">

            <div class="theme-box"
                 style="
                    background: var(--primary-light);
                    border-radius: var(--radius-sm);
                 ">
                Small Radius
            </div>

            <div class="theme-box"
                 style="
                    background: var(--primary-light);
                    border-radius: var(--radius-md);
                 ">
                Medium Radius
            </div>

            <div class="theme-box"
                 style="
                    background: var(--primary-light);
                    border-radius: var(--radius-lg);
                 ">
                Large Radius
            </div>

        </div>


        <!-- 1.8 Shadows -->

        <h3>1.8 Box Shadows</h3>

        <div class="showcase-row">

            <div class="theme-box"
                 style="
                    background: var(--surface);
                    box-shadow: var(--shadow-sm);
                 ">
                Small Shadow
            </div>

            <div class="theme-box"
                 style="
                    background: var(--surface);
                    box-shadow: var(--shadow-md);
                 ">
                Medium Shadow
            </div>

        </div>


        <!-- 1.9 Simple Theme Buttons -->

        <h3>1.9 Simple Theme Buttons</h3>

        <div class="showcase-row">

            <button type="button" style="
                background: var(--primary);
                color: white;
                border: none;
                padding: 12px 20px;
                border-radius: var(--radius-md);
            ">
                Primary Button
            </button>

            <button type="button" style="
                background: var(--danger);
                color: white;
                border: none;
                padding: 12px 20px;
                border-radius: var(--radius-md);
            ">
                Delete Button
            </button>

        </div>

    </section>


    <hr class="showcase-divider">


    <!-- ==========================================
         SECTION 2: BUTTON COMPONENTS
    ========================================== -->

    <section class="showcase-section" id="buttons">

        <h2>2. Reusable Button Components</h2>


        <!-- 2.1 Button Variants -->

        <h3>2.1 Button Variants</h3>

        <div class="showcase-row">

            <?php
            $variants = [
                'default',
                'primary',
                'secondary',
                'ghost',
                'danger',
                'success',
                'outline'
            ];

            foreach ($variants as $variant) {
                echo renderButton([
                    'text' => ucfirst($variant),
                    'variant' => $variant
                ]);
            }
            ?>

        </div>


        <!-- 2.2 Button Sizes -->

        <h3>2.2 Button Sizes</h3>

        <div class="showcase-row">

            <?php
            $sizes = ['small', 'medium', 'large', 'xl'];

            foreach ($sizes as $size) {
                echo renderButton([
                    'text' => ucfirst($size),
                    'variant' => 'primary',
                    'size' => $size
                ]);
            }
            ?>

        </div>


        <!-- 2.3 Rounded Buttons -->

        <h3>2.3 Rounded Buttons</h3>

        <div class="showcase-row">

            <?php
            $roundedOptions = [
                'none', 'sm', 'md', 'lg',
                'xl', '2xl', '3xl', 'full'
            ];

            foreach ($roundedOptions as $rounded) {
                echo renderButton([
                    'text' => $rounded,
                    'variant' => 'primary',
                    'rounded' => $rounded
                ]);
            }
            ?>

        </div>


        <!-- 2.4 Healthcare Action Buttons -->

        <h3>2.4 Healthcare Action Buttons</h3>

        <div class="showcase-row">

            <?= renderButton([
                'text' => 'Book Appointment',
                'variant' => 'primary',
                'iconLeft' => '+'
            ]) ?>

            <?= renderButton([
                'text' => 'Confirm',
                'variant' => 'success',
                'iconLeft' => '✓'
            ]) ?>

            <?= renderButton([
                'text' => 'Cancel Appointment',
                'variant' => 'danger'
            ]) ?>

            <?= renderButton([
                'text' => 'View Details',
                'variant' => 'outline',
                'iconRight' => '→'
            ]) ?>

        </div>


        <!-- 2.5 Optional Effects -->

        <h3>2.5 Optional Effects</h3>

        <div class="showcase-row">

            <?= renderButton([
                'text' => 'Glow Button',
                'variant' => 'primary',
                'glow' => true
            ]) ?>

            <?= renderButton([
                'text' => 'No Hover',
                'variant' => 'secondary',
                'hover' => false
            ]) ?>

            <?= renderButton([
                'text' => 'No Border',
                'variant' => 'ghost',
                'border' => false
            ]) ?>

        </div>


        <!-- 2.6 Button States -->

        <h3>2.6 Button States</h3>

        <div class="showcase-row">

            <?= renderButton([
                'text' => 'Disabled',
                'variant' => 'primary',
                'disabled' => true
            ]) ?>

            <?= renderButton([
                'text' => 'Processing...',
                'variant' => 'primary',
                'loading' => true
            ]) ?>

        </div>


        <!-- 2.7 Full Width -->

        <h3>2.7 Full Width Button</h3>

        <?= renderButton([
            'text' => 'Continue',
            'variant' => 'primary',
            'fullWidth' => true
        ]) ?>

    </section>


    <hr class="showcase-divider">


    <!-- ==========================================
         SECTION 3: CARD COMPONENTS
    ========================================== -->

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


    <hr class="showcase-divider">

    <!-- ==========================================
        SECTION 4: STATISTICS CARDS
    ========================================== -->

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

</main>


<!-- ==========================================
     JAVASCRIPT FILES
========================================== -->

<!-- Shared Button JavaScript -->
<script src="assets/js/button.js"></script>

<!-- Lucide Icon Library -->
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>

<!-- Initialize Icons -->
<script>
    if (window.lucide) {
        lucide.createIcons();
    }
</script>

</body>
</html>