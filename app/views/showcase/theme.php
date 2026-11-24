<!-- Preserved live examples for this library section. -->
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
                 style="background: var(--success); color: var(--text-primary);">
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
                 style="background: var(--info); color: black;">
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
