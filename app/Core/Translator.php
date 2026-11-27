<?php

namespace App\Core;

final class Translator
{
    private const SUPPORTED = ['en', 'tr'];
    private static array $catalogs = [];
    private static ?string $override = null;

    public static function supports($locale): bool
    {
        return is_string($locale) && in_array($locale, self::SUPPORTED, true);
    }

    public static function locale(): string
    {
        if (self::$override !== null) {
            return self::$override;
        }
        $cookie = $_COOKIE['gym_locale'] ?? null;
        if (self::supports($cookie)) {
            return $cookie;
        }
        $default = config('app.locale', 'en');
        return self::supports($default) ? $default : 'en';
    }

    public static function setLocale(string $locale): void
    {
        if (!self::supports($locale)) {
            throw new \InvalidArgumentException('Unsupported locale.');
        }
        self::$override = $locale;
    }

    public static function translate(string $key): string
    {
        $locale = self::locale();
        return self::catalog($locale)[$key] ?? self::catalog('tr')[$key] ?? $key;
    }

    private static function catalog(string $locale): array
    {
        if (!isset(self::$catalogs[$locale])) {
            self::$catalogs[$locale] = require base_path('resources/lang/' . $locale . '.php');
        }
        return self::$catalogs[$locale];
    }

    /** Only application-relative paths may be used after a language change. */
    public static function returnPath($path): string
    {
        if (!is_string($path) || !preg_match('#^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]*$#D', $path)) {
            return '/';
        }
        return $path;
    }
}
