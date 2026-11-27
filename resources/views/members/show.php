<?php

/**
 * Uye detayi.
 *
 * Bu ekrana erisim MemberController icinde
 * OwnershipMiddleware::requireTrainerMember() ile korunur.
 *
 * @var array      $member
 * @var array|null $assignment     Trainer icin atama kaydi, admin icin null
 * @var array|null $lastNutrition   Uyenin en son beslenme kaydi (salt okunur)
 * @var array|null $lastMeasurement Uyenin en son olcum kaydi (salt okunur)
 * @var array      $creditSummary   Kredi ozeti
 * @var array      $lessonHistory   Son katilim kayitlari
 * @var array      $lessonStats     Katilim istatistikleri
 * @var array      $trainerNotes    Son PT notlari (trainer: kendi, admin: tumu)
 * @var int        $trainerNoteCount
 * @var string     $csrf
 */

use App\Core\Auth;
use App\Services\TrainerNoteService;

$activityLabels = [
    'sedentary' => t('Hareketsiz'),
    'light' => t('Az hareketli'),
    'moderate' => t('Orta'),
    'active' => t('Aktif'),
    'very_active' => t('Çok aktif'),
];

$initials = mb_strtoupper(
    mb_substr((string) $member['first_name'], 0, 1) . mb_substr((string) $member['last_name'], 0, 1)
);

$rows = [
    t('E-posta') => $member['email'],
    t('Telefon') => $member['phone'],
    t('Doğum tarihi') => $member['birth_date'],
    t('Boy') => $member['height'] !== null ? display_number($member['height']) . ' cm' : null,
    t('Hedef kilo') => $member['target_weight'] !== null ? display_number($member['target_weight']) . ' kg' : null,
    t('Aktivite seviyesi') => $activityLabels[$member['activity_level']] ?? $member['activity_level'],
    t('Günlük kalori hedefi') => $member['daily_calorie_target'],
];

if ($assignment !== null) {
    // Business date; UI genelinde oldugu gibi okunabilir etikete cevrilir.
    $rows[t('Atama başlangıcı')] = $assignment['start_date']
        ? business_date_label($assignment['start_date'])
        : null;
    $rows[t('Atama bitişi')] = $assignment['end_date']
        ? business_date_label($assignment['end_date'])
        : null;
}

