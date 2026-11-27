<?php

/**
 * Kisisel not detayi.
 *
 * Sahiplik NoteController::requireOwned() icinde dogrulanmistir.
 * Not govdesi HAM HTML olarak render EDILMEZ: once escape, sonra nl2br
 * (note_multiline).
 *
 * @var array       $note
 * @var string      $csrf
 * @var string|null $success
 * @var string|null $error
 */

$pinned = (int) $note['is_pinned'] === 1;
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card stack">
        <div class="row-between">
            <h2 class="card__title"><?= e($note['title']) ?></h2>
            <?= note_pin_badge($note['is_pinned']) ?>
        </div>

        <p class="muted"><?= e(business_date_label($note['note_date'])) ?></p>

        <p class="note-body"><?= note_multiline($note['content']) ?></p>
    </div>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/notes/' . (int) $note['id'] . '/edit')) ?>"><?= e(t('Düzenle')) ?></a>

        <form method="post" action="<?= e(url('/notes/' . (int) $note['id'] . '/pin')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button type="submit" class="button-link button-link--ghost">
                <?= $pinned ? t('Sabiti Kaldır') : t('Sabitle') ?>
            </button>
        </form>
    </div>
</div>
