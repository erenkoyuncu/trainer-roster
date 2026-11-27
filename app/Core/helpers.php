<?php

if (!function_exists('load_env')) {
    function load_env(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '' || getenv($key) !== false || array_key_exists($key, $_ENV)) {
                continue;
            }

            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        if ($value === 'true') {
            return true;
        }

        if ($value === 'false') {
            return false;
        }

        if ($value === 'null') {
            return null;
        }

        return $value;
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        return BASE_PATH . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }
}

if (!function_exists('e')) {
    /**
     * HTML kacisi.
     *
     * ENT_SUBSTITUTE olmadan htmlspecialchars(), girdide TEK bir gecersiz
     * UTF-8 bayti olsa bile TUM degeri bos string olarak dondurur; bu da
     * kullanicinin metnini sessizce yok eder. Gecersiz bayt artik U+FFFD
     * ile degistirilir, kacis davranisi aynen korunur.
     */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('config')) {
    /**
     * config('app.debug') seklinde config/*.php dosyalarindan deger okur.
     */
    function config(string $key, $default = null)
    {
        static $loaded = [];

        $segments = explode('.', $key);
        $file = array_shift($segments);

        if (!array_key_exists($file, $loaded)) {
            $path = base_path('config/' . $file . '.php');
            $loaded[$file] = is_file($path) ? require $path : [];
        }

        $value = $loaded[$file];

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }
}

if (!function_exists('base_url')) {
    /**
     * Uygulamanin web koku (subdirectory kurulumlari icin).
     * DocumentRoot = public ise bos string doner.
     */
    function base_url(): string
    {
        static $base = null;

        if ($base !== null) {
            return $base;
        }

        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');

        // Web SAPI'de SCRIPT_NAME her zaman "/" ile baslar.
        // CLI'da (migrate.php gibi) boyle olmadigi icin APP_URL fallback devreye girer.
        if (strpos($script, '/') === 0) {
            $directory = str_replace(DIRECTORY_SEPARATOR, '/', dirname($script));
            $base = rtrim($directory, '/');
            $base = ($base === '.' || $base === '/') ? '' : $base;

            return $base;
        }

        $base = rtrim((string) parse_url((string) env('APP_URL', ''), PHP_URL_PATH), '/');

        return $base;
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $path;
        }

        $path = '/' . ltrim($path, '/');

        return base_url() . $path;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url($path);
    }
}

if (!function_exists('utc_now')) {
    /**
     * Database'e yazilacak timestamp degerleri icin UTC uretir.
     * SQLite CURRENT_TIMESTAMP ile ayni standarttadir.
     */
    function utc_now(string $modifier = ''): string
    {
        $date = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if ($modifier !== '') {
            $modified = $date->modify($modifier);

            if ($modified instanceof DateTimeImmutable) {
                $date = $modified;
            }
        }

        return $date->format('Y-m-d H:i:s');
    }
}

if (!function_exists('business_today')) {
    /**
     * Uygulama timezone'una (Europe/Istanbul) gore is gunu tarihi.
     * start_date / end_date / measurement_date / daily_nutrition.date icin kullanilir.
     */
    function business_today(): string
    {
        return date('Y-m-d');
    }
}

if (!function_exists('local_datetime')) {
    /**
     * UTC timestamp degerini view tarafinda uygulama timezone'una cevirir.
     */
    function local_datetime(?string $utcDateTime, string $format = 'd.m.Y H:i'): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '';
        }

        try {
            $date = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
        } catch (Exception $e) {
            return '';
        }

        if (locale() === 'en') {
            $format = ['d.m.Y' => 'M j, Y', 'd.m.Y H:i' => 'M j, Y H:i', 'd.m.Y · H:i' => 'M j, Y · H:i'][$format] ?? $format;
        }
        return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
    }
}

if (!function_exists('local_to_utc')) {
    /**
     * Formdan gelen (datetime-local) Europe/Istanbul zamanini UTC timestamp'e cevirir.
     *
     * datetime-local "2026-08-27T18:30" formatinda gelir; "2026-08-27 18:30" de kabul edilir.
     * Gecersiz deger icin null doner (validation cagiran tarafta yapilir).
     */
    function local_to_utc(?string $localDateTime): ?string
    {
        $value = trim((string) $localDateTime);

        if ($value === '') {
            return null;
        }

        // datetime-local ayiricisini normalize et ve saniye kismini at.
        $value = str_replace('T', ' ', $value);
        $value = substr($value, 0, 16);

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $value,
            new DateTimeZone(date_default_timezone_get())
        );

        if (!$date || $date->format('Y-m-d H:i') !== $value) {
            return null;
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

if (!function_exists('utc_to_input')) {
    /**
     * UTC timestamp degerini datetime-local input'unun bekledigi
     * Europe/Istanbul formatina cevirir.
     */
    function utc_to_input(?string $utcDateTime): string
    {
        $local = local_datetime($utcDateTime, 'Y-m-d H:i');

        return $local === '' ? '' : str_replace(' ', 'T', $local);
    }
}

if (!function_exists('format_number')) {
    /**
     * REAL degerleri sade gosterir: 120.0 -> "120", 120.5 -> "120.5".
     * Database'deki precision korunur; yalniz gorunum sadelestirilir.
     * Beslenme ve olcum ekranlarinin ortak sayi formatlayicisidir.
     */
    function format_number($value, int $decimals = 1): string
    {
        $number = (float) $value;
        $formatted = number_format($number, $decimals, '.', '');

        // Gereksiz sondaki sifirlari at (120.0 -> 120).
        if (strpos($formatted, '.') !== false) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
    }
}

if (!function_exists('normalize_decimal')) {
    /**
     * Turkce virgullu girisi normalize eder: "84,5" -> "84.5".
     * Bos deger icin null doner. Sayisal dogrulama cagiran tarafta yapilir.
     */
    function normalize_decimal($value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return str_replace(',', '.', $value);
    }
}

if (!function_exists('t')) {
    /** Translate a trusted application phrase; escape at the output boundary. */
    function t(string $key): string
    {
        return \App\Core\Translator::translate($key);
    }
}

if (!function_exists('locale')) {
    function locale(): string
    {
        return \App\Core\Translator::locale();
    }
}

if (!function_exists('display_number')) {
    /** Human-readable only; form input and database values stay canonical. */
    function display_number($value, int $decimals = 1): string
    {
        $number = format_number($value, $decimals);
        return locale() === 'tr' ? str_replace('.', ',', $number) : $number;
    }
}
