<?php

/**
 * Trainer dashboard.
 *
 * Ders bolumleri LessonService, "Üyelerim" bolumu MemberService verisine
 * baglidir; bu ekranda dummy veri kalmamistir.
 *
 * @var array  $user
 * @var string $today  Europe/Istanbul business date (Y-m-d)
 * @var array  $todayLessons
 * @var array  $upcomingGroupLessons
 * @var array  $myMembers
 */

$months = [
    1 => t('Ocak'), t('Şubat'), t('Mart'), t('Nisan'), t('Mayıs'), t('Haziran'),
    t('Temmuz'), t('Ağustos'), t('Eylül'), t('Ekim'), t('Kasım'), t('Aralık'),
];
$shortMonths = [
    1 => t('OCA'), t('ŞUB'), 'MAR', t('NİS'), 'MAY', t('HAZ'),
    t('TEM'), t('AĞU'), t('EYL'), t('EKİ'), t('KAS'), t('ARA'),
];
$weekdays = [t('PAZAR'), t('PAZARTESİ'), t('SALI'), t('ÇARŞAMBA'), t('PERŞEMBE'), t('CUMA'), t('CUMARTESİ')];

$timestamp = strtotime($today) ?: time();
$formattedDate = date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
$dateDay = date('j', $timestamp);
$dateMonth = $shortMonths[(int) date('n', $timestamp)];
$dateWeekday = $weekdays[(int) date('w', $timestamp)];

$todayLessons = $todayLessons ?? [];
$upcomingGroupLessons = $upcomingGroupLessons ?? [];
$myMembers = $myMembers ?? [];

// Kredisi azalan atanmis uyeler (CreditService, kontrollu LIMIT).
$lowCredit = $lowCredit ?? [];

// Bitis saati gecmis ama hala reserved katilimcisi olan dersler.
// Otomatik absent YAPILMAZ; karari trainer verir.
$pendingAttendance = $pendingAttendance ?? [];

// "Bugünkü özel ders" sayaci bugunku AKTIF ozel derslerden turetilir;
// genel danisan listesi ayri bir bolumdedir.
$todayPrivate = array_values(array_filter($todayLessons, function ($lesson) {
    return $lesson['lesson_type'] === 'private' && $lesson['status'] === 'active';
}));

