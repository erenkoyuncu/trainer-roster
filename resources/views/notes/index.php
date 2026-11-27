<?php

/**
 * Kisisel not listesi.
 *
 * Bu ekran YALNIZ giris yapmis kullanicinin KENDI notlarini gosterir
 * (NoteController::index -> NoteService::forUser(Auth::id())).
 * Baska bir kullanicinin notu bu listeye hicbir kosulda giremez.
 *
 * Siralama: sabitlenmis notlar once, sonra tarih, sonra id.
 *
 * @var array       $notes
 * @var string      $query
 * @var int         $total
 * @var string      $csrf
 * @var string|null $success
 * @var string|null $error
 */

use App\Services\NoteService;
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/notes/create')) ?>"><?= e(t('+ Yeni Not')) ?></a>
    </div>

    <?php if ($total > 0): ?>
        <form method="get" action="<?= e(url('/notes')) ?>" class="card filters">
            <label class="field">
                <span class="field__label"><?= e(t('Ara')) ?></span>
                <input type="search" name="q" value="<?= e($query) ?>" placeholder="<?= e(t('Başlık veya içerik')) ?>">
            </label>

            <button type="submit"><?= e(t('Ara')) ?></button>

            <?php if ($query !== ''): ?>
                <a class="button-link button-link--ghost" href="<?= e(url('/notes')) ?>"><?= e(t('Temizle')) ?></a>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <section class="section" aria-labelledby="notes-title">
        <div class="section__head">
            <h2 class="section__title" id="notes-title"><?= e(t('Notlarım')) ?></h2>
            <span class="muted"><?= e((string) count($notes)) ?></span>
        </div>

        <?php if (!$notes): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('note', 20) ?></span>
                <?php if ($query !== ''): ?>
                    <p class="muted"><?= e(t('Aramanızla eşleşen not bulunamadı.')) ?></p>
                <?php else: ?>
                    <p class="muted"><?= e(t('Henüz not eklemediniz.')) ?></p>
                    <p class="muted"><?= e(t('Kişisel notlarınızı yalnızca siz görebilirsiniz.')) ?></p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($notes as $item): ?>
                    <?php $pinned = (int) $item['is_pinned'] === 1; ?>
                    <div class="note-card<?= $pinned ? ' note-card--pinned' : '' ?>">
                        <a class="note-card__main" href="<?= e(url('/notes/' . (int) $item['id'])) ?>">
                            <span class="note-card__head">
                                <span class="note-card__title"><?= e($item['title']) ?></span>
                                <?= note_pin_badge($item['is_pinned']) ?>
                            </span>

                            <span class="note-card__preview">
                                <?= note_preview($item['content'], NoteService::PREVIEW_LENGTH) ?>
                            </span>

                            <span class="note-card__meta">
                                <?= e(business_date_label($item['note_date'])) ?>
                            </span>
                        </a>

                        <div class="note-card__actions">
                            <form method="post" action="<?= e(url('/notes/' . (int) $item['id'] . '/pin')) ?>">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <button type="submit" class="button-link button-link--ghost">
                                    <?= $pinned ? t('Sabiti Kaldır') : t('Sabitle') ?>
                                </button>
                            </form>

                            <a class="button-link button-link--ghost"
                               href="<?= e(url('/notes/' . (int) $item['id'] . '/edit')) ?>"><?= e(t('Düzenle')) ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
