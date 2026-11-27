<?php

/**
 * Olcum gecmisi listesi.
 *
 * Hem uyenin kendi ekraninda hem trainer/admin salt-okunur gorunumunde
 * kullanilir. $linkable false ise satirlar link uretmez (salt okunur).
 *
 * @var array $records
 * @var bool  $linkable
 */

$linkable = $linkable ?? false;
?>
<?php if (!$records): ?>
    <div class="card card--empty">
        <span class="empty__icon"><?= svg_icon('scale', 20) ?></span>
        <p class="muted"><?= e(t('Henüz ölçüm kaydı bulunmuyor.')) ?></p>
    </div>
<?php else: ?>
    <div class="list">
        <?php foreach ($records as $record): ?>
            <?php $tag = $linkable ? 'a' : 'div'; ?>
            <<?= $tag ?> class="measure-row"
                <?php if ($linkable): ?>href="<?= e(url('/measurements/' . (int) $record['id'])) ?>"<?php endif; ?>>
                <span class="measure-row__date"><?= e(business_date_label($record['measurement_date'])) ?></span>

                <span class="measure-row__body">
                    <span class="measure-row__primary"><?= e(measurement_value($record, 'weight')) ?></span>
                    <span class="measure-row__meta">
                        <?= e(t('Yağ')) ?> <?= e(measurement_value($record, 'body_fat')) ?>
                        &middot; Kas <?= e(measurement_value($record, 'muscle_mass')) ?>
                    </span>
                </span>

                <?php if ($linkable): ?>
                    <?= svg_icon('chevron-right', 16) ?>
                <?php endif; ?>
            </<?= $tag ?>>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
