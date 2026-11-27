<?php

namespace App\Core;

class Request
{
    /** @var array|null Cozumlenmis JSON body (lazy). */
    private $json;

    /** @var bool JSON body gonderildi ama parse edilemedi. */
    private $jsonInvalid = false;

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $base = base_url();

        if ($base !== '' && strpos((string) $uri, $base) === 0) {
            $uri = substr((string) $uri, strlen($base));
        }

        $path = '/' . trim((string) $uri, '/');

        return $path === '//' ? '/' : $path;
    }

    public function ip(): string
    {
        // Proxy header'larina guvenilmez.
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    /**
     * Onceki davranis korunur: $_POST -> $_GET.
     * Ek olarak JSON body de fallback edilir.
     */
    public function input(string $key, $default = null)
    {
        if (isset($_POST[$key])) {
            return $_POST[$key];
        }

        if (isset($_GET[$key])) {
            return $_GET[$key];
        }

        $json = $this->json();

        return $json[$key] ?? $default;
    }

    public function all(): array
    {
        return array_merge($this->json(), $_GET, $_POST);
    }

    public function isAjax(): bool
    {
        return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    }

    public function isJson(): bool
    {
        return strpos(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false;
    }

    /**
     * Istemcinin JSON yanit bekleyip beklemedigini belirler.
     */
    public function expectsJson(): bool
    {
        if ($this->isJson() || $this->isAjax()) {
            return true;
        }

        if (strpos(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false) {
            return true;
        }

        $path = $this->path();

        return $path === '/api' || strpos($path, '/api/') === 0;
    }

    /**
     * JSON request body. Gecersiz JSON'da bos array doner, hata isaretlenir.
     */
    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }

        $this->json = [];

        if (!$this->isJson()) {
            return $this->json;
        }

        $raw = file_get_contents('php://input');

        if ($raw === false || trim($raw) === '') {
            return $this->json;
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            $this->jsonInvalid = true;

            return $this->json;
        }

        $this->json = $decoded;

        return $this->json;
    }

    public function hasInvalidJson(): bool
    {
        $this->json();

        return $this->jsonInvalid;
    }
}
