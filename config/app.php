<?php

$environment = (string) env('APP_ENV', 'production');

return [
    'env' => $environment,
    'debug' => $environment === 'local' && env('APP_DEBUG', false) === true,
    'url' => env('APP_URL', 'http://localhost'),
    'locale' => env('APP_LOCALE', 'en'),
    'timezone' => env('APP_TIMEZONE', 'Europe/Istanbul'),
];
