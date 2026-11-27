<?php

/**
 * Member "Derslerim" — salt okunur.
 *
 * Yalniz kendi lesson_members kayitlari listelenir; uye kimligi
 * Controller'da Auth::id()'den alinir, client'tan gelmez.
 * Bu ekranda hicbir yonetim islemi bulunmaz.
 *
 * @var array $segments
 */

$tabs = [
    'today' => t('Bugün'),
    'upcoming' => t('Yaklaşan'),
    'past' => t('Geçmiş'),
];

$emptyText = [
    'today' => t('Bugün planlanmış dersiniz bulunmuyor.'),
    'upcoming' => t('Yaklaşan dersiniz bulunmuyor.'),
    'past' => t('Geçmiş ders kaydınız bulunmuyor.'),
];
?>
<div class="page">
    <?php foreach ($tabs as $key => $label): ?>
        <section class="section">
            <div class="section__head">
                <h2 class="section__title"><?= e($label) ?></h2>
                <span class="muted"><?= e((string) count($segments[$key])) ?></span>
            </div>

            <?php if (!$segments[$key]): ?>
                <div class="card card--empty">
                    <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                    <p class="muted"><?= e($emptyText[$key]) ?></p>
                </div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($segments[$key] as $lesson): ?>
                        <a class="lesson-card" href="<?= e(url('/lessons/' . (int) $lesson['id'])) ?>">
                            <div class="lesson-card__head">
                                <span class="lesson-card__title"><?= e($lesson['title']) ?></span>
                                <?= lesson_type_badge($lesson['lesson_type']) ?>
                            </div>

                            <div class="lesson-card__meta">
                                <?= svg_icon('user', 15) ?>
                                <span><?= e($lesson['trainer_first_name'] . ' ' . $lesson['trainer_last_name']) ?></span>
                            </div>

                            <div class="lesson-card__meta">
                                <?= svg_icon('clock', 15) ?>
                                <span><?= e(lesson_time_range($lesson)) ?></span>
                            </div>

                            <div class="lesson-card__foot">
                                <?= participant_status_badge($lesson['participant_status']) ?>
                                <?php if ($lesson['status'] !== 'active'): ?>
                                    <?= lesson_status_badge($lesson['status']) ?>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
