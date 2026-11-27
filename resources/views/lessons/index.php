<?php

/**
 * Trainer ders yonetimi — Bugün / Yaklaşan / Geçmiş segmentleri.
 *
 * Trainer yalniz KENDI derslerini gorur (LessonService::segmentsForTrainer).
 *
 * @var array       $segments
 * @var string|null $success
 * @var string|null $error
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
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/lessons/create')) ?>"><?= e(t('Yeni Ders')) ?></a>
    </div>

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
                                <?= svg_icon('clock', 15) ?>
                                <span><?= e(lesson_time_range($lesson)) ?></span>
                            </div>

                            <div class="lesson-card__foot">
                                <span class="capacity">
                                    <?= svg_icon('users', 15) ?>
                                    <span><?= e(lesson_capacity_label($lesson)) ?></span>
                                </span>
                                <?= lesson_status_badge($lesson['status']) ?>
                            </div>

                            <div class="progress progress--thin">
                                <div class="progress__bar" style="width: <?= e((string) lesson_capacity_percent($lesson)) ?>%"></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
