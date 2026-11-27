<?php

namespace App\Core;

class Response
{
    /**
     * JSON_HEX_* bayraklari defense-in-depth icindir: kullanici kaynakli
     * metinlerdeki < > & ' " karakterleri \u00XX olarak kacirilir.
     * Boylece yanit yanlislikla HTML olarak yorumlanirsa veya bir script
     * blogunun icine gomulurse </script> ile cikis yapilamaz.
     * Degerler istemci tarafinda cozuldugunde birebir aynidir.
     */
    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');

        echo json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        exit;
    }

    public static function success(string $message = '', array $data = [], int $status = 200): void
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(string $message, array $errors = [], int $status = 400): void
    {
        self::json([
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ], $status);
    }
}
