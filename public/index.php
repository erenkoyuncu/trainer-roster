<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Request;
use App\Core\Router;

/*
 * Minimal guvenlik basliklari.
 *
 * Bilincli olarak DAR tutuldu: uygulama ileride native WebView icinde
 * acilacagi icin agresif bir CSP veya X-Frame-Options: DENY, WebView
 * entegrasyonunu bozabilir. Bu fazda yalniz her ortamda guvenli olan
 * basliklar gonderilir; CSP mobil faza birakilmistir.
 */
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // Uygulama kendi sayfalarinda iframe kullanmaz; clickjacking'e karsi
    // yalniz ayni kaynak icin cerceveleme serbest birakilir.
    header('X-Frame-Options: SAMEORIGIN');
}

$router = new Router();

require base_path('routes/web.php');
require base_path('routes/api.php');

$router->dispatch(new Request());
