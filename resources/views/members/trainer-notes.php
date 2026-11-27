<?php

/**
 * PT not gecmisi — uye baglaminda.
 *
 * Trainer: yalniz KENDI yazdigi notlar listelenir ve duzenlenebilir.
 * Admin: tum egitmenlerin notlarini SALT OKUNUR gorur; ekleme/duzenleme
 *        aksiyonu render EDILMEZ ve backend'de de reddedilir.
 * Uye:    bu ekrana hicbir kosulda erisemez (403).
 *
 * @var array  $member
 * @var array  $notes
 * @var bool   $isAdmin
 * @var int    $currentTrainerId
 * @var string $csrf
 * @var array  $errors
 * @var array  $old
 * @var string|null $success
 * @var string|null $error
 */

use App\Services\TrainerNoteService;

$memberId = (int) $member['id'];
$oldNote = (string) ($old['note'] ?? '');
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
            <span class="chip"><?= $isAdmin ? t('Salt okunur') : t('PT notlarım') ?></span>
        </div>
        <p class="muted"><?= e(t('Bu notlar üyeye gösterilmez.')) ?></p>
    </div>

    <?php if (!$isAdmin): ?>
        <form method="post" action="<?= e(url('/members/' . $memberId . '/trainer-notes')) ?>" class="form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

            <div class="card stack">
                <h2 class="card__title"><?= e(t('Yeni PT Notu')) ?></h2>

                <label class="field">
                    <span class="field__label"><?= e(t('Not')) ?></span>
                    <textarea name="note" rows="4"
                              maxlength="<?= e((string) TrainerNoteService::MAX_NOTE) ?>"
                              required><?= e($oldNote) ?></textarea>
                    <?php if (!empty($errors['note'])): ?>
                        <span class="field__error"><?= e($errors['note']) ?></span>
                    <?php endif; ?>
                </label>

                <button type="submit"><?= e(t('Kaydet')) ?></button>
            </div>
        </form>
    <?php endif; ?>

    <section class="section" aria-labelledby="trainer-notes-title">
        <div class="section__head">
            <h2 class="section__title" id="trainer-notes-title"><?= e(t('PT Notları')) ?></h2>
            <span class="muted"><?= e((string) count($notes)) ?></span>
        </div>

        <?php if (!$notes): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('note', 20) ?></span>
                <p class="muted">
                    <?= $isAdmin
                        ? t('Bu üye için kayıtlı PT notu bulunmuyor.')
                        : t('Bu üye için henüz not eklemediniz.') ?>
                </p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($notes as $item): ?>
                    <div class="note-card">
                        <div class="note-card__head">
                            <span class="note-card__meta">
                                <?= e(local_datetime($item['created_at'], 'd.m.Y · H:i')) ?>
                            </span>

                            <?php if ($isAdmin && isset($item['trainer_first_name'])): ?>
                                <span class="chip">
                                    <?= e($item['trainer_first_name'] . ' ' . $item['trainer_last_name']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <p class="note-body"><?= note_multiline($item['note']) ?></p>

                        <?php if (!$isAdmin && (int) $item['trainer_id'] === $currentTrainerId): ?>
                            <div class="note-card__actions">
                                <a class="button-link button-link--ghost"
                                   href="<?= e(url('/members/' . $memberId . '/trainer-notes/' . (int) $item['id'] . '/edit')) ?>">
                                    <?= e(t('Düzenle')) ?>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
