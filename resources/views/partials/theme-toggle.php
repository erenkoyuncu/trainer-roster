<?php

/**
 * Tema anahtari. Erisilebilir: gercek buton, aria-label ve ekran okuyucu metni.
 */
?>
<button type="button" class="app-iconbtn app-iconbtn--plain" data-theme-toggle
        aria-label="<?= e(t('Açık / koyu tema değiştir')) ?>">
    <span data-theme-icon="light"><?= svg_icon('sun', 19) ?></span>
    <span data-theme-icon="dark"><?= svg_icon('moon', 19) ?></span>
    <span class="app-sr"><?= e(t('Temayı değiştir')) ?></span>
</button>
