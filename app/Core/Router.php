<?php

namespace App\Core;

class Router
{
    private $routes = [];

    public function get(string $path, $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function put(string $path, $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    public function patch(string $path, $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    public function delete(string $path, $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function add(string $method, string $path, $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $this->normalize($path),
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): void
    {
        $requestMethod = $request->method();
        $requestPath = $this->normalize($request->path());

        // HEAD istekleri GET route'u ile karsilanir.
        $effectiveMethod = $requestMethod === 'HEAD' ? 'GET' : $requestMethod;

        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($this->pattern($route['path']), $requestPath, $matches)) {
                continue;
            }

            if ($route['method'] !== $effectiveMethod) {
                $allowedMethods[$route['method']] = true;
                continue;
            }

            $params = [];

            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            $this->runHandler($route['handler'], $request, $params);
            return;
        }

        if ($allowedMethods !== []) {
            $this->methodNotAllowed(array_keys($allowedMethods), $request);
            return;
        }

        $this->notFound($request);
    }

    private function methodNotAllowed(array $allowed, Request $request): void
    {
        if (in_array('GET', $allowed, true) && !in_array('HEAD', $allowed, true)) {
            $allowed[] = 'HEAD';
        }

        header('Allow: ' . implode(', ', $allowed));

        if ($request->expectsJson()) {
            Response::error(t('Bu adres için HTTP metodu desteklenmiyor.'), [
                'allowed' => $allowed,
            ], 405);
        }

        http_response_code(405);
        View::render('errors.405', ['allowed' => $allowed], 'app');
    }

    private function notFound(Request $request): void
    {
        if ($request->expectsJson()) {
            Response::error(t('Kayıt veya adres bulunamadı.'), [], 404);
        }

        http_response_code(404);
        View::render('errors.404', [], 'app');
    }

    private function pattern(string $path): string
    {
        $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $path);

        return '#^' . $pattern . '$#';
    }

    private function runHandler($handler, Request $request, array $params): void
    {
        // [Controller::class, "method"] formu once kontrol edilir.
        // is_callable() bu diziyi de true dondurur ve metodu statik cagirmaya calisirdi.
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0])) {
            [$class, $method] = $handler;
            $controller = new $class();
            $controller->{$method}($request, $params);
            return;
        }

        if (is_callable($handler)) {
            call_user_func($handler, $request, $params);
            return;
        }

        throw new \RuntimeException('Invalid route handler.');
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '//' ? '/' : $path;
    }
}
