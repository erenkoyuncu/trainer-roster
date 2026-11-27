<?php

use App\Core\Response;

$router->get('/api/health', function () {
    Response::success('API çalışıyor.', [
        'timestamp' => date('c'),
    ]);
});
