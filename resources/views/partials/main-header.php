<?php

/**
 * Ana uygulama header'i (native chrome).
 *
 * Sade tutulur: marka, tema anahtari, profil. Rol kodu / dekoratif cizgi yok.
 */
$headerName = trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? ''));
$headerInitials = mb_strtoupper(
    mb_substr((string) ($currentUser['first_name'] ?? ''), 0, 1)
    . mb_substr((string) ($currentUser['last_name'] ?? ''), 0, 1)
);
?>
<header class="app-topbar">
    <div class="app-container">
        <div class="app-topbar__row">
            <a class="app-brand" href="<?= e(url('/dashboard')) ?>">
                <span class="app-brand__dot" aria-hidden="true"><?= svg_icon('spark', 15) ?></span>
                <span>TrainerRoster</span>
            </a>

            <div class="ml-auto flex items-center gap-1">
                <?php require base_path('resources/views/partials/language-switch.php'); ?>
                <?php require base_path('resources/views/partials/theme-toggle.php'); ?>

                <a class="app-avatar h-10 w-10 rounded-xl text-sm" href="<?= e(url('/profile')) ?>"
                   aria-label="<?= e($headerName !== '' ? $headerName . t(' — profil') : t('Profil')) ?>">
                    <?= e($headerInitials !== '' ? $headerInitials : 'T') ?>
                </a>
            </div>
        </div>
    </div>
</header>
