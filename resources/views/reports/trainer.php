<?php

/**
 * Egitmen raporu.
 *
 * Kapsam ReportController'da sabitlenmistir: yalnizca lessons.trainer_id =
 * Auth::id() olan dersler ve hali hazirda AKTIF atanmis uyeler.
 *
 * @var array $range
 * @var array $rangeErrors
 * @var int   $maxRangeDays
 * @var int   $lessonLimit
 * @var string $today
 * @var array $summary
 * @var array $members
 * @var array $lessons
 */

$lessonCounts = $summary['lessons'];
$attendance = $summary['attendance'];
?>
<div class="page">
    <?php require base_path('resources/views/reports/filter.php'); ?>

    <section class="section" aria-labelledby="lesson-summary-title">
        <div class="section__head">
            <h2 class="section__title" id="lesson-summary-title"><?= e(t('Dersler')) ?></h2>
        </div>

        <div class="stats stats--three">
            <div class="stat">
                <span class="stat__value"><?= e((string) $lessonCounts['total']) ?></span>
                <span class="stat__label"><?= e(t('Toplam ders')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $lessonCounts['completed']) ?></span>
                <span class="stat__label"><?= e(t('Tamamlanan')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $lessonCounts['cancelled']) ?></span>
                <span class="stat__label"><?= e(t('İptal edilen')) ?></span>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="attendance-summary-title">
        <div class="section__head">
            <h2 class="section__title" id="attendance-summary-title"><?= e(t('Katılım')) ?></h2>
        </div>

        <div class="stats stats--three">
            <div class="stat">
                <span class="stat__value"><?= e((string) $attendance['attended']) ?></span>
                <span class="stat__label"><?= e(t('Geldi')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $attendance['absent']) ?></span>
                <span class="stat__label"><?= e(t('Gelmedi')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= report_rate($summary['rate']) ?></span>
                <span class="stat__label"><?= e(t('Katılım oranı')) ?></span>
            </div>
        </div>

        <div class="stats">
            <div class="stat">
                <span class="stat__value"><?= e((string) $summary['pending']) ?></span>
                <span class="stat__label"><?= e(t('Yoklama bekleyen')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= report_delta((int) $summary['credit_delta']) ?></span>
                <span class="stat__label"><?= e(t('Tüketilen kredi (net)')) ?></span>
            </div>
        </div>

        <p class="muted">
            <?= e(t('Katılım oranı')) ?> <strong><?= e(t('Geldi / (Geldi + Gelmedi)')) ?></strong> <?= e(t('olarak hesaplanır; rezerve ve iptal kayıtları paydaya dâhil edilmez. Kredi hareketi bu dönemde')) ?> <strong><?= e(t('yapılan derslere')) ?></strong> <?= e(t('göre toplanır.')) ?>
        </p>
    </section>

    <section class="section" aria-labelledby="member-breakdown-title">
        <div class="section__head">
            <h2 class="section__title" id="member-breakdown-title"><?= e(t('Üye Dökümü')) ?></h2>
            <span class="muted"><?= e((string) count($members)) ?></span>
        </div>

        <p class="muted">
            <?= e(t('Yalnızca hâlâ size atanmış aktif üyeler listelenir. Ataması sona ermiş eski danışanların dersleri yukarıdaki toplamlara dâhildir, bu tabloda satırı yoktur.')) ?>
            <strong><?= e(t('Kalan kredi')) ?></strong> <?= e(t('dönemsel değil, şu anki bakiyedir.')) ?>
        </p>

        <?php if (!$members): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                <p class="muted"><?= e(t('Size atanmış aktif üye bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('Üye')) ?></th>
                            <th scope="col"><?= e(t('Geldi')) ?></th>
                            <th scope="col"><?= e(t('Gelmedi')) ?></th>
                            <th scope="col"><?= e(t('İptal')) ?></th>
                            <th scope="col"><?= e(t('Rezerve')) ?></th>
                            <th scope="col"><?= e(t('Oran')) ?></th>
                            <th scope="col"><?= e(t('Kredi')) ?></th>
                            <th scope="col"><?= e(t('Kalan')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($members as $member): ?>
                            <tr>
                                <td><?= e($member['first_name'] . ' ' . $member['last_name']) ?></td>
                                <td><?= e((string) (int) $member['attended']) ?></td>
                                <td><?= e((string) (int) $member['absent']) ?></td>
                                <td><?= e((string) (int) $member['cancelled']) ?></td>
                                <td><?= e((string) (int) $member['reserved']) ?></td>
                                <td><?= report_rate($member['rate']) ?></td>
                                <td><?= report_delta((int) $member['credit_delta']) ?></td>
                                <td><?= e((string) (int) $member['remaining']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="lesson-breakdown-title">
        <div class="section__head">
            <h2 class="section__title" id="lesson-breakdown-title"><?= e(t('Ders Dökümü')) ?></h2>
            <span class="muted"><?= e((string) count($lessons)) ?></span>
        </div>

        <?php if (!$lessons): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                <p class="muted"><?= e(t('Bu dönemde ders kaydı bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <?php if (count($lessons) >= $lessonLimit): ?>
                <p class="muted"><?= e(t('En fazla')) ?> <?= e((string) $lessonLimit) ?> <?= e(t('ders gösterilir.')) ?></p>
            <?php endif; ?>

            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('Tarih')) ?></th>
                            <th scope="col"><?= e(t('Saat')) ?></th>
                            <th scope="col"><?= e(t('Ders')) ?></th>
                            <th scope="col"><?= e(t('Tip')) ?></th>
                            <th scope="col"><?= e(t('Durum')) ?></th>
                            <th scope="col"><?= e(t('Katılımcı')) ?></th>
                            <th scope="col"><?= e(t('Geldi')) ?></th>
                            <th scope="col"><?= e(t('Gelmedi')) ?></th>
                            <th scope="col"><?= e(t('Bekleyen')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lessons as $lesson): ?>
                            <tr>
                                <td><?= e(local_datetime($lesson['start_at'], 'd.m.Y')) ?></td>
                                <td><?= e(local_datetime($lesson['start_at'], 'H:i')) ?></td>
                                <td><?= e($lesson['title']) ?></td>
                                <td><?= $lesson['lesson_type'] === 'private' ? t('Özel') : t('Grup') ?></td>
                                <td><?= lesson_status_badge($lesson['status']) ?></td>
                                <td><?= e((string) (int) $lesson['participants']) ?></td>
                                <td><?= e((string) (int) $lesson['attended']) ?></td>
                                <td><?= e((string) (int) $lesson['absent']) ?></td>
                                <td><?= e((string) (int) $lesson['reserved']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
