<?php

/**
 * Mobile application shell.
 *
 * Tum authenticated ekranlar bu tek layout uzerinden render edilir;
 * hicbir view kendi HTML shell'ini uretmez.
 *
 * View'dan gonderilebilecek opsiyonel degiskenler:
 *   $title         string  Sayfa basligi (header + <title>)
 *   $headerVariant string  'home' (selamlama) veya 'page' (geri + baslik)
 *   $back          string  Geri butonunun hedefi, orn. '/dashboard'
 *   $headerAction  array   ['url' => ..., 'label' => ..., 'icon' => ...]
 *   $showNav       bool    Tab bar gosterilsin mi (varsayilan: role gore)
 */

use App\Core\Auth;
use App\Core\Csrf;

$currentUser = Auth::user();
$role = $currentUser['role'] ?? null;

$title = $title ?? null;
$headerVariant = $headerVariant ?? 'page';
$back = $back ?? null;
$headerAction = $headerAction ?? null;

// Tab bar yalnizca member ve trainer icindir. Admin masaustu yonelimlidir.
$navItems = navigation_items($role);
$showNav = ($showNav ?? true) && $navItems !== [];
$hasQuickAction = navigation_has_quick_action($navItems);
?>
<!doctype html>
<html lang="<?= e(locale()) ?>" data-theme="light" data-color-theme="community" data-appearance="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F8F9FA" data-theme-color>
    <?php require base_path('resources/views/partials/theme-boot.php'); ?>
    <title><?= e($title ? $title . ' — TrainerRoster' : 'TrainerRoster') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="app-body app-role-<?= e((string) $role) ?>">
    <a class="app-sr" href="#main-content"><?= e(t('İçeriğe geç')) ?></a>

    <div class="app-shell">
        <?php if ($currentUser): ?>
            <?php require base_path('resources/views/partials/main-header.php'); ?>
        <?php endif; ?>

        <main id="main-content" class="app-main<?= $showNav ? ' app-main--tabbed' : '' ?>">
            <div class="app-container">
                <?php if ($currentUser): ?>
                    <?php require base_path('resources/views/partials/mobile-header.php'); ?>
                <?php endif; ?>

                <?= $content ?>

                <?php if ($currentUser && !$showNav): ?>
                    <form method="post" action="<?= e(url('/logout')) ?>" class="mt-8 max-w-xs">
                        <input type="hidden" name="_csrf" value="<?= e(Csrf::token()) ?>">
                        <button type="submit" class="app-btn app-btn--ghost app-btn--block"><?= e(t('Çıkış yap')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </main>

        <?php if ($showNav): ?>
            <?php require base_path('resources/views/partials/bottom-navigation.php'); ?>
        <?php endif; ?>
    </div>

    <?php if ($hasQuickAction): ?>
        <?php require base_path('resources/views/partials/quick-action-sheet.php'); ?>
    <?php endif; ?>

    <script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
