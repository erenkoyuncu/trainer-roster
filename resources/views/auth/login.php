<?php

/**
 * Giris ekrani.
 *
 * Form alan adlari ve action DEGISMEZ: _csrf / email / password / remember.
 */
?>
<div class="app-shell">
    <div class="app-container flex min-h-dvh flex-col gap-8 pb-10 pt-[calc(env(safe-area-inset-top,0px)+18px)]">

        <div class="flex items-center gap-3">
            <span class="app-brand__dot" aria-hidden="true"><?= svg_icon('spark', 15) ?></span>
            <span class="font-semibold">TrainerRoster</span>
            <span class="ml-auto flex items-center gap-1">
                <?php require base_path('resources/views/partials/language-switch.php'); ?>
                <?php require base_path('resources/views/partials/theme-cycle.php'); ?>
                <?php require base_path('resources/views/partials/theme-toggle.php'); ?>
            </span>
        </div>

        <div class="flex flex-1 flex-col justify-center gap-7 py-4">
            <div class="grid gap-2.5">
                <span class="app-badge app-badge--mint w-fit"><?= e(t('Antrenman takibi')) ?></span>
                <h1 class="text-[1.75rem] font-semibold leading-tight tracking-[-0.025em]">
                    <?= e(t('Tekrar hoş geldin.')) ?>
                </h1>
                <p class="text-[0.9375rem] text-[var(--text-soft)]">
                    <?= e(t('Derslerini, kredilerini ve ilerlemeni tek yerden takip et.')) ?>
                </p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="app-note" role="alert">
                    <span class="text-[var(--second-strong)]"><?= svg_icon('bell', 18) ?></span>
                    <p><?= e($error) ?></p>
                </div>
            <?php endif; ?>

            <form class="grid gap-4" method="post" action="<?= e(url('/login')) ?>">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

                <div class="app-field">
                    <label class="app-label" for="login-email"><?= e(t('E-posta')) ?></label>
                    <input class="app-input" id="login-email" type="email" name="email"
                           autocomplete="email" placeholder="<?= e(t('ornek@eposta.com')) ?>" required>
                </div>

                <div class="app-field">
                    <label class="app-label" for="login-password"><?= e(t('Şifre')) ?></label>
                    <input class="app-input" id="login-password" type="password" name="password"
                           autocomplete="current-password" placeholder="••••••••" required>
                </div>

                <label class="app-check">
                    <input type="checkbox" name="remember" value="1">
                    <span><?= e(t('Oturumumu açık tut')) ?></span>
                </label>

                <button class="app-btn app-btn--primary app-btn--block mt-1" type="submit">
                    <?= e(t('Giriş yap')) ?>
                    <?= svg_icon('chevron-right', 18) ?>
                </button>
            </form>
        </div>

        <p class="text-center text-[0.8125rem] text-[var(--text-faint)]">
            <?= e(t('Hesabın yoksa salon yöneticinle iletişime geç.')) ?>
        </p>
    </div>
</div>
