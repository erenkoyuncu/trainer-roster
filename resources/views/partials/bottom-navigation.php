<?php

/**
 * Tab bar.
 *
 * Item listesi role gore sunucu tarafinda uretilir (partials/navigation.php).
 * Aktif durum istek yolundan hesaplanir; view'lar ayrica bildirmez.
 *
 * @var array $navItems
 */

$currentPath = (new App\Core\Request())->path();
?>
<nav class="app-tabbar" aria-label="<?= e(t('Ana menü')) ?>">
    <div class="app-tabbar__inner">
        <?php foreach ($navItems as $item): ?>
            <?php if (($item['type'] ?? 'link') === 'action'): ?>
                <button type="button" class="app-tab" data-sheet-open="<?= e($item['sheet']) ?>"
                        aria-controls="<?= e($item['sheet']) ?>" aria-expanded="false">
                    <span class="app-tab__icon"><?= svg_icon($item['icon'], 22) ?></span>
                    <span><?= e($item['label']) ?></span>
                </button>
            <?php else: ?>
                <?php $isActive = navigation_is_active($item['path'], $currentPath); ?>
                <a class="app-tab<?= $isActive ? ' is-active' : '' ?>"
                   href="<?= e(url($item['path'])) ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <span class="app-tab__icon"><?= svg_icon($item['icon'], 22) ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</nav>
