<!-- Preserved live examples for this library section. -->
    <section class="showcase-section" id="tables">
        <h2>6. Reusable Tables</h2>
        <div class="showcase-demo">
            <?= renderTable([
                'title' => 'Clinic rooms',
                'columns' => [['key' => 'room', 'label' => 'Room'], ['key' => 'floor', 'type' => 'number', 'label' => 'Floor', 'alignment' => 'right']],
                'rows' => [['room' => 'Consultation A', 'floor' => 1], ['room' => 'Consultation B', 'floor' => null]],
                'header' => false, 'footer' => false,
            ]) ?>
        </div>
        <div class="showcase-demo">
            <?= renderTable([
                'id' => 'appointment-table-demo',
                'title' => 'Appointment examples',
                'description' => 'Search, filter, sort, and select among these loaded demo records.',
                'columns' => [
                    ['key' => 'id', 'label' => 'Reference', 'sortable' => true],
                    ['key' => 'patient', 'label' => 'Patient', 'sortable' => true],
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                    ['key' => 'duration', 'label' => 'Minutes', 'type' => 'number', 'alignment' => 'right', 'sortable' => true],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
                    ['key' => 'room', 'label' => 'Room'],
                ],
                'rows' => [
                    ['id' => 'AP001', 'patient' => 'Demo Patient A', 'date' => '2026-11-24', 'duration' => 30, 'status' => 'Confirmed', 'room' => 'Consultation A'],
                    ['id' => 'AP002', 'patient' => 'Demo Patient B', 'date' => '2026-11-25', 'duration' => 15, 'status' => 'Pending', 'room' => 'Consultation B'],
                    ['id' => 'AP003', 'patient' => 'Demo Patient C', 'date' => '2026-11-21', 'duration' => 45, 'status' => 'Completed', 'room' => 'Consultation A'],
                    ['id' => 'AP004', 'patient' => 'Demo Patient D', 'date' => '2026-11-23', 'duration' => 20, 'status' => 'Cancelled'],
                    ['id' => 'AP005', 'patient' => 'Demo Patient E', 'date' => '2026-11-27', 'duration' => 60, 'status' => 'Rescheduled', 'room' => 'Consultation B'],
                    ['id' => 'AP006', 'patient' => 'Demo Patient F', 'date' => '2026-11-22', 'duration' => 25, 'status' => 'No Show', 'room' => 'Consultation A'],
                ],
                'searchable' => true,
                'filters' => [['key' => 'status', 'label' => 'Status', 'options' => array_combine(
                    ['Confirmed', 'Pending', 'Completed', 'Cancelled', 'Rescheduled', 'No Show'],
                    ['Confirmed', 'Pending', 'Completed', 'Cancelled', 'Rescheduled', 'No Show']
                )]],
                'selectable' => true,
                'pagination' => ['enabled' => true, 'pageSize' => 5],
                'stickyHeader' => true, 'striped' => true, 'hover' => true, 'bordered' => true,
            ]) ?>
        </div>
        <div class="showcase-demo">
            <?= renderTable([
                'title' => 'Patient examples',
                'columns' => [
                    ['key' => 'patient', 'label' => 'Patient', 'type' => 'avatar'],
                    ['key' => 'status', 'label' => 'Account', 'type' => 'badge'],
                ],
                'rows' => [
                    ['id' => 'P001', 'patient' => ['name' => 'Demo Patient A'], 'status' => 'Active'],
                    ['id' => 'P002', 'patient' => ['name' => 'Demo Patient B'], 'status' => 'Inactive'],
                ],
                'actions' => static fn(array $row): array => [
                    ['label' => 'View badge examples', 'icon' => 'eye', 'iconOnly' => true, 'url' => 'ui-showcase.php?component=badges'],
                    ['label' => 'Edit example', 'icon' => 'pencil', 'action' => 'edit', 'disabled' => true, 'visible' => $row['status'] === 'Active'],
                ],
                'searchable' => true, 'variant' => 'minimal',
            ]) ?>
        </div>
        <div class="showcase-demo">
            <?= renderTable([
                'title' => 'Payment examples',
                'columns' => [
                    ['key' => 'id', 'label' => 'Payment reference'],
                    ['key' => 'amount', 'label' => 'Amount', 'type' => 'currency', 'alignment' => 'right', 'sortable' => true],
                    ['key' => 'status', 'label' => 'Payment status', 'type' => 'badge'],
                ],
                'rows' => [
                    ['id' => 'INV001', 'amount' => 2500, 'status' => 'Paid'],
                    ['id' => 'INV002', 'amount' => 1250.50, 'status' => 'Unpaid'],
                    ['id' => 'INV003', 'amount' => 5000, 'status' => 'Pending'],
                    ['id' => 'INV004', 'amount' => 3000, 'status' => 'Refunded'],
                ],
                'size' => 'small', 'variant' => 'bordered',
            ]) ?>
        </div>
        <div class="showcase-grid">
            <?= renderTable([
                'title' => 'Empty table example', 'footer' => false,
                'columns' => [['key' => 'id', 'label' => 'Appointment reference']],
                'emptyState' => ['icon' => 'calendar-x', 'title' => 'No appointments found', 'description' => 'There are no appointment records to display.'],
            ]) ?>
            <?= renderTable([
                'title' => 'Loading state example', 'footer' => false,
                'columns' => [['key' => 'id', 'label' => 'Record reference']],
                'loading' => true, 'loadingMessage' => 'Loading records…',
            ]) ?>
        </div>
    </section>
