<?php

/**
 * Sayfa header'i.
 *
 * Dashboard'da selamlama + tarih; ic sayfalarda geri + baslik + aksiyon.
 * Ana header ile arasinda kasitli bosluk vardir.
 */

$pageName = trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? ''));
$firstName = trim((string) ($currentUser['first_name'] ?? ''));

$hour = (int) date('H');
$hello = $hour < 12 ? t('Günaydın') : ($hour < 18 ? t('İyi günler') : t('İyi akşamlar'));

$monthNames = [
    1 => t('Ocak'), t('Şubat'), t('Mart'), t('Nisan'), t('Mayıs'), t('Haziran'),
    t('Temmuz'), t('Ağustos'), t('Eylül'), t('Ekim'), t('Kasım'), t('Aralık'),
];
$dayNames = [t('Pazar'), t('Pazartesi'), t('Salı'), t('Çarşamba'), t('Perşembe'), t('Cuma'), t('Cumartesi')];
$stamp = (int) date('j') . ' ' . $monthNames[(int) date('n')] . ', ' . $dayNames[(int) date('w')];
?>
<?php if ($headerVariant === 'home'): ?>
    <div class="app-pagehead">
        <div class="app-greeting">
            <span class="app-greeting__hello"><?= e($hello) ?><?= $firstName !== '' ? ', ' . e($firstName) : '' ?></span>
            <span class="app-greeting__date"><?= e($stamp) ?></span>
        </div>
    </div>
<?php else: ?>
    <div class="app-pagehead">
        <?php if ($back !== null): ?>
            <a class="app-iconbtn" href="<?= e(url($back)) ?>" aria-label="<?= e(t('Geri')) ?>">
                <?= svg_icon('chevron-left', 19) ?>
            </a>
        <?php endif; ?>

        <h1 class="app-pagehead__title"><?= e((string) ($title ?? 'TrainerRoster')) ?></h1>

        <?php if (is_array($headerAction) && !empty($headerAction['url'])): ?>
            <a class="app-iconbtn app-iconbtn--accent" href="<?= e(url($headerAction['url'])) ?>"
               aria-label="<?= e($headerAction['label'] ?? t('İşlem')) ?>">
                <?= svg_icon($headerAction['icon'] ?? 'plus', 19) ?>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>
