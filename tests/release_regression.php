<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/helpers.php';
$count = 0;
function releaseCheck(bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, '[FAIL] ' . $label . PHP_EOL); exit(1); }
    $GLOBALS['count']++;
    echo '[PASS] ' . $label . PHP_EOL;
}
function releaseEnv(string $key, string $value): void {
    $_ENV[$key] = $value;
    putenv($key . '=' . $value);
}
function rejectDb(string $path): bool {
    releaseEnv('DB_DATABASE', $path);
    try { require BASE_PATH . '/config/database.php'; return false; }
    catch (RuntimeException $e) { return true; }
}
$tmp = tempnam(sys_get_temp_dir(), 'gym-env-');
if ($tmp === false) { exit(1); }
try {
    releaseEnv('GYM_RELEASE_TEST', 'external');
    file_put_contents($tmp, "GYM_RELEASE_TEST=fromfile\n");
    load_env($tmp);
    releaseCheck(env('GYM_RELEASE_TEST') === 'external', 'Process environment wins over .env');
} finally { unlink($tmp); }
releaseEnv('APP_ENV', 'production');
releaseEnv('APP_DEBUG', 'true');
releaseCheck(config('app.debug') === false, 'Production debug forced off');
releaseEnv('DB_DATABASE', 'database/database.sqlite');
$db = require BASE_PATH . '/config/database.php';
releaseCheck(basename($db['database']) === 'database.sqlite', 'Standard SQLite path accepted');
releaseCheck(rejectDb('public/test.sqlite'), 'Public database path rejected');
releaseCheck(rejectDb('../test.sqlite'), 'Project escape rejected');
releaseCheck(rejectDb('/tmp/test.sqlite'), 'Absolute POSIX path rejected');
releaseCheck(rejectDb('C:\\temp\\test.sqlite'), 'Absolute Windows path rejected');
releaseCheck(rejectDb('database/test.txt'), 'Untracked database extension rejected');
releaseCheck(rejectDb('database/demo.sqlite'), 'Production demo database rejected');
echo $count . " release regression checks passed.\n";
