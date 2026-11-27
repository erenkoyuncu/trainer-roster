<?php
use App\Core\Csrf;
use App\Core\Request;
?>
<form method="post" action="<?= e(url('/locale')) ?>" class="flex items-center gap-1" aria-label="<?= e(t('Dil')) ?>">
    <input type="hidden" name="_csrf" value="<?= e(Csrf::token()) ?>">
    <input type="hidden" name="return_to" value="<?= e((new Request())->path()) ?>">
    <button type="submit" name="locale" value="<?= locale() === 'en' ? 'tr' : 'en' ?>" class="app-btn app-btn--ghost app-btn--sm" aria-label="<?= e(locale() === 'en' ? 'Türkçeye geç' : 'Switch to English') ?>" title="<?= e(locale() === 'en' ? 'Türkçe' : 'English') ?>"><?= locale() === 'en' ? 'TR' : 'EN' ?></button>
</form>
