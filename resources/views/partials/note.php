<?php

/**
 * Not gorunum yardimcilari.
 *
 * Kisisel notlar ve PT notlari AYRI domainlerdir; burada yalnizca ortak
 * METIN BICIMLEME yardimcilari bulunur, veri erisimi yoktur.
 */

if (!function_exists('note_preview')) {
    /**
     * Liste kartinda gosterilen kisa onizleme.
     *
     * Satir sonlari bosluga cevrilir; boylece uzun/coklu satirli not
     * listeyi bozmaz. Cikti ESCAPE EDILMIS duz metindir.
     */
    function note_preview(?string $content, int $length = 120): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $content));

        if ($text === '') {
            return '';
        }

        if (mb_strlen($text) > $length) {
            $text = rtrim(mb_substr($text, 0, $length)) . '…';
        }

        return e($text);
    }
}

if (!function_exists('note_multiline')) {
    /**
     * Coklu satirli not govdesi.
     *
     * SIRA ONEMLIDIR: once escape, sonra nl2br. Ters sirada <br> etiketleri
     * de kacisla bozulur; ham HTML ise hicbir kosulda render edilmez.
     */
    function note_multiline(?string $content): string
    {
        return nl2br(e((string) $content), false);
    }
}

if (!function_exists('note_pin_badge')) {
    function note_pin_badge($isPinned): string
    {
        return (int) $isPinned === 1
            ? '<span class="app-badge app-badge--lilac">' . e(t('Sabit')) . '</span>'
            : '';
    }
}
