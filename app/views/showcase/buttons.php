<!-- Preserved live examples for this library section. -->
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
