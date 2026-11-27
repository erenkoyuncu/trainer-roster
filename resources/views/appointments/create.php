<?php

/**
 * Hizli randevu formu (private lesson).
 *
 * Formda trainer_id YOKTUR (admin haric): trainer icin her zaman Auth::id()
 * kullanilir. Uye listesi trainer icin yalniz ATANMIS uyeleri icerir; asil
 * yetki kontrolu AppointmentController::canBookFor() icinde tekrar yapilir.
 *
 * @var string $csrf
 * @var array  $currentUser
 * @var array  $members
 * @var array  $trainers
 * @var array  $durations
 * @var int    $defaultDuration
 * @var string $today
 * @var int    $preselectedMember
 * @var array  $errors
 * @var array  $old
 */

$value = function (string $key, $default = '') use ($old) {
    return array_key_exists($key, $old) ? $old[$key] : $default;
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};

$selectedMember = (string) $value('member_id', $preselectedMember > 0 ? (string) $preselectedMember : '');
$isAdmin = $currentUser['role'] === 'admin';
?>
<div class="page">
    <?php if (!empty($errors['general'])): ?>
        <div class="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <?php if (!$members): ?>
        <div class="card card--empty">
            <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
            <p class="muted">
                <?= $isAdmin
                    ? t('Sistemde aktif üye bulunmuyor.')
                    : t('Randevu oluşturmak için size atanmış aktif bir üye gerekiyor.') ?>
            </p>
        </div>
    <?php else: ?>
        <form method="post" action="<?= e(url('/appointments')) ?>" class="form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

            <div class="card stack">
                <h2 class="card__title"><?= e(t('Randevu')) ?></h2>

                <label class="field">
                    <span class="field__label"><?= e(t('Üye')) ?></span>
                    <select name="member_id" required>
                        <option value=""><?= e(t('Seçiniz')) ?></option>
                        <?php foreach ($members as $member): ?>
                            <option value="<?= e((string) $member['id']) ?>"
                                <?= $selectedMember === (string) $member['id'] ? 'selected' : '' ?>>
                                <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('member_id') ?>
                </label>

                <?php if ($isAdmin): ?>
                    <label class="field">
                        <span class="field__label"><?= e(t('Eğitmen')) ?></span>
                        <select name="trainer_id" required>
                            <option value=""><?= e(t('Seçiniz')) ?></option>
                            <?php foreach ($trainers as $trainer): ?>
                                <option value="<?= e((string) $trainer['id']) ?>"
                                    <?= (string) $value('trainer_id') === (string) $trainer['id'] ? 'selected' : '' ?>>
                                    <?= e($trainer['first_name'] . ' ' . $trainer['last_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $error('trainer_id') ?>
                    </label>
                <?php else: ?>
                    <label class="field">
                        <span class="field__label"><?= e(t('Eğitmen')) ?></span>
                        <input type="text"
                               value="<?= e($currentUser['first_name'] . ' ' . $currentUser['last_name']) ?>"
                               readonly disabled>
                        <span class="field__hint"><?= e(t('Randevu kendi hesabınıza kaydedilir.')) ?></span>
                    </label>
                <?php endif; ?>

                <div class="filters__row">
                    <label class="field">
                        <span class="field__label"><?= e(t('Tarih')) ?></span>
                        <input type="date" name="date" min="<?= e($today) ?>"
                               value="<?= e((string) $value('date', $today)) ?>" required>
                        <?= $error('date') ?>
                    </label>

                    <label class="field">
                        <span class="field__label"><?= e(t('Başlangıç')) ?></span>
                        <input type="time" name="time" step="300"
                               value="<?= e((string) $value('time', '18:00')) ?>" required>
                        <?= $error('time') ?>
                    </label>
                </div>

                <span class="field__hint"><?= e(t('Saatler Türkiye saatiyle (Europe/Istanbul) girilir.')) ?></span>

                <fieldset class="field duration" data-duration>
                    <legend class="field__label"><?= e(t('Süre')) ?></legend>

                    <div class="duration__options">
                        <?php foreach ($durations as $duration): ?>
                            <?php $checked = (int) $value('duration', $defaultDuration) === $duration; ?>
                            <label class="duration__option<?= $checked ? ' is-selected' : '' ?>">
                                <input type="radio" name="duration" value="<?= e((string) $duration) ?>"
                                    <?= $checked ? 'checked' : '' ?>>
                                <span><?= e((string) $duration) ?> <?= e(t('dk')) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?= $error('duration') ?>
                </fieldset>
            </div>

            <div class="card stack">
                <h2 class="card__title"><?= e(t('İsteğe Bağlı')) ?></h2>

                <label class="field">
                    <span class="field__label"><?= e(t('Başlık')) ?></span>
                    <input type="text" name="title" maxlength="120" value="<?= e((string) $value('title')) ?>">
                    <span class="field__hint"><?= e(t('Boş bırakılırsa "PT - Üye Adı" olarak oluşturulur.')) ?></span>
                    <?= $error('title') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Açıklama')) ?></span>
                    <textarea name="description" rows="2"><?= e((string) $value('description')) ?></textarea>
                    <?= $error('description') ?>
                </label>
            </div>

            <?= $error('start_at') ?>

            <p class="muted"><?= e(t('Kredi, üye "Geldi" olarak işaretlendiğinde düşülür.')) ?></p>

            <button type="submit"><?= e(t('Randevuyu Oluştur')) ?></button>
        </form>
    <?php endif; ?>
</div>
