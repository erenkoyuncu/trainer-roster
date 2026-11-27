<?php

namespace App\Core;

class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }

    public static function validate(?string $token): bool
    {
        if (!$token || empty($_SESSION['_csrf'])) {
            return false;
        }

        return hash_equals($_SESSION['_csrf'], $token);
    }

    /**
     * Request icindeki CSRF tokenini dogrular.
     * Basarisizsa istemci tipine gore (JSON / HTML) 419 uretir ve akisi keser.
     */
    public static function requireValid(Request $request): void
    {
        if (self::validate(self::tokenFromRequest($request))) {
            return;
        }

        self::reject($request);
    }

    /**
     * Form (_csrf) veya API (X-CSRF-Token header) tokenini okur.
     */
    public static function tokenFromRequest(Request $request): ?string
    {
        $token = $request->input('_csrf');

        if ($token === null && isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        return is_string($token) ? $token : null;
    }

    public static function reject(Request $request): void
    {
        if ($request->expectsJson()) {
            Response::error(t('Geçersiz veya süresi dolmuş güvenlik anahtarı.'), [], 419);
        }

        http_response_code(419);
        View::render('errors.419', [], 'app');
        exit;
    }
}
