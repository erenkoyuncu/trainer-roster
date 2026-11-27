<?php

namespace App\Core;

use ErrorException;
use Throwable;

class ErrorHandler
{
    /** Istegi kesmeyen, yalnizca loglanan hata seviyeleri. */
    private const NON_FATAL = [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED];

    /** @var bool Handler icinde yeni hata olusursa sonsuz donguyu engeller. */
    private static $handling = false;

    public static function register(): void
    {
        error_reporting(E_ALL);

        // Ciktinin kontrolu tamamen bu sinifta.
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * PHP notice/warning gibi hatalari exception'a cevirir.
     */
    public static function handleError(int $severity, string $message, string $file = '', int $line = 0): bool
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        $exception = new ErrorException($message, 0, $severity, $file, $line);

        // Notice / deprecated seviyesindeki uyarilar istegi kesmez, yalnizca loglanir.
        // Boylece tek bir deprecation production akisini durdurmaz.
        if (in_array($severity, self::NON_FATAL, true)) {
            self::log($exception);

            return true;
        }

        throw $exception;
    }

    public static function handleException(Throwable $e): void
    {
        if (self::$handling) {
            return;
        }

        self::$handling = true;

        self::log($e);
        self::render($e);
    }

    public static function handleShutdown(): void
    {
        $error = error_get_last();

        if (!$error) {
            return;
        }

        $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_CORE_WARNING, E_COMPILE_ERROR, E_COMPILE_WARNING];

        if (!in_array($error['type'], $fatal, true)) {
            return;
        }

        self::handleException(new ErrorException(
            $error['message'],
            0,
            $error['type'],
            $error['file'],
            $error['line']
        ));
    }

    /**
     * Gercek hata detayi her zaman log dosyasina yazilir.
     */
    private static function log(Throwable $e): void
    {
        try {
            $path = base_path('storage/logs/app.log');
            $directory = dirname($path);

            if (!is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            $entry = sprintf(
                "[%s UTC] %s: %s in %s:%d%s%s%s%s",
                gmdate('Y-m-d H:i:s'),
                get_class($e),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                PHP_EOL,
                $e->getTraceAsString(),
                PHP_EOL,
                PHP_EOL
            );

            file_put_contents($path, $entry, FILE_APPEND | LOCK_EX);
        } catch (Throwable $ignored) {
            // Loglama basarisiz olsa bile kullaniciya 500 gostermeye devam et.
        }
    }

    private static function render(Throwable $e): void
    {
        $debug = (bool) config('app.debug', false);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, '[ERROR] ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL);

            if ($debug) {
                fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . PHP_EOL . $e->getTraceAsString() . PHP_EOL);
            }

            exit(1);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code(500);
        }

        $request = new Request();

        if ($request->expectsJson()) {
            self::renderJson($e, $debug);
            exit;
        }

        try {
            View::render('errors.500', [
                'debug' => $debug,
                'exception' => $e,
            ], '');
        } catch (Throwable $inner) {
            echo '<!doctype html><meta charset="utf-8"><title>500</title>'
                . '<h1>500</h1><p>An unexpected error occurred.</p>';
        }

        exit;
    }

    private static function renderJson(Throwable $e, bool $debug): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        $payload = [
            'success' => false,
            'message' => t('Beklenmeyen bir hata oluştu.'),
            'errors' => [],
        ];

        if ($debug) {
            $payload['errors'] = [
                'exception' => get_class($e),
                'detail' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
