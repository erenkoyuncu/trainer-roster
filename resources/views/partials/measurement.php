<?php

/**
 * Olcum gorunum yardimcilari.
 *
 * Birim BILGISI view katmanindadir; database yalniz numeric deger saklar.
 */

if (!function_exists('measurement_value')) {
    /**
     * "84.2 kg" seklinde deger + birim. Deger yoksa "—".
     */
    function measurement_value(?array $record, string $field): string
    {
        $rules = App\Services\MeasurementService::FIELDS[$field] ?? null;

        if ($record === null || $rules === null || $record[$field] === null) {
            return '—';
        }

        return display_number($record[$field]) . ' ' . $rules['unit'];
    }
}

if (!function_exists('measurement_delta')) {
    /**
     * Onceki olcume gore MUTLAK fark: "-1.4 kg" / "+0.6 kg".
     * Fark yoksa bos string doner (gosterilmez).
     */
    function measurement_delta(array $deltas, string $field): string
    {
        if (!array_key_exists($field, $deltas)) {
            return '';
        }

        $rules = App\Services\MeasurementService::FIELDS[$field] ?? null;
        $delta = (float) $deltas[$field];

        if ($rules === null) {
            return '';
        }

        // Renk NOTRDUR: yon-bazli yesil/turuncu, kas kutlesindeki artisi
        // uyari gibi gosteriyordu. Bu faz yorum/trend uretmez; isaret (+/-)
        // yonu zaten ifade eder.
        $sign = $delta > 0 ? '+' : ($delta < 0 ? '-' : '');

        return '<span class="delta">'
            . e($sign . display_number(abs($delta)) . ' ' . $rules['unit'])
            . '</span>';
    }
}
