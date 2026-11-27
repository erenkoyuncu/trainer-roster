<?php

/**
 * Takvim ekrani: aylik mini grid + secili gunun ajandasi.
 *
 * Veri iki kaynaktan birlestirilmis olarak gelir (CalendarService::feed):
 * kisisel etkinlikler + kullanicinin ilgili dersleri. Dersler
 * calendar_events tablosuna kopyalanmaz.
 *
 * Ay navigasyonu server tarafinda (link), gun secimi client tarafinda
 * (app.js) yapilir; gun degistirmek yeni istek gerektirmez.
 *
 * @var string      $month        YYYY-MM
 * @var string      $selected     YYYY-MM-DD
 * @var string      $today        YYYY-MM-DD
 * @var array       $itemsByDay   ['YYYY-MM-DD' => [item, ...]]
 * @var string      $prevMonth
 * @var string      $nextMonth
 * @var string|null $success
 * @var string|null $error
 */

$firstTimestamp = strtotime($month . '-01');
$daysInMonth = (int) date('t', $firstTimestamp);

// Pazartesi = 0 olacak sekilde ayin ilk gununun haftaici konumu.
$leading = ((int) date('N', $firstTimestamp)) - 1;

$weekdays = [t('Pt'), t('Sa'), t('Ça'), t('Pe'), t('Cu'), t('Ct'), t('Pz')];
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card calendar" data-calendar>
        <div class="calendar__head">
            <a class="icon-button"
               href="<?= e(url('/calendar?month=' . $prevMonth)) ?>"
               aria-label="<?= e(t('Önceki ay')) ?>"><?= svg_icon('chevron-left', 18) ?></a>

            <h2 class="calendar__title"><?= e(calendar_month_label($month)) ?></h2>

            <a class="icon-button"
               href="<?= e(url('/calendar?month=' . $nextMonth)) ?>"
               aria-label="<?= e(t('Sonraki ay')) ?>"><?= svg_icon('chevron-right', 18) ?></a>
        </div>

        <div class="calendar__weekdays" aria-hidden="true">
            <?php foreach ($weekdays as $weekday): ?>
                <span><?= e($weekday) ?></span>
            <?php endforeach; ?>
        </div>

        <div class="calendar__grid">
            <?php for ($i = 0; $i < $leading; $i++): ?>
                <span class="calendar__cell calendar__cell--empty" aria-hidden="true"></span>
            <?php endfor; ?>

            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php
                $date = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                $count = isset($itemsByDay[$date]) ? count($itemsByDay[$date]) : 0;

                $classes = 'calendar__cell';
                if ($date === $selected) { $classes .= ' is-selected'; }
                if ($date === $today) { $classes .= ' is-today'; }
                ?>
                <button
                    type="button"
                    class="<?= e($classes) ?>"
                    data-calendar-day="<?= e($date) ?>"
                    aria-pressed="<?= $date === $selected ? 'true' : 'false' ?>"
                    aria-label="<?= e(calendar_long_date($date)) ?><?= $count > 0 ? ', ' . $count . t(' kayıt') : '' ?>"
                >
                    <span class="calendar__day"><?= e((string) $day) ?></span>
                    <?php if ($count > 0): ?>
                        <span class="calendar__dot" aria-hidden="true"></span>
                    <?php endif; ?>
                </button>
            <?php endfor; ?>
        </div>
    </div>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/calendar/events/create')) ?>"><?= e(t('Etkinlik Ekle')) ?></a>
    </div>

    <section class="section" aria-labelledby="agenda-title">
        <div class="section__head">
            <h2 class="section__title" id="agenda-title" data-agenda-title>
                <?= e(calendar_long_date($selected)) ?>
            </h2>
        </div>

        <?php foreach ($itemsByDay as $date => $items): ?>
            <div class="agenda" data-agenda-for="<?= e($date) ?>" <?= $date === $selected ? '' : 'hidden' ?>>
                <div class="list">
                    <?php foreach ($items as $item): ?>
                        <a class="agenda__item<?= $item['status'] === 'cancelled' ? ' agenda__item--muted' : '' ?>"
                           href="<?= e(url($item['url'])) ?>">
                            <span class="agenda__time"><?= e(calendar_item_time($item)) ?></span>

                            <span class="agenda__body">
                                <span class="agenda__title"><?= e($item['title']) ?></span>
                                <?php if (!empty($item['subtitle'])): ?>
                                    <span class="agenda__meta"><?= e($item['subtitle']) ?></span>
                                <?php endif; ?>
                            </span>

                            <span class="agenda__badges">
                                <?= calendar_type_badge($item) ?>
                                <?= calendar_status_badge($item['status']) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="agenda" data-agenda-empty <?= isset($itemsByDay[$selected]) ? 'hidden' : '' ?>>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('calendar', 20) ?></span>
                <p class="muted"><?= e(t('Bu gün için planlanmış bir etkinlik bulunmuyor.')) ?></p>
            </div>
        </div>
    </section>
</div>