// Uye detayinda PT notlari GERCEK veridir (Phase 9).
// Uyenin KENDI kisisel notlari (notes) burada HICBIR SEKILDE gosterilmez.
$isAdminViewer = (Auth::user()['role'] ?? '') === 'admin';
$trainerNotes = $trainerNotes ?? [];
$trainerNoteCount = $trainerNoteCount ?? 0;
?>
<div class="page">
    <div class="card">
        <div class="list__item list__item--plain">
            <span class="avatar"><?= e($initials) ?></span>
            <span class="list__body">
                <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
                <span class="list__meta"><?= e($member['email']) ?></span>
            </span>
            <span class="chip <?= $member['status'] === 'active' ? 'chip--success' : 'chip--warning' ?>">
                <?= $member['status'] === 'active' ? t('Aktif') : t('Pasif') ?>
            </span>
        </div>
    </div>

    <div class="card">
        <h2 class="card__title"><?= e(t('Bilgiler')) ?></h2>

        <dl class="detail-list">
            <?php foreach ($rows as $label => $value): ?>
                <div class="detail-list__row">
                    <dt><?= e($label) ?></dt>
                    <dd><?= e(($value === null || $value === '') ? '—' : (string) $value) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>

    <?php if ($assignment !== null && !empty($assignment['notes'])): ?>
        <div class="card">
            <h2 class="card__title"><?= e(t('Atama Notu')) ?></h2>
            <p class="muted"><?= e($assignment['notes']) ?></p>
        </div>
    <?php endif; ?>

    <section class="section" aria-labelledby="measurement-title">
        <div class="section__head">
            <h2 class="section__title" id="measurement-title"><?= e(t('Son Ölçümler')) ?></h2>
            <a class="section__link" href="<?= e(url('/members/' . (int) $member['id'] . '/measurements')) ?>"><?= e(t('Tüm Ölçümleri Gör')) ?></a>
        </div>

        <?php if ($lastMeasurement): ?>
            <div class="card stack">
                <div class="row-between">
                    <span class="list__title"><?= e(business_date_label($lastMeasurement['measurement_date'])) ?></span>
                    <span class="chip"><?= e(t('Son ölçüm')) ?></span>
                </div>

                <div class="measure-grid">
                    <?php foreach (App\Services\MeasurementService::DELTA_FIELDS as $field): ?>
                        <div class="measure-tile">
                            <span class="measure-tile__label">
                                <?= e(App\Services\MeasurementService::FIELDS[$field]['label']) ?>
                            </span>
                            <span class="measure-tile__value"><?= e(measurement_value($lastMeasurement, $field)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('scale', 20) ?></span>
                <p class="muted"><?= e(t('Bu üyenin ölçüm kaydı bulunmuyor.')) ?></p>
            </div>
        <?php endif; ?>
    </section>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/appointments/create?member_id=' . (int) $member['id'])) ?>"><?= e(t('Randevu Oluştur')) ?></a>
    </div>

    <section class="section" aria-labelledby="credit-title">
        <div class="section__head">
            <h2 class="section__title" id="credit-title"><?= e(t('Ders Kredisi')) ?></h2>
            <a class="section__link" href="<?= e(url('/members/' . (int) $member['id'] . '/packages')) ?>"><?= e(t('Paketler')) ?></a>
        </div>

        <?php $summary = $creditSummary; $canManage = true; ?>
        <?php require base_path('resources/views/partials/credit-summary.php'); ?>
    </section>

    <section class="section" aria-labelledby="lesson-history-title">
        <div class="section__head">
            <h2 class="section__title" id="lesson-history-title"><?= e(t('Dersler')) ?></h2>
            <a class="section__link" href="<?= e(url('/members/' . (int) $member['id'] . '/lesson-history')) ?>"><?= e(t('Tüm Geçmiş')) ?></a>
        </div>

        <div class="stats">
            <div class="stat">
                <span class="stat__value"><?= e((string) (int) $lessonStats['attended']) ?></span>
                <span class="stat__label"><?= e(t('Katıldığı ders')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) (int) $lessonStats['absent']) ?></span>
                <span class="stat__label"><?= e(t('Gelmedi')) ?></span>
            </div>
        </div>

        <?php if (!$lessonHistory): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                <p class="muted"><?= e(t('Bu üyenin ders katılım kaydı bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($lessonHistory as $record): ?>
                    <div class="lesson-history-row">
                        <span class="lesson-history-row__date">
                            <?= e(local_datetime($record['start_at'], 'd.m.Y')) ?><br>
                            <span class="muted"><?= e(local_datetime($record['start_at'], 'H:i')) ?></span>
                        </span>
                        <span class="lesson-history-row__body">
                            <span class="lesson-history-row__title"><?= e($record['title']) ?></span>
                            <span class="lesson-history-row__meta">
                                <?= $record['lesson_type'] === 'private' ? t('Özel') : t('Grup') ?>
                            </span>
                        </span>
                        <span class="lesson-history-row__side">
                            <?= participant_status_badge($record['participant_status']) ?>
                            <?php if ((int) $record['credit_delta'] !== 0): ?>
                                <?= credit_amount_label((int) $record['credit_delta']) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="nutrition-title">
        <div class="section__head">
            <h2 class="section__title" id="nutrition-title"><?= e(t('Kalori')) ?></h2>
            <a class="section__link" href="<?= e(url('/members/' . (int) $member['id'] . '/nutrition')) ?>"><?= e(t('Tümünü Gör')) ?></a>
        </div>

        <?php if ($lastNutrition): ?>
            <div class="card stack">
                <div class="row-between">
                    <span class="list__title"><?= e(business_date_label($lastNutrition['date'])) ?></span>
                    <span class="chip"><?= e(t('Son kayıt')) ?></span>
                </div>

                <dl class="detail-list">
                    <div class="detail-list__row">
                        <dt><?= e(t('Tüketilen')) ?></dt>
                        <dd><?= e((string) (int) $lastNutrition['calorie_consumed']) ?> kcal</dd>
                    </div>
                    <div class="detail-list__row">
                        <dt><?= e(t('Hedef')) ?></dt>
                        <dd><?= e($lastNutrition['calorie_target'] === null ? '—' : (string) (int) $lastNutrition['calorie_target']) ?> kcal</dd>
                    </div>
                    <div class="detail-list__row">
                        <dt>Protein</dt>
                        <dd><?= e(display_number($lastNutrition['protein'])) ?> g</dd>
                    </div>
                </dl>
            </div>
        <?php else: ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('flame', 20) ?></span>
                <p class="muted"><?= e(t('Bu üyenin beslenme kaydı bulunmuyor.')) ?></p>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="trainer-notes-title">
        <div class="section__head">
            <h2 class="section__title" id="trainer-notes-title"><?= e(t('PT Notları')) ?></h2>
            <a class="section__link"
               href="<?= e(url('/members/' . (int) $member['id'] . '/trainer-notes')) ?>"><?= e(t('Tüm PT Notları')) ?></a>
        </div>

        <?php if ($isAdminViewer): ?>
            <p class="muted"><?= e(t('Yönetici görünümü salt okunurdur; not ekleme/düzenleme eğitmene aittir.')) ?></p>
        <?php endif; ?>

        <?php if (!$trainerNotes): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('note', 20) ?></span>
                <p class="muted">
                    <?= $isAdminViewer
                        ? t('Bu üye için kayıtlı PT notu bulunmuyor.')
                        : t('Bu üye için henüz not eklemediniz.') ?>
                </p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($trainerNotes as $trainerNote): ?>
                    <a class="note-card note-card--compact"
                       href="<?= e(url('/members/' . (int) $member['id'] . '/trainer-notes')) ?>">
                        <span class="note-card__head">
                            <span class="note-card__meta">
                                <?= e(local_datetime($trainerNote['created_at'], 'd.m.Y · H:i')) ?>
                            </span>
                            <?php if ($isAdminViewer && isset($trainerNote['trainer_first_name'])): ?>
                                <span class="chip">
                                    <?= e($trainerNote['trainer_first_name'] . ' ' . $trainerNote['trainer_last_name']) ?>
                                </span>
                            <?php endif; ?>
                        </span>

                        <span class="note-card__preview">
                            <?= note_preview($trainerNote['note'], TrainerNoteService::PREVIEW_LENGTH) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$isAdminViewer): ?>
            <form method="post"
                  action="<?= e(url('/members/' . (int) $member['id'] . '/trainer-notes')) ?>"
                  class="form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="from" value="member">

                <div class="card stack">
                    <h2 class="card__title"><?= e(t('Yeni PT Notu')) ?></h2>

                    <label class="field">
                        <span class="field__label"><?= e(t('Not')) ?></span>
                        <textarea name="note" rows="3"
                                  maxlength="<?= e((string) TrainerNoteService::MAX_NOTE) ?>"
                                  required></textarea>
                    </label>

                    <button type="submit"><?= e(t('+ PT Notu Ekle')) ?></button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>
