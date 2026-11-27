<?php

/**
 * Sifre degistir (self-service).
 *
 * Girilen sifreler hata durumunda forma geri TASINMAZ (Flash::withInput
 * kullanilmaz); yalniz hata mesajlari doner. Boylece duz metin sifre
 * session'da tutulmaz.
 *
 * @var string $csrf
 * @var int    $minLength
 * @var array  $errors
 */

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};
?>
<div class="page">
    <?php if (!empty($errors['general'])): ?>
        <div class="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/profile/password')) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

        <div class="card stack">
            <h2 class="card__title"><?= e(t('Şifre Değiştir')) ?></h2>

            <label class="field">
                <span class="field__label"><?= e(t('Mevcut şifre')) ?></span>
                <input type="password" name="current_password" autocomplete="current-password" required>
                <?= $error('current_password') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Yeni şifre')) ?></span>
                <input type="password" name="new_password" autocomplete="new-password" required>
                <span class="field__hint"><?= e(t('En az')) ?> <?= e((string) $minLength) ?> <?= e(t('karakter olmalıdır.')) ?></span>
                <?= $error('new_password') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Yeni şifre (tekrar)')) ?></span>
                <input type="password" name="new_password_confirmation" autocomplete="new-password" required>
                <?= $error('new_password_confirmation') ?>
            </label>

            <p class="muted">
                <?= e(t('Şifreniz değiştiğinde diğer cihazlardaki "beni hatırla" oturumları kapatılır. Bu cihazdaki oturumunuz açık kalır.')) ?>
            </p>
        </div>

        <button type="submit"><?= e(t('Şifreyi Güncelle')) ?></button>
    </form>
</div>
