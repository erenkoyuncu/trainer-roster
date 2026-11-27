<?php

/**
 * Tema secici.
 *
 * Iki bagimsiz eksen tek bolumde sunulur:
 *   MOD          system / light / dark   -> data-theme
 *   RENK TEMASI  8 preset                -> data-color-theme
 *
 * Secim aninda uygulanir; kaydet butonu yoktur ve sunucuya istek gitmez.
 * Tercih localStorage'da tutulur (gym-appearance, gym-color-theme), bu yuzden
 * burada form/POST/CSRF yoktur.
 */

$presets = theme_presets();
$appearances = theme_appearances();

$activeAppearance = theme_default_appearance();
$activeColorTheme = theme_default();
?>
<section class="app-section">
    <div class="app-section__head">
        <h2 class="app-section__title"><?= e(t('Görünüm')) ?></h2>
    </div>

    <div class="grid gap-3">
        <?php /* MOD: sistem tercihini takip et veya sabitle. */ ?>
        <div class="grid gap-2">
            <span class="app-label" id="appearance-label"><?= e(t('Mod')) ?></span>

            <div class="app-segment" role="radiogroup" aria-labelledby="appearance-label">
                <?php foreach ($appearances as $value => $option): ?>
                    <label class="app-segment__opt">
                        <input class="app-choice__input"
                               type="radio"
                               name="gym-appearance"
                               value="<?= e($value) ?>"
                               data-appearance-option
                               <?= $value === $activeAppearance ? 'checked' : '' ?>>
                        <span class="app-segment__face">
                            <?= svg_icon($option['icon'], 16) ?><?= e($option['label']) ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <?php /* RENK TEMASI: her satir yalnizca kendi grubunun 4 rengini onizler. */ ?>
        <div class="grid gap-2">
            <span class="app-label" id="color-theme-label"><?= e(t('Renk teması')) ?></span>

            <div class="app-card app-card--flush app-divide" role="radiogroup" aria-labelledby="color-theme-label">
                <?php foreach ($presets as $slug => $preset): ?>
                    <label class="app-theme">
                        <input class="app-choice__input"
                               type="radio"
                               name="gym-color-theme"
                               value="<?= e($slug) ?>"
                               data-color-theme-option
                               <?= $slug === $activeColorTheme ? 'checked' : '' ?>>

                        <span class="app-theme__face">
                            <span class="app-theme__dots" aria-hidden="true">
                                <?php foreach ($preset['swatch'] as $index => $unused): ?>
                                    <span class="app-theme__dot app-swatch--<?= e($slug . '-' . ($index + 1)) ?>"></span>
                                <?php endforeach; ?>
                            </span>

                            <span class="app-theme__label"><?= e($preset['label']) ?></span>
                            <span class="app-theme__check"><?= svg_icon('check', 18) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <p class="app-help"><?= e(t('Tercihin bu cihazda saklanır. “Sistem” seçiliyken cihazın açık/koyu ayarını takip eder.')) ?></p>
    </div>
</section>
