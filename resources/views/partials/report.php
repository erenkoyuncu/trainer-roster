<?php

/**
 * Rapor gorunum yardimcilari.
 *
 * Yalnizca BICIMLEME yapar; hesaplama ReportService'tedir.
 */

if (!function_exists('report_rate')) {
    /**
     * Katilim orani etiketi.
     *
     * null = payda 0 (henuz yoklama alinmamis). "0%" yaniltici oldugu icin
     * "—" gosterilir.
     */
    function report_rate(?float $rate): string
    {
        if ($rate === null) {
            return '—';
        }

        return e(display_number($rate) . '%');
    }
}

if (!function_exists('report_delta')) {
    /**
     * Isaretli kredi hareketi: "+12" / "-3" / "0".
     */
    function report_delta(int $amount): string
    {
        if ($amount === 0) {
            return '<span class="credit-amount">0</span>';
        }

        $class = $amount < 0 ? 'credit-amount credit-amount--out' : 'credit-amount credit-amount--in';

        return '<span class="' . $class . '">' . e(($amount > 0 ? '+' : '') . $amount) . '</span>';
    }
}

if (!function_exists('report_period_options')) {
    function report_period_options(): array
    {
        return [
            'this_month' => t('Bu Ay'),
            'last_month' => t('Geçen Ay'),
            'custom' => t('Özel Aralık'),
        ];
    }
}
