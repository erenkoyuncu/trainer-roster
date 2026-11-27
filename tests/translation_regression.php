<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Translator;
use App\Core\View;

$count = 0;
function translationCheck(bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, '[FAIL] ' . $label . PHP_EOL); exit(1); }
    $GLOBALS['count']++;
    echo '[PASS] ' . $label . PHP_EOL;
}
$en = require base_path('resources/lang/en.php');
$tr = require base_path('resources/lang/tr.php');
translationCheck(array_keys($en) === array_keys($tr), 'Catalog key parity');
translationCheck(count($en) >= 700 && !in_array('', $en, true) && !in_array('', $tr, true), 'Catalog entries populated');
$placeholders = static function (string $value): array {
    preg_match_all('/%(?:\d+\$)?[sdif]/', $value, $m);
    $matches = $m[0]; sort($matches); return $matches;
};
$valid = true;
foreach ($en as $key => $value) { if ($placeholders($value) !== $placeholders($tr[$key])) { $valid = false; break; } }
translationCheck($valid, 'Format placeholders preserved');
$missing = [];
foreach (['app', 'resources/views'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') { continue; }
        $tokens = token_get_all(file_get_contents($file->getPathname()));
        for ($i = 0; $i < count($tokens); $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING || $tokens[$i][1] !== 't') { continue; }
            $j = $i + 1;
            while (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_WHITESPACE) { $j++; }
            if (($tokens[$j++] ?? null) !== '(') { continue; }
            while (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_WHITESPACE) { $j++; }
            $arg = $tokens[$j] ?? null;
            if (!is_array($arg) || $arg[0] !== T_CONSTANT_ENCAPSED_STRING) { continue; }
            $key = str_replace(["\\'", "\\\\"], ["'", "\\"], substr($arg[1], 1, -1));
            if (!array_key_exists($key, $en) || !array_key_exists($key, $tr)) { $missing[] = $key; }
        }
    }
}
translationCheck(!$missing, 'All static translation calls resolve: ' . implode(', ', $missing));
$_COOKIE['gym_locale'] = 'tr';
translationCheck(locale() === 'tr', 'Valid locale cookie respected');
$_COOKIE['gym_locale'] = ['en'];
translationCheck(locale() === (Translator::supports(config('app.locale')) ? config('app.locale') : 'en'), 'Malformed cookie falls back to configured locale');
translationCheck(!Translator::supports('../en') && !Translator::supports('de') && !Translator::supports([]), 'Unsupported locales rejected');
Translator::setLocale('en');
translationCheck(t('Giriş yap') === 'Sign in' && t('Dersler') === 'Lessons', 'English labels');
translationCheck(t('December.short') === 'Dec', 'Context-specific month abbreviation');
translationCheck(t('unknown.application.key') === 'unknown.application.key', 'Missing key fallback');
translationCheck(display_number(12.5) === '12.5', 'English number display');
translationCheck(str_contains(calendar_long_date('2026-11-27'), 'November') && str_contains(calendar_long_date('2026-11-27'), 'Friday'), 'English calendar date');
translationCheck(Translator::returnPath('/members/12/credits') === '/members/12/credits', 'Internal return path accepted');
translationCheck(Translator::returnPath('//example.invalid') === '/' && Translator::returnPath('https://example.invalid') === '/' && Translator::returnPath('/%2fexample.invalid') === '/' && Translator::returnPath("/\r\n") === '/', 'External and malformed return paths rejected');
translationCheck(str_contains(lesson_status_badge('active'), 'Active') && str_contains(participant_status_badge('attended'), 'Attended'), 'English status labels');
translationCheck(sprintf(t('%d kredilik paket tanımlandı. Toplam kalan: %d'), 5, 9) === 'Package of 5 credits assigned. Total remaining: 9', 'Dynamic message interpolation');
$_SERVER['REQUEST_URI'] = '/login';
ob_start(); View::render('auth.login', ['csrf' => 'synthetic-token', 'error' => '<script>example</script>'], 'auth'); $html = ob_get_clean();
translationCheck(str_contains($html, 'lang="en"') && str_contains($html, 'Welcome back.') && str_contains($html, 'Sign in — TrainerRoster') && str_contains($html, '&lt;script&gt;example&lt;/script&gt;'), 'English login render and HTML escaping');
Translator::setLocale('tr');
translationCheck(t('Giriş yap') === 'Giriş yap' && t('Dersler') === 'Dersler', 'Turkish labels');
translationCheck(t('December.short') === 'Ara', 'Turkish month abbreviation');
translationCheck(display_number(12.5) === '12,5' && format_number(12.5) === '12.5', 'Localized display, canonical form value');
translationCheck(str_contains(calendar_long_date('2026-11-27'), 'Kasım') && str_contains(calendar_long_date('2026-11-27'), 'Cuma'), 'Turkish calendar date');
translationCheck(utc_to_input('2026-11-27 12:00:00') === '2026-11-27T' . local_datetime('2026-11-27 12:00:00', 'H:i'), 'Canonical datetime input unaffected');
ob_start(); View::render('auth.login', ['csrf' => 'synthetic-token', 'error' => null], 'auth'); $html = ob_get_clean();
translationCheck(str_contains($html, 'lang="tr"') && str_contains($html, 'Tekrar hoş geldin.') && str_contains($html, 'Giriş — TrainerRoster'), 'Turkish login render');
echo $count . " translation regression checks passed.\n";
