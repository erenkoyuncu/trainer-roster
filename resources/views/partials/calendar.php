<?php

/**
 * Takvim gorunum yardimcilari.
 *
 * Calendar item'lari iki kaynaktan gelir (lesson / event) ve gorsel olarak
 * ayrilir. Zaman degerleri UTC'dir; ekrana her zaman local_datetime() ile
 * Europe/Istanbul'a cevrilerek basilir.
 */

if (!function_exists('calendar_type_badge')) {
    /**
     * Kaynak ve ture gore rozet. Ders ile kisisel etkinlik ayirt edilebilir olmalidir.
     */
    function calendar_type_badge(array $item): string
    {
        if ($item['source'] === 'lesson') {
            $label = $item['type'] === 'private' ? t('Özel Ders') : t('Grup Dersi');

            return '<span class="app-badge app-badge--lilac">' . e($label) . '</span>';
        }

        $labels = [
            'personal' => t('Kişisel'),
            'measurement' => t('Ölçüm'),
            'reminder' => t('Hatırlatma'),
            'workout' => t('Antrenman'),
            'other' => t('Diğer'),
        ];

        return '<span class="app-badge">' . e($labels[$item['type']] ?? $item['type']) . '</span>';
    }
}

if (!function_exists('calendar_status_badge')) {
    /**
     * Aktif kayitlarda rozet gosterilmez; yalniz iptal/tamamlandi isaretlenir.
     */
    function calendar_status_badge(string $status): string
    {
        $map = [
            'completed' => [t('Tamamlandı'), 'app-badge app-badge--mint'],
            'cancelled' => [t('İptal'), 'app-badge app-badge--lilac'],
        ];

        if (!isset($map[$status])) {
            return '';
        }

        [$label, $class] = $map[$status];

        return '<span class="' . $class . '">' . e($label) . '</span>';
    }
}

if (!function_exists('calendar_item_time')) {
    /**
     * "18:00" veya "18:00–19:00".
     */
    function calendar_item_time(array $item): string
    {
        $start = local_datetime($item['start_at'], 'H:i');
        $end = local_datetime($item['end_at'] ?? null, 'H:i');

        return $end === '' ? $start : $start . '–' . $end;
    }
}

if (!function_exists('calendar_event_type_label')) {
    function calendar_event_type_label(string $type): string
    {
        $labels = [
            'personal' => t('Kişisel'),
            'measurement' => t('Ölçüm'),
            'reminder' => t('Hatırlatma'),
            'workout' => t('Antrenman'),
            'other' => t('Diğer'),
        ];

        return $labels[$type] ?? $type;
    }
}

if (!function_exists('calendar_long_date')) {
    /**
     * "26 Ağustos 2026, Çarşamba"
     */
    function calendar_long_date(string $businessDate): string
    {
        $months = [
            1 => t('Ocak'), t('Şubat'), t('Mart'), t('Nisan'), t('Mayıs'), t('Haziran'),
            t('Temmuz'), t('Ağustos'), t('Eylül'), t('Ekim'), t('Kasım'), t('Aralık'),
        ];
        $days = [t('Pazar'), t('Pazartesi'), t('Salı'), t('Çarşamba'), t('Perşembe'), t('Cuma'), t('Cumartesi')];

        $timestamp = strtotime($businessDate);

        if ($timestamp === false) {
            return $businessDate;
        }

        return date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)]
            . ' ' . date('Y', $timestamp) . ', ' . $days[(int) date('w', $timestamp)];
    }
}

if (!function_exists('calendar_month_label')) {
    /**
     * "Ağustos 2026"
     */
    function calendar_month_label(string $month): string
    {
        $months = [
            1 => t('Ocak'), t('Şubat'), t('Mart'), t('Nisan'), t('Mayıs'), t('Haziran'),
            t('Temmuz'), t('Ağustos'), t('Eylül'), t('Ekim'), t('Kasım'), t('Aralık'),
        ];

        $timestamp = strtotime($month . '-01');

        if ($timestamp === false) {
            return $month;
        }

        return $months[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
    }
}

if (!function_exists('business_date_label')) {
    /**
     * Liste satirlari icin kisa business date etiketi: "26 Ağu, Çar".
     * Bu bir BUSINESS DATE'tir; timezone donusumu yapilmaz.
     */
    function business_date_label(string $businessDate): string
    {
        $shortMonths = [
            1 => t('Oca'), t('Şub'), 'Mar', t('Nis'), 'May', t('Haz'),
            t('Tem'), t('Ağu'), t('Eyl'), t('Eki'), t('Kas'), t('December.short'),
        ];
        $shortDays = [t('Paz'), t('Pzt'), t('Sal'), t('Çar'), t('Per'), t('Cum'), t('Cmt')];

        $timestamp = strtotime($businessDate);

        if ($timestamp === false) {
            return $businessDate;
        }

        return date('j', $timestamp) . ' ' . $shortMonths[(int) date('n', $timestamp)]
            . ', ' . $shortDays[(int) date('w', $timestamp)];
    }
}

if (!function_exists('business_date_full')) {
    /**
     * Yil iceren business date etiketi: "18 Nisan 1995".
     *
     * business_date_label() gun adi gosterip yili atlar; bu yakin tarihler
     * icin dogru, ancak dogum tarihi gibi alanlarda yil zorunludur.
     */
    function business_date_full(string $businessDate): string
    {
        $months = [
            1 => t('Ocak'), t('Şubat'), t('Mart'), t('Nisan'), t('Mayıs'), t('Haziran'),
            t('Temmuz'), t('Ağustos'), t('Eylül'), t('Ekim'), t('Kasım'), t('Aralık'),
        ];

        $timestamp = strtotime($businessDate);

        if ($timestamp === false) {
            return $businessDate;
        }

        return date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)]
            . ' ' . date('Y', $timestamp);
    }
}
