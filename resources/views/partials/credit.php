<?php

/**
 * Kredi gorunum yardimcilari.
 */

if (!function_exists('credit_level_class')) {
    /**
     * Geriye donuk uyum: uyari seviyesi artik yalniz rozetle ifade edilir,
     * kart yuzeyi renklendirilmez (yumusak UI karari).
     */
    function credit_level_class(string $level): string
    {
        return '';
    }
}

if (!function_exists('credit_level_badge')) {
    function credit_level_badge(string $level, int $remaining): string
    {
        if ($level === 'empty') {
            return '<span class="app-badge app-badge--lilac">' . e(t('Paket bitti')) . '</span>';
        }

        if ($level === 'critical') {
            return '<span class="app-badge app-badge--lilac">' . e((string) $remaining) . e(t(' kredi kaldı')) . '</span>';
        }

        if ($level === 'low') {
            return '<span class="app-badge app-badge--lilac">' . e((string) $remaining) . e(t(' kredi kaldı')) . '</span>';
        }

        return '<span class="app-badge app-badge--mint">' . e(t('Yeterli')) . '</span>';
    }
}

if (!function_exists('package_status_label')) {
    /**
     * Paketin TURETILMIS durumu (CreditService::packageState).
     * "expired" kolon degeri degil, expires_at uzerinden hesaplanir.
     */
    function package_status_label(string $state): string
    {
        $map = [
            'active' => [t('Aktif'), 'app-badge app-badge--mint'],
            'completed' => [t('Tamamlandı'), 'app-badge'],
            'cancelled' => [t('İptal'), 'app-badge app-badge--lilac'],
            'expired' => [t('Süresi doldu'), 'app-badge app-badge--lilac'],
        ];

        [$label, $class] = $map[$state] ?? [$state, 'app-badge'];

        return '<span class="' . $class . '">' . e($label) . '</span>';
    }
}

if (!function_exists('package_expiry_note')) {
    /**
     * Bitis tarihi uyarisi. Kredi uyarisindan AYRIDIR; karistirilmaz.
     */
    function package_expiry_note(?int $daysLeft): string
    {
        if ($daysLeft === null) {
            return '';
        }

        if ($daysLeft < 0) {
            return '<span class="app-badge app-badge--lilac">' . e(t('Paket süresi doldu')) . '</span>';
        }

        if ($daysLeft > App\Services\CreditService::EXPIRY_WARNING_DAYS) {
            return '';
        }

        $text = $daysLeft === 0
            ? t('Paketin süresi bugün doluyor.')
            : t('Paketin süresi ') . $daysLeft . t(' gün sonra doluyor.');

        return '<span class="app-badge app-badge--lilac">' . e($text) . '</span>';
    }
}

if (!function_exists('credit_amount_label')) {
    /**
     * Isaretli kredi tutari: "+12" / "-1".
     */
    function credit_amount_label(int $amount): string
    {
        $class = $amount < 0 ? 'credit-amount credit-amount--out' : 'credit-amount credit-amount--in';
        $sign = $amount > 0 ? '+' : '';

        return '<span class="' . $class . '">' . e($sign . $amount) . '</span>';
    }
}

if (!function_exists('credit_type_label')) {
    function credit_type_label(string $type): string
    {
        $map = [
            'package_created' => t('Paket tanımlandı'),
            'lesson_attended' => t('Derse katıldı'),
            'attendance_reverted' => t('Katılım geri alındı'),
            'manual_add' => t('Manuel kredi eklendi'),
            'manual_subtract' => t('Manuel kredi düşüldü'),
            'package_cancelled' => t('Paket iptal edildi'),
            'correction' => t('Düzeltme'),
        ];

        return $map[$type] ?? $type;
    }
}

if (!function_exists('participant_status_short')) {
    /**
     * Katilim durumu — trainer dilinde.
     */
    function participant_status_short(string $status): string
    {
        $map = [
            'attended' => t('Geldi'),
            'absent' => t('Gelmedi'),
            'reserved' => t('Rezerve'),
            'cancelled' => t('İptal'),
        ];

        return $map[$status] ?? $status;
    }
}
