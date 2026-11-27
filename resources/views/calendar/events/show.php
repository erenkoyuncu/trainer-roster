<?php

/**
 * Kisisel etkinlik detayi.
 *
 * Bu ekrana YALNIZ etkinligin sahibi erisebilir
 * (CalendarController::requireOwned).
 *
 * @var array       $event
 * @var string      $csrf
 * @var string|null $success
 * @var string|null $error
 */

$statusLabels = ['active' => t('Aktif'), 'completed' => t('Tamamlandı'), 'cancelled' => t('İptal')];

$rows = [
    t('Tür') => calendar_event_type_label($event['event_type']),
    t('Başlangıç') => local_datetime($event['start_at']),
    t('Bitiş') => local_datetime($event['end_at']),
    t('Hatırlatma') => local_datetime($event['reminder_at']),
    t('Durum') => $statusLabels[$event['status']] ?? $event['status'],
];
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
            <h2 class="card__title"><?= e($event['title']) ?></h2>
            <span class="chip"><?= e(calendar_event_type_label($event['event_type'])) ?></span>
        </div>

        <dl class="detail-list">
            <?php foreach ($rows as $label => $value): ?>
                <div class="detail-list__row">
                    <dt><?= e($label) ?></dt>
                    <dd><?= e(($value === null || $value === '') ? '—' : (string) $value) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <?php if (!empty($event['description'])): ?>
            <p class="muted"><?= e($event['description']) ?></p>
        <?php endif; ?>

        <?php if ($event['status'] === 'cancelled'): ?>
            <div class="alert"><?= e(t('Bu etkinlik iptal edilmiştir.')) ?></div>
        <?php endif; ?>
    </div>

    <div class="toolbar">
        <a class="button-link button-link--ghost"
           href="<?= e(url('/calendar/events/' . (int) $event['id'] . '/edit')) ?>"><?= e(t('Düzenle')) ?></a>

        <?php foreach (['active' => t('Aktifleştir'), 'completed' => t('Tamamlandı'), 'cancelled' => t('İptal Et')] as $key => $label): ?>
            <?php if ($event['status'] !== $key): ?>
                <form method="post" action="<?= e(url('/calendar/events/' . (int) $event['id'] . '/status')) ?>">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="status" value="<?= e($key) ?>">
                    <button type="submit" class="button--small"><?= e($label) ?></button>
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
