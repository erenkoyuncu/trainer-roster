<?php

/**
 * Admin kullanici formu (create + edit ortak).
 *
 * JavaScript yalniz gorunum icindir: role degisince ilgili profil alanlari
 * gosterilir. Backend validation her zaman role gore yeniden calisir
 * (UserService::validate).
 *
 * @var string      $csrf
 * @var string      $action     Form POST hedefi
 * @var array       $errors
 * @var array       $old
 * @var array|null  $user       Duzenlemede mevcut kullanici (profile dahil)
 * @var bool        $isSelf     Admin kendi kaydini duzenliyor mu
 */

$user = $user ?? null;
$profile = $user['profile'] ?? [];
$isSelf = $isSelf ?? false;

/** old > mevcut kayit > varsayilan */
$value = function (string $key, $default = '') use ($old, $user, $profile) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if ($user !== null && array_key_exists($key, $user) && $user[$key] !== null) {
        return $user[$key];
    }

    if (array_key_exists($key, $profile) && $profile[$key] !== null) {
        return $profile[$key];
    }

    return $default;
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};

$currentRole = (string) $value('role', 'member');

$activityLevels = [
    '' => t('Seçiniz'),
    'sedentary' => t('Hareketsiz'),
    'light' => t('Az hareketli'),
    'moderate' => t('Orta'),
    'active' => t('Aktif'),
    'very_active' => t('Çok aktif'),
];
?>
<?php if (!empty($errors['general'])): ?>
    <div class="alert"><?= e($errors['general']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" class="form" data-user-form>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="card stack">
        <h2 class="card__title"><?= e(t('Hesap Bilgileri')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Ad')) ?></span>
            <input type="text" name="first_name" value="<?= e($value('first_name')) ?>" required>
            <?= $error('first_name') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Soyad')) ?></span>
            <input type="text" name="last_name" value="<?= e($value('last_name')) ?>" required>
            <?= $error('last_name') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('E-posta')) ?></span>
            <input type="email" name="email" value="<?= e($value('email')) ?>" required>
            <?= $error('email') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Telefon')) ?></span>
            <input type="text" name="phone" value="<?= e($value('phone')) ?>">
            <?= $error('phone') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Rol')) ?></span>
            <select name="role" data-role-select>
                <?php foreach (['admin' => t('Yönetici'), 'trainer' => t('Eğitmen'), 'member' => t('Üye')] as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $currentRole === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('role') ?>
            <?php if ($isSelf): ?>
                <span class="field__hint"><?= e(t('Kendi yönetici rolünüzü değiştiremezsiniz.')) ?></span>
            <?php endif; ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Durum')) ?></span>
            <select name="status">
                <?php foreach (['active' => t('Aktif'), 'passive' => t('Pasif')] as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= (string) $value('status', 'active') === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('status') ?>
            <?php if ($isSelf): ?>
                <span class="field__hint"><?= e(t('Kendi hesabınızı pasife alamazsınız.')) ?></span>
            <?php endif; ?>
        </label>
    </div>

    <div class="card stack">
        <h2 class="card__title"><?= e(t('Şifre')) ?></h2>

        <?php if ($user !== null): ?>
            <p class="muted"><?= e(t('Boş bırakırsanız mevcut şifre değişmez.')) ?></p>
        <?php endif; ?>

        <label class="field">
            <span class="field__label"><?= e(t('Şifre')) ?></span>
            <input type="password" name="password" autocomplete="new-password" <?= $user === null ? 'required' : '' ?>>
            <?= $error('password') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Şifre (tekrar)')) ?></span>
            <input type="password" name="password_confirmation" autocomplete="new-password">
            <?= $error('password_confirmation') ?>
        </label>
    </div>

    <div class="card stack" data-role-fields="trainer" <?= $currentRole === 'trainer' ? '' : 'hidden' ?>>
        <h2 class="card__title"><?= e(t('Eğitmen Bilgileri')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Uzmanlık')) ?></span>
            <input type="text" name="specialization" value="<?= e($value('specialization')) ?>">
            <?= $error('specialization') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Deneyim (yıl)')) ?></span>
            <input type="number" name="experience_years" min="0" step="1" value="<?= e($value('experience_years')) ?>">
            <?= $error('experience_years') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Hakkında')) ?></span>
            <textarea name="bio" rows="3"><?= e($value('bio')) ?></textarea>
            <?= $error('bio') ?>
        </label>
    </div>

    <div class="card stack" data-role-fields="member" <?= $currentRole === 'member' ? '' : 'hidden' ?>>
        <h2 class="card__title"><?= e(t('Üye Bilgileri')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Boy (cm)')) ?></span>
            <input type="number" name="height" min="0" step="0.1" value="<?= e($value('height')) ?>">
            <?= $error('height') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Hedef kilo (kg)')) ?></span>
            <input type="number" name="target_weight" min="0" step="0.1" value="<?= e($value('target_weight')) ?>">
            <?= $error('target_weight') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Aktivite seviyesi')) ?></span>
            <select name="activity_level">
                <?php foreach ($activityLevels as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= (string) $value('activity_level') === (string) $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('activity_level') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Günlük kalori hedefi')) ?></span>
            <input type="number" name="daily_calorie_target" min="1" step="1" value="<?= e($value('daily_calorie_target')) ?>">
            <?= $error('daily_calorie_target') ?>
        </label>
    </div>

    <button type="submit"><?= $user === null ? t('Kullanıcıyı Oluştur') : t('Değişiklikleri Kaydet') ?></button>
</form>
