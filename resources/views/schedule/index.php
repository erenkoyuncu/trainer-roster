<?php

/**
 * Trainer haftalik programi.
 *
 * Mobilde 7 sutunlu grid okunmaz oldugu icin: ustte yatay gun secici,
 * altta secili gunun timeline listesi. Gun secimi client tarafinda
 * (app.js) yapilir; hafta navigasyonu server tarafinda linktir.
 *
 * Trainer yalniz KENDI derslerini gorur (AppointmentController::schedule).
 *
 * @var array       $week      ['YYYY-MM-DD' => [lesson, ...]] — 7 gun
 * @var string      $monday
 * @var string      $selected
 * @var string      $today
 * @var string      $prevWeek
 * @var string      $nextWeek
 * @var string      $thisWeek
 * @var array       $trainers
 * @var int         $trainerId
 * @var bool        $isAdmin
 * @var string|null $success
 * @var string|null $error
 */

$shortDays = [t('Pzt'), t('Sal'), t('Çar'), t('Per'), t('Cum'), t('Cmt'), t('Paz')];
$dates = array_keys($week);
$sunday = end($dates);

$rangeLabel = business_date_label($monday) . ' – ' . business_date_label($sunday);

$totalLessons = 0;
foreach ($week as $lessons) {
    $totalLessons += count($lessons);
}

$adminQuery = $isAdmin ? '&trainer_id=' . $trainerId : '';
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
        <form method="get" action="<?= e(url('/schedule')) ?>" class="card filters">
            <input type="hidden" name="week" value="<?= e($monday) ?>">

            <label class="field">
                <span class="field__label"><?= e(t('Eğitmen')) ?></span>
                <select name="trainer_id" onchange="this.form.submit()">
                    <?php foreach ($trainers as $trainer): ?>
                        <option value="<?= e((string) $trainer['id']) ?>"
                            <?= $trainerId === (int) $trainer['id'] ? 'selected' : '' ?>>
                            <?= e($trainer['first_name'] . ' ' . $trainer['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <noscript><button type="submit"><?= e(t('Göster')) ?></button></noscript>
        </form>
    <?php endif; ?>

    <div class="card schedule" data-schedule>
        <div class="schedule__head">
            <a class="icon-button"
               href="<?= e(url('/schedule?week=' . $prevWeek . $adminQuery)) ?>"
               aria-label="<?= e(t('Önceki hafta')) ?>"><?= svg_icon('chevron-left', 18) ?></a>

            <div class="schedule__range">
                <span class="schedule__label"><?= e($rangeLabel) ?></span>
                <span class="muted"><?= e((string) $totalLessons) ?> <?= e(t('ders')) ?></span>
            </div>

            <a class="icon-button"
               href="<?= e(url('/schedule?week=' . $nextWeek . $adminQuery)) ?>"
               aria-label="<?= e(t('Sonraki hafta')) ?>"><?= svg_icon('chevron-right', 18) ?></a>
        </div>

        <?php if ($monday !== $thisWeek): ?>
            <div class="toolbar">
                <a class="button-link button-link--ghost"
                   href="<?= e(url('/schedule?week=' . $thisWeek . $adminQuery)) ?>"><?= e(t('Bu Hafta')) ?></a>
            </div>
        <?php endif; ?>

        <div class="schedule__days">
            <?php foreach ($dates as $index => $date): ?>
                <?php
                $count = count($week[$date]);

                $classes = 'schedule__day';
                if ($date === $selected) { $classes .= ' is-selected'; }
                if ($date === $today) { $classes .= ' is-today'; }
                ?>
                <button
                    type="button"
                    class="<?= e($classes) ?>"
                    data-schedule-day="<?= e($date) ?>"
                    aria-pressed="<?= $date === $selected ? 'true' : 'false' ?>"
                    aria-label="<?= e(calendar_long_date($date)) ?><?= $count > 0 ? ', ' . $count . t(' ders') : '' ?>"
                >
                    <span class="schedule__day-name"><?= e($shortDays[$index]) ?></span>
                    <span class="schedule__day-num"><?= e(local_datetime($date . ' 12:00:00', 'j')) ?></span>
                    <?php if ($count > 0): ?>
                        <span class="schedule__day-count"><?= e((string) $count) ?></span>
                    <?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/appointments/create')) ?>"><?= e(t('+ Randevu')) ?></a>
        <a class="button-link button-link--ghost" href="<?= e(url('/lessons/create')) ?>"><?= e(t('Yeni Ders')) ?></a>
    </div>

    <section class="section" aria-labelledby="schedule-agenda-title">
        <div class="section__head">
            <h2 class="section__title" id="schedule-agenda-title" data-schedule-title>
                <?= e(calendar_long_date($selected)) ?>
            </h2>
        </div>

        <?php foreach ($week as $date => $lessons): ?>
            <?php if (!$lessons) { continue; } ?>
            <div class="agenda" data-schedule-for="<?= e($date) ?>" <?= $date === $selected ? '' : 'hidden' ?>>
                <div class="list">
                    <?php foreach ($lessons as $lesson): ?>
                        <a class="agenda__item<?= $lesson['status'] === 'cancelled' ? ' agenda__item--muted' : '' ?>"
                           href="<?= e(url('/lessons/' . (int) $lesson['id'])) ?>">
                            <span class="agenda__time"><?= e(local_datetime($lesson['start_at'], 'H:i')) ?></span>

                            <span class="agenda__body">
                                <span class="agenda__title"><?= e($lesson['title']) ?></span>
                                <span class="agenda__meta">
                                    <?php if ($lesson['lesson_type'] === 'private'): ?>
                                        <?= e($lesson['first_member'] ?? t('Üye atanmamış')) ?>
                                    <?php else: ?>
                                        <?= e(lesson_capacity_label($lesson)) ?>
                                    <?php endif; ?>
                                    &middot; <?= e(local_datetime($lesson['end_at'], 'H:i')) ?> <?= e(t('bitiş')) ?>
                                </span>
                            </span>

                            <span class="agenda__badges">
                                <?= lesson_type_badge($lesson['lesson_type']) ?>
                                <?php if ($lesson['status'] !== 'active'): ?>
                                    <?= lesson_status_badge($lesson['status']) ?>
                                <?php elseif ((int) $lesson['pending'] > 0 && $lesson['end_at'] < utc_now()): ?>
                                    <span class="chip chip--warning"><?= e(t('Yoklama bekliyor')) ?></span>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="agenda" data-schedule-empty <?= !empty($week[$selected]) ? 'hidden' : '' ?>>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('calendar', 20) ?></span>
                <p class="muted"><?= e(t('Bu gün için planlanmış ders bulunmuyor.')) ?></p>
            </div>
        </div>
    </section>
</div>
