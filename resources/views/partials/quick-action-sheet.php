<?php

/**
 * Hizli ekleme sheet'i.
 *
 * Yalniz kisayoldur; her hedef route kendi yetki kontrolunu ayrica yapar.
 */

$actions = [
    ['label' => t('Kalori ekle'), 'path' => '/nutrition/edit', 'icon' => 'flame'],
    ['label' => t('Ölçüm ekle'), 'path' => '/measurements/create', 'icon' => 'ruler'],
    ['label' => t('Not ekle'), 'path' => '/notes/create', 'icon' => 'note'],
    ['label' => t('Takvim kaydı ekle'), 'path' => '/calendar/events/create', 'icon' => 'calendar'],
];
?>
<div class="app-sheet" id="quick-action-sheet" hidden>
    <div class="app-sheet__scrim" data-sheet-close></div>

    <div class="app-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="quick-action-title">
        <div class="app-sheet__grip" aria-hidden="true"></div>

        <h2 class="text-lg font-semibold" id="quick-action-title"><?= e(t('Hızlı ekle')) ?></h2>

        <div class="grid gap-2">
            <?php foreach ($actions as $action): ?>
                <a class="app-row app-row--link rounded-xl border border-[var(--line)]"
                   href="<?= e(url($action['path'])) ?>">
                    <span class="app-row__icon app-row__icon--mint"><?= svg_icon($action['icon'], 18) ?></span>
                    <span class="app-row__body"><span class="app-row__title"><?= e($action['label']) ?></span></span>
                    <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <button type="button" class="app-btn app-btn--soft app-btn--block" data-sheet-close><?= e(t('Kapat')) ?></button>
    </div>
</div>
