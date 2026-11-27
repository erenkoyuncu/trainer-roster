<?php
// Development-only router for PHP's built-in server.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$public = realpath(dirname(__DIR__) . '/public');
$uri = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (strpos($uri, "\0") !== false || strpos($uri, '\\') !== false || preg_match('~(?:^|/)\.[^/]*(?:/|$)~', $uri)) {
    http_response_code(404); exit;
}
$file = realpath($public . '/' . ltrim($uri, '/'));
if ($file !== false && is_file($file) && strpos($file, $public . DIRECTORY_SEPARATOR) === 0
    && preg_match('~^/(assets|uploads)/~', $uri)
    && preg_match('~\.(css|js|png|jpe?g|webp|gif|ico|svg|woff2?|ttf)$~i', $file)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $public . '/index.php';
