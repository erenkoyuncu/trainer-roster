<?php

/**
 * Tema onyukleyici.
 *
 * Iki bagimsiz eksen vardir:
 *   APPEARANCE   system | light | dark   -> html[data-theme="light"|"dark"]
 *   COLOR THEME  8 preset               -> html[data-color-theme="<slug>"]
 *
 * Bu script RENDER-BLOCKING olarak <head> icinde calisir: attribute'lar ilk
 * boyamadan once yazilir, boylece tema atlamasi (flash) olusmaz.
 *
 * Zemin renkleri browser chrome'unu (meta theme-color) ilk karede dogru
 * boyayabilmek icin burada tutulur; kaynagi resources/css/app.css preset
 * bloklarindaki --app-bg degerleridir.
 */
?>
<script>
    (function () {
        var BG = <?= json_encode(theme_backgrounds(), JSON_UNESCAPED_SLASHES) ?>;
        var DEFAULT_THEME = <?= json_encode(theme_default()) ?>;

        var appearance = 'system';
        var color = DEFAULT_THEME;

        try {
            var a = localStorage.getItem('gym-appearance');
            if (a === 'light' || a === 'dark' || a === 'system') { appearance = a; }

            var c = localStorage.getItem('gym-color-theme');
            if (c && Object.prototype.hasOwnProperty.call(BG, c)) { color = c; }
        } catch (error) {
            /* Storage kapaliysa varsayilanlarla devam edilir. */
        }

        var mode = appearance;
        if (mode === 'system') {
            mode = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
                ? 'dark'
                : 'light';
        }

        var root = document.documentElement;
        root.setAttribute('data-theme', mode);
        root.setAttribute('data-color-theme', color);
        root.setAttribute('data-appearance', appearance);
        root.style.colorScheme = mode;

        var meta = document.querySelector('meta[data-theme-color]');
        if (meta && BG[color]) { meta.setAttribute('content', BG[color][mode]); }
    }());
</script>
