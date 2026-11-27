<?php

namespace App\Core;

/**
 * POST-Redirect-GET akisinda tek seferlik mesaj/veri tasima.
 *
 * Validation hatalarinda kullanici forma geri gonderilir; hata mesajlari ve
 * girilen degerler bu katman uzerinden tasinir. Boylece SQL exception veya
 * stack trace kullaniciya hicbir zaman gosterilmez.
 */
class Flash
{
    public static function set(string $key, $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    /**
     * Degeri okur ve session'dan siler.
     */
    public static function pull(string $key, $default = null)
    {
        if (!isset($_SESSION['_flash'][$key])) {
            return $default;
        }

        $value = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);

        return $value;
    }

    public static function success(string $message): void
    {
        self::set('success', $message);
    }

    public static function error(string $message): void
    {
        self::set('error', $message);
    }

    /**
     * Validation hatalari + kullanicinin girdigi degerler.
     * Sifre alanlari asla geri tasinmaz.
     */
    public static function withInput(array $errors, array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['_csrf']);

        self::set('errors', $errors);
        self::set('old', $input);
    }
}
