<?php

/**
 * Profili duzenle (self-service).
 *
 * Formda user_id, role, status ve password alanlari YOKTUR. Kimlik
 * Auth::id()'den gelir; rol ve durum bu akista degistirilemez
 * (UserService::updateOwnProfile bu alanlari input'tan hic okumaz).
 *
 * Role-specific alanlar yalnizca ilgili rolde render edilir; backend zaten
 * DB'deki role gore filtreledigi icin baska alan gonderilse de uygulanmaz.
 *
 * @var array  $profileUser
 * @var string $csrf
 * @var string $today
 * @var array  $errors
 * @var array  $old
 */

use App\Services\UserService;

$user = $profileUser;
$profile = $user['profile'] ?? [];
$role = (string) ($user['role'] ?? '');

$roleLabels = ['admin' => t('Yönetici'), 'trainer' => t('Eğitmen'), 'member' => t('Üye')];
$genderLabels = ['male' => t('Erkek'), 'female' => t('Kadın'), 'other' => t('Diğer')];
$activityLabels = [
    'sedentary' => t('Hareketsiz'),
    'light' => t('Az hareketli'),
    'moderate' => t('Orta'),
    'active' => t('Aktif'),
    'very_active' => t('Çok aktif'),
];

$value = function (string $key, $default = '') use ($old, $user, $profile) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if (array_key_exists($key, $user) && $user[$key] !== null) {
        return $user[$key];
    }

    if (array_key_exists($key, $profile) && $profile[$key] !== null) {
        // REAL degerler formda sade gosterilir (178.000000 degil 178).
        return in_array($key, ['height', 'target_weight'], true)
            ? format_number($profile[$key])
            : $profile[$key];
    }

    return $default;
};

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

    <form method="post" action="<?= e(url('/profile')) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

        <div class="card stack">
            <h2 class="card__title"><?= e(t('Hesap Bilgileri')) ?></h2>

            <label class="field">
                <span class="field__label"><?= e(t('Ad')) ?></span>
                <input type="text" name="first_name" maxlength="<?= e((string) UserService::MAX_NAME) ?>"
                       value="<?= e((string) $value('first_name')) ?>" required>
                <?= $error('first_name') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Soyad')) ?></span>
                <input type="text" name="last_name" maxlength="<?= e((string) UserService::MAX_NAME) ?>"
                       value="<?= e((string) $value('last_name')) ?>" required>
                <?= $error('last_name') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('E-posta')) ?></span>
                <input type="email" name="email" maxlength="<?= e((string) UserService::MAX_EMAIL) ?>"
                       value="<?= e((string) $value('email')) ?>" required>
                <?= $error('email') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Telefon')) ?></span>
                <input type="tel" name="phone" maxlength="<?= e((string) UserService::MAX_PHONE) ?>"
                       value="<?= e((string) $value('phone')) ?>">
                <?= $error('phone') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Cinsiyet')) ?></span>
                <select name="gender">
                    <option value=""><?= e(t('Belirtilmedi')) ?></option>
                    <?php foreach ($genderLabels as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= (string) $value('gender') === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $error('gender') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Doğum tarihi')) ?></span>
                <input type="date" name="birth_date" max="<?= e($today) ?>"
                       value="<?= e((string) $value('birth_date')) ?>">
                <span class="field__hint"><?= e(t('Gelecek tarih kabul edilmez.')) ?></span>
                <?= $error('birth_date') ?>
            </label>

            <dl class="detail-list">
                <div class="detail-list__row">
                    <dt><?= e(t('Rol')) ?></dt>
                    <dd><?= e($roleLabels[$role] ?? $role) ?></dd>
                </div>
            </dl>
            <span class="field__hint"><?= e(t('Rol ve hesap durumu yalnızca yönetici tarafından değiştirilebilir.')) ?></span>
        </div>

        <?php if ($role === 'member'): ?>
            <div class="card stack">
                <h2 class="card__title"><?= e(t('Üye Bilgileri')) ?></h2>

                <label class="field">
                    <span class="field__label"><?= e(t('Boy (cm)')) ?></span>
                    <input type="number" name="height" step="0.1" min="0"
                           value="<?= e((string) $value('height')) ?>">
                    <?= $error('height') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Hedef kilo (kg)')) ?></span>
                    <input type="number" name="target_weight" step="0.1" min="0"
                           value="<?= e((string) $value('target_weight')) ?>">
                    <?= $error('target_weight') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Aktivite seviyesi')) ?></span>
                    <select name="activity_level">
                        <option value=""><?= e(t('Belirtilmedi')) ?></option>
                        <?php foreach ($activityLabels as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= (string) $value('activity_level') === $key ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('activity_level') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Günlük kalori hedefi (kcal)')) ?></span>
                    <input type="number" name="daily_calorie_target" min="1" step="1"
                           value="<?= e((string) $value('daily_calorie_target')) ?>">
                    <?= $error('daily_calorie_target') ?>
                </label>
            </div>
        <?php elseif ($role === 'trainer'): ?>
            <div class="card stack">
                <h2 class="card__title"><?= e(t('Eğitmen Bilgileri')) ?></h2>

                <label class="field">
                    <span class="field__label"><?= e(t('Uzmanlık')) ?></span>
                    <input type="text" name="specialization"
                           maxlength="<?= e((string) UserService::MAX_SPECIALIZATION) ?>"
                           value="<?= e((string) $value('specialization')) ?>">
                    <?= $error('specialization') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Deneyim (yıl)')) ?></span>
                    <input type="number" name="experience_years" min="0" step="1"
                           value="<?= e((string) $value('experience_years')) ?>">
                    <?= $error('experience_years') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Hakkında')) ?></span>
                    <textarea name="bio" rows="5"
                              maxlength="<?= e((string) UserService::MAX_BIO) ?>"><?= e((string) $value('bio')) ?></textarea>
                    <?= $error('bio') ?>
                </label>
            </div>
        <?php endif; ?>

        <button type="submit"><?= e(t('Kaydet')) ?></button>
    </form>
</div>
