<?php

/**
 * Renk temasi kisayolu (login icin).
 *
 * Tam secici degildir: sirayla bir sonraki presete gecer. Ayrintili secim
 * Profil > Görünüm altindadir.
 */

$order = array_keys(theme_presets());
?>
<button type="button" class="app-iconbtn app-iconbtn--plain"
        data-color-theme-cycle="<?= e(implode(',', $order)) ?>"
        aria-label="<?= e(t('Renk temasını değiştir')) ?>" title="<?= e(t('Renk teması')) ?>">
    <?= svg_icon('palette', 19) ?>
    <span class="app-sr"><?= e(t('Renk temasını değiştir')) ?></span>
</button>
