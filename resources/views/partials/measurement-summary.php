<?php

/**
 * Son olcum ozeti: kilo / yag / kas + onceki olcume gore MUTLAK fark.
 *
 * Yuzde degisim, trend veya saglik yorumu YOKTUR. Onceki kayit yoksa
 * fark gosterilmez.
 *
 * @var array $summary  MeasurementService::summaryFor() cikti
 */

$latest = $summary['latest'];
$deltas = $summary['deltas'];
?>
<?php if ($latest === null): ?>
    <div class="card card--empty">
        <span class="empty__icon"><?= svg_icon('scale', 20) ?></span>
        <p class="muted"><?= e(t('Henüz ölçüm kaydınız bulunmuyor.')) ?></p>
    </div>
<?php else: ?>
    <div class="card stack">
        <div class="row-between">
            <span class="list__title"><?= e(business_date_label($latest['measurement_date'])) ?></span>
            <span class="app-badge"><?= e(t('Son ölçüm')) ?></span>
        </div>

        <div class="measure-grid">
            <?php foreach (App\Services\MeasurementService::DELTA_FIELDS as $field): ?>
                <div class="measure-tile">
                    <span class="measure-tile__label">
                        <?= e(App\Services\MeasurementService::FIELDS[$field]['label']) ?>
                    </span>
                    <span class="measure-tile__value"><?= e(measurement_value($latest, $field)) ?></span>
                    <?= measurement_delta($deltas, $field) ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($summary['previous'] === null): ?>
            <p class="muted"><?= e(t('Karşılaştırma için önceki bir ölçüm bulunmuyor.')) ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>
