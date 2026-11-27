<?php

/**
 * Inline SVG ikon seti.
 *
 * Tek tutarli sistem: 24x24 viewBox, 1.7 stroke, YUVARLAK uc ve birlesim.
 * Yumusak UI ile uyumlu; keskin/endustriyel karakter yoktur.
 * CDN veya icon library bagimliligi yoktur.
 *
 * Dekoratif ikonlar aria-hidden="true" ve focusable="false" tasir; anlam
 * her zaman ikonun yanindaki metinde bulunur.
 */
if (!function_exists('svg_icon')) {
    function svg_icon(string $name, int $size = 22): string
    {
        $paths = [
            'home' => '<path d="M4 10.5 12 4l8 6.5"/><path d="M6 9.8V19a1.5 1.5 0 0 0 1.5 1.5H10v-5a2 2 0 0 1 4 0v5h2.5A1.5 1.5 0 0 0 18 19V9.8"/>',
            'calendar' => '<rect x="3.5" y="5.5" width="17" height="15" rx="4"/><path d="M8 3.5v4M16 3.5v4M3.5 10.5h17"/>',
            'flame' => '<path d="M12 3.5c.4 2.2 1.7 3.3 2.9 4.4C16.4 9.2 17.5 10.8 17.5 13a5.5 5.5 0 0 1-11 0c0-1.7.7-3 1.6-4 .2 1 .7 1.7 1.4 2.1.3-3.4 1.3-5.7 2.5-7.6Z"/>',
            'user' => '<circle cx="12" cy="8.5" r="3.8"/><path d="M5 20a7 7 0 0 1 14 0"/>',
            'users' => '<circle cx="9.5" cy="8.5" r="3.4"/><path d="M3.5 19.5a6 6 0 0 1 12 0"/><path d="M16.5 5.6a3.4 3.4 0 0 1 0 5.8M17.5 14.4a6 6 0 0 1 3 5.1"/>',
            'dumbbell' => '<rect x="2.8" y="9.5" width="3.4" height="5" rx="1.6"/><rect x="17.8" y="9.5" width="3.4" height="5" rx="1.6"/><rect x="6.2" y="7.8" width="3.2" height="8.4" rx="1.6"/><rect x="14.6" y="7.8" width="3.2" height="8.4" rx="1.6"/><path d="M9.4 12h5.2"/>',
            'plus' => '<path d="M12 6.5v11M6.5 12h11"/>',
            'bell' => '<path d="M6.5 10a5.5 5.5 0 0 1 11 0c0 3.4 1.2 4.8 1.2 4.8H5.3S6.5 13.4 6.5 10Z"/><path d="M10.2 18.2a2 2 0 0 0 3.6 0"/>',
            'chevron-left' => '<path d="M14.5 6.5 9 12l5.5 5.5"/>',
            'chevron-right' => '<path d="M9.5 6.5 15 12l-5.5 5.5"/>',
            'ruler' => '<rect x="2.8" y="8.5" width="18.4" height="7" rx="2.6"/><path d="M7 8.5v2.6M11 8.5v3.6M15 8.5v2.6M19 8.5v3.6"/>',
            'note' => '<path d="M6.5 3.5h7L19 9v11a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 20V5a1.5 1.5 0 0 1 1.5-1.5Z"/><path d="M13 3.6V9h5.4M8.6 13.5h6.8M8.6 17h4.4"/>',
            'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 1.8"/>',
            'scale' => '<path d="M4.5 20.5h15"/><path d="M12 4.5v16"/><path d="M4.5 20.5 8.5 10h7l4 10.5"/>',
            'mail' => '<rect x="3" y="5.5" width="18" height="13" rx="3.4"/><path d="m4.5 8.5 6.6 4.4a1.6 1.6 0 0 0 1.8 0l6.6-4.4"/>',
            'phone' => '<path d="M7.6 3.8h2.6l1.1 4.2-2 1.4a11.4 11.4 0 0 0 5.3 5.3l1.4-2 4.2 1.1v2.6a2.8 2.8 0 0 1-2.8 2.8C10.4 19.2 4.8 13.6 4.8 6.6a2.8 2.8 0 0 1 2.8-2.8Z"/>',
            'gender' => '<circle cx="10" cy="14" r="4.6"/><path d="M13.4 10.6 19 5M14.6 4.6H19v4.4"/>',
            'birth' => '<rect x="4.5" y="10" width="15" height="10.5" rx="3"/><path d="M7.5 10V8a1.5 1.5 0 0 1 1.5-1.5h6A1.5 1.5 0 0 1 16.5 8v2M12 6.5V4M4.5 14.5h15"/>',
            'edit' => '<path d="M4.5 19.5h3.2L18.4 8.8a2.2 2.2 0 0 0-3.2-3.2L4.5 16.3v3.2Z"/><path d="m14.2 6.6 3.2 3.2"/>',
            'lock' => '<rect x="4.8" y="10.2" width="14.4" height="10.3" rx="3"/><path d="M8.4 10.2V7.8a3.6 3.6 0 0 1 7.2 0v2.4M12 14.4v2.2"/>',
            'logout' => '<path d="M10.5 4.5H6.8A2.3 2.3 0 0 0 4.5 6.8v10.4a2.3 2.3 0 0 0 2.3 2.3h3.7"/><path d="m15 8.5 3.5 3.5-3.5 3.5M18 12H9.5"/>',
            'chart' => '<path d="M5 19.5V13M12 19.5V6M19 19.5v-4.5"/><path d="M3.5 19.5h17"/>',
            'activity' => '<path d="M3.5 12.5h3.8l2.3-6 4.2 11 2.2-5h4.5"/>',
            'kettlebell' => '<path d="M9.4 7.6a2.6 2.6 0 0 1 5.2 0"/><path d="M8.4 9.5h7.2"/><path d="M8 10.4c-2 1.8-3 3.9-3 6.4a3 3 0 0 0 3 3h8a3 3 0 0 0 3-3c0-2.5-1-4.6-3-6.4"/>',
            'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 3.4v1.8M12 18.8v1.8M5.9 5.9l1.3 1.3M16.8 16.8l1.3 1.3M3.4 12h1.8M18.8 12h1.8M5.9 18.1l1.3-1.3M16.8 7.2l1.3-1.3"/>',
            'moon' => '<path d="M19.6 14.8A8.2 8.2 0 0 1 9.2 4.4a8.6 8.6 0 1 0 10.4 10.4Z"/>',
            'device' => '<rect x="6.5" y="2.8" width="11" height="18.4" rx="3"/><path d="M10.5 18.4h3"/>',
            'palette' => '<path d="M12 3.5a8.5 8.5 0 0 0 0 17c1.2 0 1.9-.8 1.9-1.7 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-.9.8-1.6 1.7-1.6h1.3a4.6 4.6 0 0 0 4.6-4.6c0-3.7-3.8-6.7-8.5-6.7Z"/><circle cx="8.2" cy="10.5" r="1"/><circle cx="12" cy="8" r="1"/><circle cx="15.6" cy="10.2" r="1"/>',
            'spark' => '<path d="M12 3.8c.6 3.3 1.6 4.3 4.9 4.9-3.3.6-4.3 1.6-4.9 4.9-.6-3.3-1.6-4.3-4.9-4.9 3.3-.6 4.3-1.6 4.9-4.9Z"/><path d="M17.6 15.2c.3 1.6.8 2.1 2.4 2.4-1.6.3-2.1.8-2.4 2.4-.3-1.6-.8-2.1-2.4-2.4 1.6-.3 2.1-.8 2.4-2.4Z"/>',
            'check' => '<path d="m5.5 12.5 4 4 9-9"/>',
            'close' => '<path d="m6.5 6.5 11 11M17.5 6.5l-11 11"/>',
            'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>',
            'pin' => '<path d="M9 3.8h6l-.8 5.4 3.1 2.6a1 1 0 0 1-.6 1.7H13v6.7l-1 1.5-1-1.5v-6.7H7.3a1 1 0 0 1-.6-1.7l3.1-2.6L9 3.8Z"/>',
            'wallet' => '<rect x="3.5" y="6" width="17" height="13" rx="3.4"/><path d="M3.5 10h17M16.5 14.5h1.6"/>',
            'droplet' => '<path d="M12 4c2.6 3 5.2 5.6 5.2 8.6a5.2 5.2 0 0 1-10.4 0C6.8 9.6 9.4 7 12 4Z"/>',
        ];

        $path = $paths[$name] ?? $paths['activity'];

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 24 24"'
            . ' fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"'
            . ' stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
            $size,
            $path
        );
    }
}
