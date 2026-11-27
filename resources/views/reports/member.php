<?php

/**
 * Uye raporu — YALNIZ kendi verisi.
 *
 * Kredi muhasebesi DEFTER TARIHINE gore calisir: 31 Ağustos'ta dusulup
 * 1 Eylul'de iade edilen kredi, Agustos'ta -1 / Eylul'de +1 gorunur.
 *
 * @var array $range
 * @var array $rangeErrors
 * @var int   $maxRangeDays
 * @var int   $lessonLimit
 * @var string $today
 * @var array $summary
 * @var array $creditSnapshot
 * @var array|null $expiringSoon
 * @var array $history
 * @var array $ledger
 */

$attendance = $summary['attendance'];
$latest = $creditSnapshot['latest_package'] ?? null;
?>
<div class="page">
    <?php require base_path('resources/views/reports/filter.php'); ?>

    <section class="section" aria-labelledby="member-attendance-title">
        <div class="section__head">
            <h2 class="section__title" id="member-attendance-title"><?= e(t('Katılım')) ?></h2>
        </div>

        <div class="stats stats--three">
            <div class="stat">
                <span class="stat__value"><?= e((string) $attendance['attended']) ?></span>
                <span class="stat__label"><?= e(t('Katıldı')) ?></span>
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

        <div class="stats stats--three">
            <div class="stat">
                <span class="stat__value"><?= e((string) $attendance['reserved']) ?></span>
                <span class="stat__label"><?= e(t('Bekleyen')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) $attendance['cancelled']) ?></span>
                <span class="stat__label"><?= e(t('İptal')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= report_delta((int) $summary['credit_delta']) ?></span>
                <span class="stat__label"><?= e(t('Kredi hareketi')) ?></span>
            </div>
        </div>

        <p class="muted">
            <?= e(t('Kredi hareketi bu dönemin')) ?> <strong><?= e(t('defter kayıtlarının net toplamıdır')) ?></strong><?= e(t(': aynı dönemde geri alınan bir katılım toplamı sıfırlar, farklı dönemde geri alınan katılım ise iade edildiği dönemde görünür.')) ?>
        </p>
    </section>

    <section class="section" aria-labelledby="member-credit-title">
        <div class="section__head">
            <h2 class="section__title" id="member-credit-title"><?= e(t('Kredi Durumu')) ?></h2>
            <a class="section__link" href="<?= e(url('/packages')) ?>"><?= e(t('Paketlerim')) ?></a>
        </div>

        <p class="muted"><?= e(t('Bu bölüm dönemsel değildir;')) ?> <strong><?= e(t('şu anki')) ?></strong> <?= e(t('durumu gösterir.')) ?></p>

        <div class="stats stats--three">
            <div class="stat">
                <span class="stat__value"><?= e((string) (int) $creditSnapshot['remaining']) ?></span>
                <span class="stat__label"><?= e(t('Kullanılabilir kredi')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value"><?= e((string) (int) $creditSnapshot['active_packages']) ?></span>
                <span class="stat__label"><?= e(t('Aktif paket')) ?></span>
            </div>
            <div class="stat">
                <span class="stat__value">
                    <?= e($latest && !empty($latest['expires_at']) ? business_date_label($latest['expires_at']) : '—') ?>
                </span>
                <span class="stat__label"><?= e(t('En yakın bitiş')) ?></span>
            </div>
        </div>

        <?php if ($expiringSoon): ?>
            <div class="alert">
                <?= e(business_date_full($expiringSoon['expires_at'])) ?> <?= e(t('tarihinde bir paketinizin süresi doluyor.')) ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="member-history-title">
        <div class="section__head">
            <h2 class="section__title" id="member-history-title"><?= e(t('Ders Geçmişi')) ?></h2>
            <span class="muted"><?= e((string) count($history)) ?></span>
        </div>

        <?php if (!$history): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                <p class="muted"><?= e(t('Bu dönemde ders kaydınız bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('Tarih')) ?></th>
                            <th scope="col"><?= e(t('Saat')) ?></th>
                            <th scope="col"><?= e(t('Ders')) ?></th>
                            <th scope="col"><?= e(t('Eğitmen')) ?></th>
                            <th scope="col"><?= e(t('Tip')) ?></th>
                            <th scope="col"><?= e(t('Durum')) ?></th>
                            <th scope="col"><?= e(t('Kredi')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $record): ?>
                            <tr>
                                <td><?= e(local_datetime($record['start_at'], 'd.m.Y')) ?></td>
                                <td><?= e(local_datetime($record['start_at'], 'H:i')) ?></td>
                                <td><?= e($record['title']) ?></td>
                                <td><?= e($record['trainer_first_name'] . ' ' . $record['trainer_last_name']) ?></td>
                                <td><?= $record['lesson_type'] === 'private' ? t('Özel') : t('Grup') ?></td>
                                <td><?= participant_status_badge($record['participant_status']) ?></td>
                                <td><?= report_delta((int) $record['credit_delta']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="member-ledger-title">
        <div class="section__head">
            <h2 class="section__title" id="member-ledger-title"><?= e(t('Kredi Hareketleri')) ?></h2>
            <a class="section__link" href="<?= e(url('/credit-history')) ?>"><?= e(t('Tümü')) ?></a>
        </div>

        <?php if (!$ledger): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('clock', 20) ?></span>
                <p class="muted"><?= e(t('Bu dönemde kredi hareketi bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('Tarih')) ?></th>
                            <th scope="col"><?= e(t('İşlem')) ?></th>
                            <th scope="col"><?= e(t('Kredi')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ledger as $movement): ?>
                            <tr>
                                <td><?= e(local_datetime($movement['created_at'], 'd.m.Y H:i')) ?></td>
                                <td><?= e(credit_type_label($movement['transaction_type'])) ?></td>
                                <td><?= report_delta((int) $movement['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
