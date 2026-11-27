<?php

/**
 * Color theme kayit defteri.
 *
 * Tek dogruluk kaynagi resources/css/app.css icindeki preset bloklaridir;
 * buradaki degerler yalnizca sunum tarafinin (theme picker onizlemeleri ve
 * meta theme-color) ayni renkleri bilmesi icin aynalanir.
 *
 * swatch: her presetin KENDI grubundan 4 renk. Bir ekranda yalnizca aktif
 * presetin renkleri bulunur; picker onizlemeleri bunun tek istisnasidir ve
 * sadece 12px'lik noktalardan olusur.
 */

/**
 * @return array<string, array{label: string, swatch: string[], bg: array{light: string, dark: string}}>
 */
function theme_presets(): array
{
    return [
        'performance' => [
            'label' => t('Performans'),
            'swatch' => ['#1A1A2E', '#E63946', '#36454F', '#F8F9FA'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#1A1A2E'],
        ],
        'premium' => [
            'label' => 'Premium',
            'swatch' => ['#1D3557', '#C9A84C', '#D4C5B2', '#F8F9FA'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#1D3557'],
        ],
        'community' => [
            'label' => t('Topluluk'),
            'swatch' => ['#457B9D', '#FF6B35', '#2D6A4F', '#F8F9FA'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#16354A'],
        ],
        'cardio' => [
            'label' => t('Kardiyo'),
            'swatch' => ['#457B9D', '#88BDBC', '#6C757D', '#F8F9FA'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#2A353D'],
        ],
        'cycling' => [
            'label' => t('Bisiklet'),
            'swatch' => ['#1B4965', '#FF6B35', '#88BDBC', '#F8F9FA'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#123246'],
        ],
        'wellness' => [
            'label' => 'Wellness',
            'swatch' => ['#9DB5A0', '#D8C4E0', '#D4A76A', '#FFF8E7'],
            'bg' => ['light' => '#FFF8E7', 'dark' => '#3E3325'],
        ],
        'recovery' => [
            'label' => 'Recovery',
            'swatch' => ['#88BDBC', '#D8C4E0', '#6C757D', '#F8F9FA'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#2E353C'],
        ],
        'studio' => [
            'label' => 'Studio',
            'swatch' => ['#C9858F', '#D8C4E0', '#FFB4A2', '#C9A84C'],
            'bg' => ['light' => '#F8F9FA', 'dark' => '#3A2A2E'],
        ],    ];
}

/**
 * Appearance ekseni. 'system' isletim sistemi tercihini takip eder.
 *
 * @return array<string, array{label: string, icon: string}>
 */
function theme_appearances(): array
{
    return [
        'system' => ['label' => t('Sistem'), 'icon' => 'device'],
        'light' => ['label' => t('Açık'), 'icon' => 'sun'],
        'dark' => ['label' => t('Koyu'), 'icon' => 'moon'],
    ];
}

/** Varsayilan color theme. */
function theme_default(): string
{
    return 'community';
}

/** Varsayilan appearance. */
function theme_default_appearance(): string
{
    return 'system';
}

/**
 * meta theme-color icin preset -> {light, dark} zemin haritasi.
 *
 * @return array<string, array{light: string, dark: string}>
 */
function theme_backgrounds(): array
{
    $map = [];

    foreach (theme_presets() as $slug => $preset) {
        $map[$slug] = $preset['bg'];
    }

    return $map;
}
