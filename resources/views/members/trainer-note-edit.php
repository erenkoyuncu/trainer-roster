<?php

/**
 * PT notunu duzenle.
 *
 * Yazarlik TrainerNoteController::requireAuthored() icinde dogrulanmistir:
 * baska egitmenin notu veya baska uyenin baglamindan gelen not id'si bu
 * ekrana ulasmaz (403). Admin bu ekrana hic giremez.
 *
 * @var array  $member
 * @var array  $note
 * @var string $csrf
 * @var array  $errors
 * @var array  $old
 */

use App\Services\TrainerNoteService;

$memberId = (int) $member['id'];
$value = array_key_exists('note', $old) ? (string) $old['note'] : (string) $note['note'];
?>
<div class="page">
    <?php if (!empty($errors['general'])): ?>
        <div class="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <form method="post"
          action="<?= e(url('/members/' . $memberId . '/trainer-notes/' . (int) $note['id'])) ?>"
          class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

        <div class="card stack">
            <h2 class="card__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></h2>
            <p class="muted"><?= e(local_datetime($note['created_at'], 'd.m.Y · H:i')) ?> <?= e(t('tarihinde eklendi.')) ?></p>

            <label class="field">
                <span class="field__label"><?= e(t('Not')) ?></span>
                <textarea name="note" rows="6"
                          maxlength="<?= e((string) TrainerNoteService::MAX_NOTE) ?>"
                          required><?= e($value) ?></textarea>
                <?php if (!empty($errors['note'])): ?>
                    <span class="field__error"><?= e($errors['note']) ?></span>
                <?php endif; ?>
            </label>
        </div>

        <button type="submit"><?= e(t('Kaydet')) ?></button>
    </form>
</div>
