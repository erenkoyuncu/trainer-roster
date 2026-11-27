<?php

/**
 * Olcum duzenleme ekrani.
 * Erisim MeasurementController::requireOwned() ile korunur.
 *
 * @var array  $record
 * @var string $csrf
 * @var string $today
 * @var array  $errors
 * @var array  $old
 */

$action = '/measurements/' . (int) $record['id'];
?>
<div class="page">
    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e(business_date_label($record['measurement_date'])) ?></span>
            <span class="chip"><?= e(t('Düzenleniyor')) ?></span>
        </div>
    </div>

    <?php require base_path('resources/views/measurements/form.php'); ?>
</div>
