<section class="page">
    <h1>405</h1>
    <p><?= e(t('Bu adres için kullandığınız HTTP metodu desteklenmiyor.')) ?></p>

    <?php if (!empty($allowed)): ?>
        <p class="muted"><?= e(t('İzin verilen metotlar:')) ?> <?= e(implode(', ', $allowed)) ?></p>
    <?php endif; ?>
</section>
