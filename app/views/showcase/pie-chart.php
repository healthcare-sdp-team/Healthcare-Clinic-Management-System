<section class="showcase-preview">
    <h2>Booking distribution</h2>
    <?= renderPieChart([
        'title' => 'Booking Status',
        'description' => 'Distribution by status',
        'labels' => ['Cancelled', 'Completed', 'Confirmed', 'Pending', 'Pending Approval'],
        'data' => [2, 2, 2, 0, 0],
        'width' => 697,
        'height' => 430,
    ]) ?>
</section>
<section class="showcase-preview">
    <h2>Pie chart</h2>
    <?= renderPieChart([
        'title' => 'Visit Types', 'type' => 'pie',
        'labels' => ['In person', 'Remote', 'Home visit'],
        'data' => [12, 5, 3], 'height' => 290,
    ]) ?>
</section>
