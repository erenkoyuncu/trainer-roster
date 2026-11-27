<?php

/**
 * Ders detayi.
 *
 * Ayni view hem yonetici (trainer/admin) hem kayitli uye icin kullanilir;
 * yonetim blogu YALNIZ $canManage true iken render edilir. Erisim kontrolu
 * Controller'da (LessonService::canView / canManage) yapilir — view'daki
 * kosul tek basina yetki kontrolu degildir.
 *
 * @var array       $lesson
 * @var bool        $canManage
 * @var array       $participants
 * @var array       $assignable   Eklenebilir uye listesi (yalniz yonetici)
 * @var string|null $participantStatus  Uye kendi katilim durumu
 * @var string      $csrf
 * @var array       $errors
 * @var string|null $success
 * @var string|null $error
 */

$statusLabels = [
    'reserved' => t('Rezerve'),
    'attended' => t('Katıldı'),
    'cancelled' => t('İptal'),
    'absent' => t('Gelmedi'),
];

$isOpen = $lesson['status'] === 'active';
$isCancelled = $lesson['status'] === 'cancelled';
$isFull = (int) $lesson['taken'] >= (int) $lesson['capacity'];

// Zaten ekli uyeler secim listesinden cikarilir (asil duplicate kontrolu serviste).
$existingIds = [];
foreach ($participants as $participant) {
    $existingIds[] = (int) $participant['member_id'];
}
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
            <h2 class="card__title"><?= e($lesson['title']) ?></h2>
            <?= lesson_type_badge($lesson['lesson_type']) ?>
        </div>

        <dl class="detail-list">
            <div class="detail-list__row">
                <dt><?= e(t('Eğitmen')) ?></dt>
                <dd><?= e($lesson['trainer_first_name'] . ' ' . $lesson['trainer_last_name']) ?></dd>
            </div>
            <div class="detail-list__row">
                <dt>Tarih / Saat</dt>
                <dd><?= e(lesson_time_range($lesson)) ?></dd>
            </div>
            <div class="detail-list__row">
                <dt><?= e(t('Kapasite')) ?></dt>
                <dd><?= e(lesson_capacity_label($lesson)) ?></dd>
            </div>
            <div class="detail-list__row">
                <dt><?= e(t('Durum')) ?></dt>
                <dd><?= lesson_status_badge($lesson['status']) ?></dd>
            </div>
            <?php if ($participantStatus !== null): ?>
                <div class="detail-list__row">
                    <dt><?= e(t('Katılım durumunuz')) ?></dt>
                    <dd><?= participant_status_badge($participantStatus) ?></dd>
                </div>
            <?php endif; ?>
        </dl>

        <?php if (!empty($lesson['description'])): ?>
            <p class="muted"><?= e($lesson['description']) ?></p>
        <?php endif; ?>

        <?php if ($lesson['status'] === 'cancelled'): ?>
            <div class="alert"><?= e(t('Bu ders iptal edilmiştir.')) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($canManage): ?>
        <div class="toolbar">
            <a class="button-link button-link--ghost" href="<?= e(url('/lessons/' . (int) $lesson['id'] . '/edit')) ?>">
                <?= e(t('Dersi Düzenle')) ?>
            </a>

            <?php foreach (['active' => t('Aktifleştir'), 'completed' => t('Tamamlandı'), 'cancelled' => t('İptal Et')] as $key => $label): ?>
                <?php if (!$isCancelled && $lesson['status'] !== $key): ?>
                    <form method="post" action="<?= e(url('/lessons/' . (int) $lesson['id'] . '/status')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="status" value="<?= e($key) ?>">
                        <button type="submit" class="button--small"><?= e($label) ?></button>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <section class="section">
            <div class="section__head">
                <h2 class="section__title"><?= e(t('Katılımcılar')) ?></h2>
                <span class="muted"><?= e(lesson_capacity_label($lesson)) ?></span>
            </div>

            <?php if ($participants): ?>
                <?php /* Yoklama sayaci. Toplu isaretleme YOKTUR: kredisi olmayan
                         uyede islem reddedilecegi icin her katilimci tek tek onaylanir. */ ?>
                <div class="stats stats--three">
                    <div class="stat">
                        <span class="stat__value"><?= e((string) (int) $attendance['attended']) ?></span>
                        <span class="stat__label"><?= e(t('Geldi')) ?></span>
                    </div>
                    <div class="stat">
                        <span class="stat__value"><?= e((string) (int) $attendance['absent']) ?></span>
                        <span class="stat__label"><?= e(t('Gelmedi')) ?></span>
                    </div>
                    <div class="stat">
                        <span class="stat__value"><?= e((string) (int) $attendance['reserved']) ?></span>
                        <span class="stat__label"><?= e(t('Bekliyor')) ?></span>
                    </div>
                </div>

                <?php if (!$isCancelled && (int) $attendance['reserved'] > 0 && $lesson['end_at'] < utc_now()): ?>
                    <div class="alert"><?= e(t('Ders sona erdi,')) ?> <?= e((string) (int) $attendance['reserved']) ?> <?= e(t('katılımcının yoklaması bekliyor.')) ?></div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!$participants): ?>
                <div class="card card--empty">
                    <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                    <p class="muted"><?= e(t('Bu derse henüz katılımcı eklenmemiş.')) ?></p>
                </div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($participants as $participant): ?>
                        <?php
                        $initials = mb_strtoupper(
                            mb_substr((string) $participant['first_name'], 0, 1)
                            . mb_substr((string) $participant['last_name'], 0, 1)
                        );
                        ?>
                        <div class="list__item list__item--stacked">
                            <span class="avatar"><?= e($initials) ?></span>

                            <span class="list__body">
                                <span class="list__title">
                                    <?= e($participant['first_name'] . ' ' . $participant['last_name']) ?>
                                </span>
                                <span class="list__meta"><?= e($participant['email']) ?></span>
                                <span class="list__meta"><?= participant_status_badge($participant['status']) ?></span>
                            </span>

                            <?php if (!$isCancelled): ?>
                            <?php $statusUrl = url('/lessons/' . (int) $lesson['id'] . '/members/' . (int) $participant['member_id'] . '/status'); ?>
                            <div class="attendance">
                                <?php /* Mobilde iki ana aksiyon belirgin: Geldi (kredi duser) / Gelmedi (dusmez). */ ?>
                                <div class="attendance__primary">
                                    <form method="post" action="<?= e($statusUrl) ?>">
                                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="status" value="attended">
                                        <button type="submit"
                                                class="button--small attendance__btn<?= $participant['status'] === 'attended' ? ' is-current' : '' ?>">
                                            <?= e(t('Geldi')) ?>
                                        </button>
                                    </form>

                                    <form method="post" action="<?= e($statusUrl) ?>">
                                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="status" value="absent">
                                        <button type="submit"
                                                class="button--small attendance__btn<?= $participant['status'] === 'absent' ? ' is-current' : '' ?>">
                                            <?= e(t('Gelmedi')) ?>
                                        </button>
                                    </form>
                                </div>

                                <?php /* Rezerve / Iptal ikincil aksiyon olarak kalir. */ ?>
                                <form method="post" action="<?= e($statusUrl) ?>" class="participant-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <select name="status" aria-label="<?= e(t('Katılım durumu')) ?>">
                                        <?php foreach ($statusLabels as $key => $label): ?>
                                            <option value="<?= e($key) ?>" <?= $participant['status'] === $key ? 'selected' : '' ?>>
                                                <?= e($label) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="button--small"><?= e(t('Kaydet')) ?></button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if (!$isOpen): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                <p class="muted"><?= e(t('İptal edilmiş veya tamamlanmış derse yeni katılımcı eklenemez.')) ?></p>
            </div>
        <?php elseif ($isFull): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                <p class="muted"><?= e(t('Ders kapasitesi dolu.')) ?></p>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url('/lessons/' . (int) $lesson['id'] . '/members')) ?>" class="card stack">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

                <h2 class="card__title"><?= e(t('Katılımcı Ekle')) ?></h2>

                <?php if ($lesson['lesson_type'] === 'private'): ?>
                    <p class="muted"><?= e(t('Özel derse yalnızca size atanmış üyeler eklenebilir.')) ?></p>
                <?php endif; ?>

                <label class="field">
                    <span class="field__label"><?= e(t('Üye')) ?></span>
                    <select name="member_id" required>
                        <option value=""><?= e(t('Seçiniz')) ?></option>
                        <?php foreach ($assignable as $member): ?>
                            <?php if (in_array((int) $member['id'], $existingIds, true)) { continue; } ?>
                            <option value="<?= e((string) $member['id']) ?>">
                                <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['member_id'])): ?>
                        <span class="field__error"><?= e($errors['member_id']) ?></span>
                    <?php endif; ?>
                </label>

                <button type="submit"><?= e(t('Katılımcı Ekle')) ?></button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
