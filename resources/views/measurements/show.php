<?php

/**
 * Olcum detayi. Yalniz kaydin sahibi gorebilir.
 *
 * @var array       $record
 * @var array|null  $previous
 * @var string|null $success
 * @var string|null $error
 */

use App\Services\MeasurementService;

$deltas = (new MeasurementService())->deltas($record, $previous);
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card stack">
        <div class="row-between">
            <h2 class="card__title"><?= e(calendar_long_date($record['measurement_date'])) ?></h2>
        </div>

        <dl class="detail-list">
            <?php foreach (MeasurementService::FIELDS as $field => $rules): ?>
                <div class="detail-list__row">
                    <dt><?= e(t($rules['label'])) ?></dt>
                    <dd>
                        <?= e(measurement_value($record, $field)) ?>
                        <?= measurement_delta($deltas, $field) ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <?php if ($previous === null): ?>
            <p class="muted"><?= e(t('Karşılaştırma için önceki bir ölçüm bulunmuyor.')) ?></p>
        <?php endif; ?>
    </div>

    <?php if (!empty($record['notes'])): ?>
        <div class="card">
            <h2 class="card__title"><?= e(t('Not')) ?></h2>
            <p class="muted"><?= e($record['notes']) ?></p>
        </div>
    <?php endif; ?>

    <div class="toolbar">
        <a class="button-link button-link--ghost"
           href="<?= e(url('/measurements/' . (int) $record['id'] . '/edit')) ?>"><?= e(t('Düzenle')) ?></a>
        <a class="button-link button-link--ghost" href="<?= e(url('/measurements')) ?>"><?= e(t('Tüm Ölçümler')) ?></a>
    </div>
</div>