// Sirada ne var? Bugunun bitmemis ilk dersi (yalnizca GORUNUM secimi).
$nextLesson = null;
foreach ($todayLessons as $lesson) {
    if ($lesson['status'] !== 'cancelled' && $lesson['end_at'] >= utc_now()) {
        $nextLesson = $lesson;
        break;
    }
}
?>
<div class="app-page">
    <?php /* Gunun yuku: tek yumusak ozet karti. */ ?>
    <section class="app-card grid gap-4">
        <div class="flex items-center gap-4">
            <span class="app-row__icon app-row__icon--mint h-11 w-11 rounded-[14px]">
                <?= svg_icon('dumbbell', 20) ?>
            </span>

            <div class="app-metric flex-1">
                <span class="app-metric__value app-num">
                    <?= e((string) count($todayLessons)) ?>
                    <span class="text-base font-medium text-[var(--text-faint)]"><?= e(t('ders')) ?></span>
                </span>
                <span class="app-metric__label"><?= e(t('Bugün planlı')) ?></span>
            </div>

            <?php if ($todayPrivate): ?>
                <span class="app-badge app-badge--lilac">
                    <?= e((string) count($todayPrivate)) ?> <?= e(t('özel')) ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($nextLesson !== null): ?>
            <a class="flex items-center gap-4 border-t border-[var(--line)] pt-4"
               href="<?= e(url('/lessons/' . (int) $nextLesson['id'])) ?>">
                <span class="grid gap-0.5">
                    <span class="app-num text-lg font-semibold leading-none">
                        <?= e(local_datetime($nextLesson['start_at'], 'H:i')) ?>
                    </span>
                    <span class="text-2xs text-[var(--text-faint)]"><?= e(t('sıradaki')) ?></span>
                </span>

                <span class="h-9 w-px bg-[var(--line)]" aria-hidden="true"></span>

                <span class="app-row__body">
                    <span class="app-row__title"><?= e($nextLesson['title']) ?></span>
                    <span class="app-row__meta"><?= e(lesson_capacity_label($nextLesson)) ?></span>
                </span>

                <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
            </a>
        <?php endif; ?>
    </section>

    <div class="toolbar">
        <a class="app-btn app-btn--primary app-btn--sm" href="<?= e(url('/appointments/create')) ?>"><?= e(t('Randevu ekle')) ?></a>
        <a class="app-btn app-btn--soft app-btn--sm" href="<?= e(url('/schedule')) ?>"><?= e(t('Haftalık program')) ?></a>
        <a class="app-btn app-btn--soft app-btn--sm" href="<?= e(url('/reports')) ?>"><?= e(t('Raporlar')) ?></a>
    </div>

    <?php if ($pendingAttendance): ?>
        <section class="section" aria-labelledby="pending-title">
            <div class="section__head">
                <h2 class="section__title" id="pending-title"><?= e(t('Yoklama bekliyor')) ?></h2>
                <span class="muted"><?= e((string) count($pendingAttendance)) ?></span>
            </div>

            <div class="list">
                <?php foreach ($pendingAttendance as $item): ?>
                    <a class="list__item" href="<?= e(url('/lessons/' . (int) $item['id'])) ?>">
                        <span class="app-row__icon"><?= svg_icon('clock', 18) ?></span>
                        <span class="list__body">
                            <span class="list__title"><?= e($item['title']) ?></span>
                            <span class="list__meta"><?= e(lesson_time_range($item)) ?></span>
                        </span>
                        <span class="chip chip--warning"><?= e((string) (int) $item['pending']) ?> <?= e(t('kişi')) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($lowCredit): ?>
        <section class="section" aria-labelledby="low-credit-title">
            <div class="section__head">
                <h2 class="section__title" id="low-credit-title"><?= e(t('Kredi uyarıları')) ?></h2>
                <span class="muted"><?= e((string) count($lowCredit)) ?></span>
            </div>

            <div class="list">
                <?php foreach ($lowCredit as $row): ?>
                    <?php $remaining = (int) $row['remaining']; ?>
                    <a class="list__item" href="<?= e(url('/members/' . (int) $row['id'] . '/packages')) ?>">
                        <span class="app-row__icon"><?= svg_icon('dumbbell', 18) ?></span>
                        <span class="list__body">
                            <span class="list__title"><?= e($row['first_name'] . ' ' . $row['last_name']) ?></span>
                            <span class="list__meta">
                                <?= $remaining > 0 ? e($remaining . t(' kredi kaldı')) : t('Paket bitti') ?>
                            </span>
                        </span>
                        <?= credit_level_badge($remaining > 0 ? ($remaining <= 1 ? 'critical' : 'low') : 'empty', $remaining) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="section" aria-labelledby="today-lessons-title">
        <div class="section__head">
            <h2 class="section__title" id="today-lessons-title"><?= e(t('Bugünkü dersler')) ?></h2>
            <a class="section__link" href="<?= e(url('/lessons')) ?>"><?= e(t('Tümü')) ?></a>
        </div>

        <?php if ($todayLessons): ?>
            <div class="list">
                <?php foreach ($todayLessons as $lesson): ?>
                    <a class="list__item" href="<?= e(url('/lessons/' . (int) $lesson['id'])) ?>">
                        <span class="app-row__icon"><?= svg_icon('clock', 18) ?></span>
                        <span class="list__body">
                            <span class="list__title"><?= e($lesson['title']) ?></span>
                            <span class="list__meta">
                                <?= e(local_datetime($lesson['start_at'], 'H:i')) ?>&nbsp;&middot;
                                <?= e(lesson_capacity_label($lesson)) ?>
                            </span>
                        </span>
                        <?= lesson_type_badge($lesson['lesson_type']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                <p class="muted"><?= e(t('Bugün planlanmış dersiniz bulunmuyor.')) ?></p>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="group-lessons-title">
        <div class="section__head">
            <h2 class="section__title" id="group-lessons-title"><?= e(t('Yaklaşan grup dersleri')) ?></h2>
            <a class="section__link" href="<?= e(url('/lessons')) ?>"><?= e(t('Dersler')) ?></a>
        </div>

        <?php if ($upcomingGroupLessons): ?>
            <div class="list">
                <?php foreach ($upcomingGroupLessons as $lesson): ?>
                    <a class="list__item" href="<?= e(url('/lessons/' . (int) $lesson['id'])) ?>">
                        <span class="app-row__icon"><?= svg_icon('calendar', 18) ?></span>
                        <span class="list__body">
                            <span class="list__title"><?= e($lesson['title']) ?></span>
                            <span class="list__meta"><?= e(lesson_time_range($lesson)) ?></span>
                        </span>
                        <span class="capacity"><?= e(lesson_capacity_label($lesson)) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('calendar', 20) ?></span>
                <p class="muted"><?= e(t('Yaklaşan grup dersi bulunmuyor.')) ?></p>
            </div>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="my-members-title">
        <div class="section__head">
            <h2 class="section__title" id="my-members-title"><?= e(t('Üyelerim')) ?></h2>
            <a class="section__link" href="<?= e(url('/members')) ?>"><?= e(t('Tümü')) ?></a>
        </div>

        <?php if ($myMembers): ?>
            <div class="list">
                <?php foreach (array_slice($myMembers, 0, 3) as $member): ?>
                    <?php
                    $initials = mb_strtoupper(
                        mb_substr((string) $member['first_name'], 0, 1)
                        . mb_substr((string) $member['last_name'], 0, 1)
                    );
                    ?>
                    <a class="list__item" href="<?= e(url('/members/' . (int) $member['id'])) ?>">
                        <span class="avatar"><?= e($initials) ?></span>
                        <span class="list__body">
                            <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
                            <span class="list__meta"><?= e($member['phone'] ?: $member['email']) ?></span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
                <p class="muted"><?= e(t('Henüz size atanmış üye bulunmuyor.')) ?></p>
            </div>
        <?php endif; ?>
    </section>
</div>
