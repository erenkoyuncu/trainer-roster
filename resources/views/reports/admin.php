<?php

/**
 * Admin raporu — salon geneli.
 *
 * @var array $range
 * @var array $rangeErrors
 * @var int   $maxRangeDays
 * @var int   $lessonLimit
 * @var string $today
 * @var array $summary
 * @var array $trainers
 */

$lessonCounts = $summary['lessons'];
$attendance = $summary['attendance'];
$packages = $summary['packages'];
$credit = $summary['credit'];
?>
<div class="page">
    <?php require base_path('resources/views/reports/filter.php'); ?>

    <section class="section" aria-labelledby="admin-people-title">
        <div class="section__head">
            <h2 class="section__title" id="admin-people-title"><?= e(t('Kullanıcılar')) ?></h2>
            <a class="section__link" href="<?= e(url('/admin/users')) ?>"><?= e(t('Yönet')) ?></a>
        </div>

        <p class="muted"><?= e(t('Bu bölüm dönemsel değildir;')) ?> <strong><?= e(t('şu anki')) ?></strong> <?= e(t('aktif kullanıcı sayılarıdır.')) ?></p>

        <div class="stats">
            <div class="stat">
                <span class="stat__value"><?= e((string) $summary['active_members']) ?></span>
                <span class="stat__label"><?= e(t('Aktif üye')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $summary['active_trainers']) ?></span>
                <span class="stat__label"><?= e(t('Aktif eğitmen')) ?></span>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="admin-lesson-title">
        <div class="section__head">
            <h2 class="section__title" id="admin-lesson-title"><?= e(t('Dersler')) ?></h2>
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
    </section>

    <section class="section" aria-labelledby="admin-package-title">
        <div class="section__head">
            <h2 class="section__title" id="admin-package-title"><?= e(t('Paketler')) ?></h2>
        </div>

        <div class="stats">
            <div class="stat">
                <span class="stat__value"><?= e((string) $packages['created']) ?></span>
                <span class="stat__label"><?= e(t('Tanımlanan paket')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $packages['created_credits']) ?></span>
                <span class="stat__label"><?= e(t('Tanımlanan kredi')) ?></span>
            </div>
        </div>

        <div class="stats">
            <div class="stat">
                <span class="stat__value"><?= e((string) $packages['cancelled']) ?></span>
                <span class="stat__label"><?= e(t('İptal edilen paket')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $packages['cancelled_credits']) ?></span>
                <span class="stat__label"><?= e(t('Kapatılan kredi')) ?></span>
            </div>
        </div>

        <p class="muted">
            <?= e(t('İptal sayısı paket kaydının güncellenme tarihinden tahmin edilmez; kredi defterindeki')) ?> <strong><?= e(t('paket iptali')) ?></strong> <?= e(t('kayıtları sayılır.')) ?>
        </p>
    </section>

    <section class="section" aria-labelledby="admin-credit-title">
        <div class="section__head">
            <h2 class="section__title" id="admin-credit-title"><?= e(t('Kredi Defteri')) ?></h2>
        </div>

        <?php if (!$credit['rows']): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('clock', 20) ?></span>
                <p class="muted"><?= e(t('Bu dönemde kredi hareketi bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('İşlem')) ?></th>
                            <th scope="col"><?= e(t('Hareket')) ?></th>
                            <th scope="col"><?= e(t('Kredi')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($credit['rows'] as $row): ?>
                            <tr>
                                <td><?= e(credit_type_label($row['transaction_type'])) ?></td>
                                <td><?= e((string) (int) $row['movements']) ?></td>
                                <td><?= report_delta((int) $row['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td><?= e(t('Net hareket')) ?></td>
                            <td>—</td>
                            <td><?= report_delta((int) $credit['net']) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <p class="muted">
            <strong><?= e(t('Net hareket kalan kredi değildir.')) ?></strong> <?= e(t('Yalnızca seçilen dönemdeki defter hareketlerinin toplamıdır; önceki dönemlerden devreden bakiye dâhil değildir.')) ?>
        </p>
    </section>

    <section class="section" aria-labelledby="admin-trainer-title">
        <div class="section__head">
            <h2 class="section__title" id="admin-trainer-title"><?= e(t('Eğitmen Dökümü')) ?></h2>
            <span class="muted"><?= e((string) count($trainers)) ?></span>
        </div>

        <p class="muted">
            <?= e(t('Yalnızca aktif eğitmenler listelenir. Pasife alınmış bir eğitmenin dönem içindeki dersleri yukarıdaki genel toplamlara dâhildir, bu tabloda satırı yoktur.')) ?>
        </p>

        <?php if (!$trainers): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                <p class="muted"><?= e(t('Aktif eğitmen bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('Eğitmen')) ?></th>
                            <th scope="col"><?= e(t('Ders')) ?></th>
                            <th scope="col"><?= e(t('Tamamlanan')) ?></th>
                            <th scope="col"><?= e(t('İptal')) ?></th>
                            <th scope="col"><?= e(t('Geldi')) ?></th>
                            <th scope="col"><?= e(t('Gelmedi')) ?></th>
                            <th scope="col"><?= e(t('Oran')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trainers as $trainer): ?>
                            <tr>
                                <td><?= e($trainer['first_name'] . ' ' . $trainer['last_name']) ?></td>
                                <td><?= e((string) (int) $trainer['total_lessons']) ?></td>
                                <td><?= e((string) (int) $trainer['completed']) ?></td>
                                <td><?= e((string) (int) $trainer['cancelled']) ?></td>
                                <td><?= e((string) (int) $trainer['attended']) ?></td>
                                <td><?= e((string) (int) $trainer['absent']) ?></td>
                                <td><?= report_rate($trainer['rate']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
