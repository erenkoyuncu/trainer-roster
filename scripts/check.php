<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$failed = false;
$check = static function (bool $ok, string $label) use (&$failed): void {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
};
$check(PHP_VERSION_ID >= 80300, 'PHP 8.3 or newer (release baseline)');
foreach (['pdo_sqlite', 'sqlite3', 'mbstring', 'session'] as $extension) {
    $check(extension_loaded($extension), 'PHP extension: ' . $extension);
}
require dirname(__DIR__) . '/bootstrap/app.php';
$check(in_array(config('app.env'), ['local', 'production'], true), 'APP_ENV is local or production');
$check(config('app.env') !== 'production' || parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https', 'Production APP_URL uses HTTPS');
try {
    $path = config('database.database');
    $check(is_writable(dirname($path)), 'Database directory writable');
    $check(!file_exists($path) || (is_readable($path) && is_writable($path)), 'Database file permissions');
} catch (Throwable $e) {
    $check(false, $e->getMessage());
}
foreach (['storage/logs', 'storage/cache'] as $dir) {
    $check(is_dir(base_path($dir)) && is_writable(base_path($dir)), $dir . ' writable');
}
$check(is_file(base_path('public/assets/css/app.css')), 'Compiled CSS present');
echo $failed ? "Preflight failed.\n" : "Preflight passed.\n";
exit($failed ? 1 : 0);
