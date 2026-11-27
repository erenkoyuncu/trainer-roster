<?php

/**
 * Egitmen - uye atama yonetimi.
 *
 * Select listeleri yalniz dogru role sahip aktif kullanicilari icerir,
 * ancak asil rol dogrulamasi her zaman AssignmentService icinde
 * database uzerinden tekrar yapilir.
 *
 * @var array       $assignments
 * @var array       $trainers
 * @var array       $members
 * @var string      $csrf
 * @var string      $today
 * @var array       $errors
 * @var array       $old
 * @var string|null $success
 * @var string|null $error
 */

$old = $old ?? [];

$value = function (string $key, $default = '') use ($old) {
    return array_key_exists($key, $old) ? $old[$key] : $default;
};

$fieldError = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors['general'])): ?>
        <div class="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <a class="button-link button-link--ghost" href="<?= e(url('/admin/users')) ?>"><?= e(t('Kullanıcılar')) ?></a>
    </div>

    <?php if (!$trainers || !$members): ?>
        <div class="card card--empty">
            <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
            <p class="muted"><?= e(t('Atama yapabilmek için en az bir aktif eğitmen ve bir aktif üye gerekir.')) ?></p>
        </div>
    <?php else: ?>
        <form method="post" action="<?= e(url('/admin/assignments')) ?>" class="card stack">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

            <h2 class="card__title"><?= e(t('Yeni Atama')) ?></h2>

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
                <?= $fieldError('trainer_id') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Üye')) ?></span>
                <select name="member_id" required>
                    <option value=""><?= e(t('Seçiniz')) ?></option>
                    <?php foreach ($members as $member): ?>
                        <option value="<?= e((string) $member['id']) ?>"
                            <?= (string) $value('member_id') === (string) $member['id'] ? 'selected' : '' ?>>
                            <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('member_id') ?>
            </label>

            <div class="filters__row">
                <label class="field">
                    <span class="field__label"><?= e(t('Başlangıç')) ?></span>
                    <input type="date" name="start_date" value="<?= e($value('start_date', $today)) ?>">
                    <?= $fieldError('start_date') ?>
                </label>

                <label class="field">
                    <span class="field__label"><?= e(t('Bitiş')) ?></span>
                    <input type="date" name="end_date" value="<?= e($value('end_date')) ?>">
                    <?= $fieldError('end_date') ?>
                </label>
            </div>

            <label class="field">
                <span class="field__label"><?= e(t('Durum')) ?></span>
                <select name="status">
                    <?php foreach (['active' => t('Aktif'), 'passive' => t('Pasif')] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= (string) $value('status', 'active') === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('status') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Not')) ?></span>
                <textarea name="notes" rows="2"><?= e($value('notes')) ?></textarea>
                <?= $fieldError('notes') ?>
            </label>

            <button type="submit"><?= e(t('Atamayı Kaydet')) ?></button>
        </form>
    <?php endif; ?>

    <section class="section">
        <div class="section__head">
            <h2 class="section__title"><?= e(t('Mevcut Atamalar')) ?></h2>
        </div>

        <?php if (!$assignments): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                <p class="muted"><?= e(t('Henüz atama bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($assignments as $assignment): ?>
                    <div class="list__item list__item--stacked">
                        <div class="list__body">
                            <span class="list__title">
                                <?= e($assignment['trainer_first_name'] . ' ' . $assignment['trainer_last_name']) ?>
                                &rarr;
                                <?= e($assignment['member_first_name'] . ' ' . $assignment['member_last_name']) ?>
                            </span>
                            <span class="list__meta">
                                <?= e($assignment['member_email']) ?>
                                &middot;
                                <?= e($assignment['start_date'] ?? '—') ?> / <?= e($assignment['end_date'] ?? '—') ?>
                            </span>
                            <?php if (!empty($assignment['notes'])): ?>
                                <span class="list__meta"><?= e($assignment['notes']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="list__actions">
                            <span class="chip <?= $assignment['status'] === 'active' ? 'chip--success' : 'chip--warning' ?>">
                                <?= $assignment['status'] === 'active' ? t('Aktif') : t('Pasif') ?>
                            </span>

                            <form method="post"
                                  action="<?= e(url('/admin/assignments/' . (int) $assignment['id'] . '/status')) ?>">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="status"
                                       value="<?= $assignment['status'] === 'active' ? 'passive' : 'active' ?>">
                                <button type="submit" class="button--small">
                                    <?= $assignment['status'] === 'active' ? t('Pasife Al') : t('Aktifleştir') ?>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
