<section class="showcase-preview">
    <?= renderLineChart([
        'title' => 'Appointment Trend',
        'description' => 'Monthly appointments scheduled and completed',
        'labels' => ['Jun 26', 'Jul 26', 'Aug 26', 'Sep 26', 'Oct 26', 'Nov 26'],
        'datasets' => [
            ['label' => 'Scheduled', 'data' => [0, 0, 0, 500, 0, 0]],
            ['label' => 'Completed', 'data' => [0, 0, 0, 48, 0, 0]],
        ],
        'width' => 707,
    ]) ?>
</section>
<section class="showcase-preview">
    <?= renderLineChart([
        'title' => 'Weekly visits',
        'labels' => ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
        'datasets' => [['label' => 'Visits', 'data' => [16, 22, 19, 28]]],
        'smooth' => false, 'fill' => true, 'points' => false,
        'xLabel' => 'Week', 'yLabel' => 'Visits', 'height' => 280, 'width' => 707,
    ]) ?>
</section>
