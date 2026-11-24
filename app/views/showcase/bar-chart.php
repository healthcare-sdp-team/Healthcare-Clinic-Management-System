<section class="showcase-preview">
    <?= renderBarChart([
        'title' => 'Refund Trend',
        'description' => 'Refund count and amount over time',
        'labels' => ['Jun 26', 'Jul 26', 'Aug 26', 'Sep 26', 'Oct 26', 'Nov 26'],
        'datasets' => [
            ['label' => 'Refund Amount', 'data' => [0, 0, 0, 480000, 0, 0], 'color' => '#EF4444'],
            ['label' => 'Refund Count', 'data' => [0, 0, 0, 2, 0, 0], 'color' => '#F59E0B', 'axis' => 'secondary'],
        ],
        'yLabel' => 'Amount (Rs.)', 'secondaryLabel' => 'Count', 'valuePrefix' => 'Rs. ',
        'width' => 692,
    ]) ?>
</section>
<section class="showcase-preview">
    <?= renderBarChart([
        'title' => 'Appointments by clinic',
        'labels' => ['General practice', 'Dental', 'Physiotherapy'],
        'datasets' => [
            ['label' => 'Completed', 'data' => [24, 12, 18]],
            ['label' => 'Pending', 'data' => [8, 5, 2]],
        ],
        'orientation' => 'horizontal', 'stacked' => true, 'xLabel' => 'Appointments',
        'height' => 260, 'width' => 692,
    ]) ?>
</section>
