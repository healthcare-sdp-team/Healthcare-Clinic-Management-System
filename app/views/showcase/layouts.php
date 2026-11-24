<!-- Role dashboard demos use the shared layout in the existing dedicated showcase. -->
<section class="showcase-preview" aria-labelledby="layout-preview-heading">
    <h2 id="layout-preview-heading">Role layout previews</h2>
    <p>Choose a role to open its shared layout with demonstration navigation and sample records.</p>
    <div class="showcase-grid">
        <?php foreach (array_keys(require __DIR__ . '/../../config/navigation.php') as $role): ?>
            <?php ob_start(); ?>
            <h3><?= dashboardEscape(ucfirst($role)) ?></h3>
            <a href="layout-showcase.php?role=<?= dashboardEscape(rawurlencode($role)) ?>">Open layout preview</a>
            <?= renderCard(['content' => ob_get_clean()]) ?>
        <?php endforeach; ?>
    </div>
</section>
