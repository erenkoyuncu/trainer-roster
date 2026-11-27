<!doctype html>
<html lang="<?= e(locale()) ?>" data-theme="light" data-color-theme="community" data-appearance="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F8F9FA" data-theme-color>
    <?php require base_path('resources/views/partials/theme-boot.php'); ?>
    <title><?= e(t('Giriş — TrainerRoster')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="app-body">
    <?= $content ?>
    <script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
