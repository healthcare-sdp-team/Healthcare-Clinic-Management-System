<!-- Component inventory and navigation cards. -->
<section aria-labelledby="library-inventory">
    <h2 id="library-inventory">Library at a glance</h2>
    <div class="showcase-grid">
        <?= renderStatCard(['label' => 'Reusable components', 'value' => count($components), 'icon' => 'clipboard-list']) ?>
        <?= renderStatCard(['label' => 'Component categories', 'value' => count($groups), 'icon' => 'building-2']) ?>
    </div>
    <?php foreach ($groups as $group => $entries): ?>
        <section class="showcase-category" aria-label="<?= dashboardEscape($group) ?>">
            <h2><?= dashboardEscape($group) ?></h2>
            <div class="showcase-grid">
                <?php foreach ($entries as $key => $entry): ?>
                    <?php ob_start(); ?>
                    <i data-lucide="<?= dashboardEscape($entry['icon']) ?>" aria-hidden="true"></i>
                    <h3><?= dashboardEscape($entry['name']) ?></h3>
                    <p><?= dashboardEscape($entry['description']) ?></p>
                    <a href="<?= dashboardEscape(showcaseUrl($key)) ?>" aria-label="View <?= dashboardEscape($entry['name']) ?>">View Component</a>
                    <?= renderCard(['content' => ob_get_clean(), 'className' => 'showcase-library-card']) ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <p><a href="<?= dashboardEscape(showcaseUrl('theme')) ?>">Explore theme tokens</a></p>
</section>
