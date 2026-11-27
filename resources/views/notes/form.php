<?php

/**
 * Kisisel not formu (create + edit ortak).
 *
 * Formda user_id YOKTUR; sahiplik her zaman Auth::id() ile belirlenir.
 * note_date bir business date'tir ve not bir hatirlatici olmadigi icin
 * GELECEK tarih kabul edilir.
 *
 * @var string     $csrf
 * @var string     $action
 * @var string     $today
 * @var array      $errors
 * @var array      $old
 * @var array|null $note
 */

use App\Services\NoteService;

$note = $note ?? null;

$value = function (string $key, $default = '') use ($old, $note) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if ($note !== null && array_key_exists($key, $note) && $note[$key] !== null) {
        return $note[$key];
    }

    return $default;
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};

$isPinned = (string) $value('is_pinned', '0') === '1';
?>
<?php if (!empty($errors['general'])): ?>
    <div class="alert"><?= e($errors['general']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="card stack">
        <label class="field">
            <span class="field__label"><?= e(t('Başlık')) ?></span>
            <input type="text" name="title" maxlength="<?= e((string) NoteService::MAX_TITLE) ?>"
                   value="<?= e((string) $value('title')) ?>" required>
            <?= $error('title') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Not')) ?></span>
            <textarea name="content" rows="8"
                      maxlength="<?= e((string) NoteService::MAX_CONTENT) ?>"
                      required><?= e((string) $value('content')) ?></textarea>
            <span class="field__hint"><?= e(t('En fazla')) ?> <?= e((string) NoteService::MAX_CONTENT) ?> <?= e(t('karakter.')) ?></span>
            <?= $error('content') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Tarih')) ?></span>
            <input type="date" name="note_date" value="<?= e((string) $value('note_date', $today)) ?>" required>
            <span class="field__hint"><?= e(t('İleri tarihli not oluşturabilirsiniz.')) ?></span>
            <?= $error('note_date') ?>
        </label>

        <label class="field checkbox-row">
            <input type="hidden" name="is_pinned" value="0">
            <input type="checkbox" name="is_pinned" value="1" <?= $isPinned ? 'checked' : '' ?>>
            <span><?= e(t('Notu sabitle')) ?></span>
        </label>
    </div>

    <button type="submit"><?= e(t('Kaydet')) ?></button>
</form>
