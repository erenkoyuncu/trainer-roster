<?php

/**
 * Ders gorunum yardimcilari (rozetler, tarih/saat bicimleme, kart).
 *
 * Zaman degerleri database'de UTC'dir; burada her zaman
 * local_datetime() ile Europe/Istanbul'a cevrilerek basilir.
 */

if (!function_exists('lesson_type_badge')) {
    function lesson_type_badge(string $type): string
    {
        $label = $type === 'private' ? t('Özel') : t('Grup');
        $class = $type === 'private' ? 'app-badge app-badge--lilac' : 'app-badge';

        return '<span class="' . $class . '">' . e($label) . '</span>';
    }
}

if (!function_exists('lesson_status_badge')) {
    function lesson_status_badge(string $status): string
    {
        $map = [
            'active' => [t('Aktif'), 'app-badge app-badge--mint'],
            'cancelled' => [t('İptal'), 'app-badge app-badge--lilac'],
            'completed' => [t('Tamamlandı'), 'app-badge'],
        ];

        [$label, $class] = $map[$status] ?? [$status, 'app-badge'];

        return '<span class="' . $class . '">' . e($label) . '</span>';
    }
}

if (!function_exists('participant_status_badge')) {
    function participant_status_badge(string $status): string
    {
        $map = [
            'reserved' => [t('Rezerve'), 'app-badge app-badge--lilac'],
            'attended' => [t('Katıldı'), 'app-badge app-badge--mint'],
            'cancelled' => [t('İptal'), 'app-badge app-badge--lilac'],
            'absent' => [t('Gelmedi'), 'app-badge app-badge--lilac'],
        ];

        [$label, $class] = $map[$status] ?? [$status, 'app-badge'];

        return '<span class="' . $class . '">' . e($label) . '</span>';
    }
}

if (!function_exists('lesson_time_range')) {
    /**
     * "27.08.2026 · 18:30–19:30" seklinde local zaman araligi.
     */
    function lesson_time_range(array $lesson): string
    {
        $date = local_datetime($lesson['start_at'], 'd.m.Y');
        $start = local_datetime($lesson['start_at'], 'H:i');
        $end = local_datetime($lesson['end_at'] ?? null, 'H:i');

        $range = $end === '' ? $start : $start . '–' . $end;

        return $date . ' · ' . $range;
    }
}

if (!function_exists('lesson_capacity_label')) {
    function lesson_capacity_label(array $lesson): string
    {
        return (int) ($lesson['taken'] ?? 0) . '/' . (int) $lesson['capacity'];
    }
}

if (!function_exists('lesson_capacity_percent')) {
    function lesson_capacity_percent(array $lesson): int
    {
        $capacity = (int) $lesson['capacity'];

        if ($capacity <= 0) {
            return 0;
        }

        return min(100, (int) round((int) ($lesson['taken'] ?? 0) / $capacity * 100));
    }
}
