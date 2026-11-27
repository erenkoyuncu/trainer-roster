<?php
/**
 * Bagimsiz hata sayfasi: layout kullanmaz.
 * Layout Auth/Database'e dokundugu icin hata aninda tekrar patlamamalidir.
 *
 * @var bool $debug
 * @var Throwable $exception
 */
?>
<!doctype html>
<html lang="<?= e(locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>500 — TrainerRoster</title>
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body>
    <main class="app-shell">
        <section class="page">
            <h1>500</h1>
            <p><?= e(t('Beklenmeyen bir hata oluştu. Lütfen daha sonra tekrar deneyin.')) ?></p>

            <?php if (!empty($debug) && isset($exception)): ?>
                <div class="alert">
                    <strong><?= e(get_class($exception)) ?></strong>
                    <p><?= e($exception->getMessage()) ?></p>
                    <p class="muted"><?= e($exception->getFile() . ':' . $exception->getLine()) ?></p>
                </div>

                <pre class="trace"><?= e($exception->getTraceAsString()) ?></pre>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
