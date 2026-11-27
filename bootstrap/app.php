<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/helpers.php';

// View helper'lari (ikon seti ve role-based navigation tanimi).
// View::render() once view'i, sonra layout'u calistirdigi icin bu fonksiyonlar
// layout'tan degil bootstrap'ten yuklenir; aksi halde view icinde tanimsiz olurlar.
require BASE_PATH . '/resources/views/partials/theme.php';
require BASE_PATH . '/resources/views/partials/icons.php';
require BASE_PATH . '/resources/views/partials/navigation.php';
require BASE_PATH . '/resources/views/partials/lesson.php';
require BASE_PATH . '/resources/views/partials/calendar.php';
require BASE_PATH . '/resources/views/partials/measurement.php';
require BASE_PATH . '/resources/views/partials/credit.php';
require BASE_PATH . '/resources/views/partials/note.php';
require BASE_PATH . '/resources/views/partials/report.php';

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = BASE_PATH . '/app/';

    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

load_env(BASE_PATH . '/.env');

ini_set('zend.exception_ignore_args', '1');
\App\Core\ErrorHandler::register();

// Uygulama timezone'u yalnizca goruntuleme ve business date (Y-m-d) icindir.
// Database'e yazilan timestamp degerleri UTC'dir (bkz. utc_now()).
date_default_timezone_set((string) config('app.timezone', 'Europe/Istanbul'));

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_name((string) env('SESSION_NAME', 'gym_session'));

    session_set_cookie_params([
        'lifetime' => (int) env('SESSION_LIFETIME', '120') * 60,
        'path' => '/',
        'domain' => '',
        'secure' => \App\Core\Auth::secureCookies(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new \RuntimeException('Session startup failed.');
    }

    \App\Core\Auth::restoreFromRememberToken();
}
