<?php

$relative = (string) env('DB_DATABASE', 'database/database.sqlite');
if ($relative === '' || strpos($relative, "\0") !== false || preg_match('~^(?:[/\\\\]|[A-Za-z]:)~', $relative)) {
    throw new RuntimeException('DB_DATABASE must be a project-relative path.');
}
if (!preg_match('/\.(sqlite3?|db)$/', $relative)) {
    throw new RuntimeException('DB_DATABASE must use a .sqlite, .sqlite3 or .db extension.');
}
$path = base_path($relative);
$parent = realpath(dirname($path));
$root = realpath(base_path());
$public = realpath(base_path('public'));
$normalize = static function (string $value): string {
    $value = str_replace('\\', '/', $value);
    return DIRECTORY_SEPARATOR === '\\' ? strtolower($value) : $value;
};
if ($parent === false || $root === false || $public === false) {
    throw new RuntimeException('The database directory must already exist.');
}
$parentKey = $normalize($parent);
$rootKey = $normalize($root);
$publicKey = $normalize($public);
if (strpos($parentKey . '/', $rootKey . '/') !== 0 || strpos($parentKey . '/', $publicKey . '/') === 0) {
    throw new RuntimeException('The database must be inside the project and outside public/.');
}
$path = $parent . DIRECTORY_SEPARATOR . basename($path);
if (is_link($path) || (file_exists($path) && !is_file($path))) {
    throw new RuntimeException('The database must be a regular file, not a symbolic link.');
}
if (config('app.env') !== 'local' && strtolower(basename($path)) === 'demo.sqlite') {
    throw new RuntimeException('The demo database is restricted to the local environment.');
}
return ['driver' => 'sqlite', 'database' => $path];
