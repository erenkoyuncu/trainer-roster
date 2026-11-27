<?php

/**
 * Role-based bottom navigation tanimi.
 *
 * Navigation TAMAMEN sunucu tarafinda role gore uretilir; JavaScript ile
 * gizleme/gosterme yapilmaz. Bu yalniz gorunum katmanidir — asil yetki
 * kontrolu her zaman Controller seviyesindeki RoleMiddleware ile yapilir.
 *
 * Item tipleri:
 *   'link'   normal navigation baglantisi
 *   'action' bottom sheet acan buton (yalniz member)
 */
if (!function_exists('navigation_items')) {
    function navigation_items(?string $role): array
    {
        $menus = [
            'member' => [
                ['type' => 'link', 'label' => t('Ana Sayfa'), 'path' => '/dashboard', 'icon' => 'home'],
                ['type' => 'link', 'label' => t('Takvim'), 'path' => '/calendar', 'icon' => 'calendar'],
                ['type' => 'action', 'label' => t('Hızlı Ekle'), 'sheet' => 'quick-action-sheet', 'icon' => 'plus'],
                ['type' => 'link', 'label' => t('Kalori'), 'path' => '/nutrition', 'icon' => 'flame'],
                ['type' => 'link', 'label' => t('Profil'), 'path' => '/profile', 'icon' => 'user'],
            ],
            'trainer' => [
                ['type' => 'link', 'label' => t('Ana Sayfa'), 'path' => '/dashboard', 'icon' => 'home'],
                ['type' => 'link', 'label' => t('Takvim'), 'path' => '/calendar', 'icon' => 'calendar'],
                ['type' => 'link', 'label' => t('Üyelerim'), 'path' => '/members', 'icon' => 'users'],
                ['type' => 'link', 'label' => t('Dersler'), 'path' => '/lessons', 'icon' => 'dumbbell'],
                ['type' => 'link', 'label' => t('Profil'), 'path' => '/profile', 'icon' => 'user'],
            ],
            // Admin mobil bottom navigation gormez.
            'admin' => [],
        ];

        return $menus[$role] ?? [];
    }
}

if (!function_exists('navigation_has_quick_action')) {
    function navigation_has_quick_action(array $items): bool
    {
        foreach ($items as $item) {
            if (($item['type'] ?? 'link') === 'action') {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('navigation_is_active')) {
    /**
     * /calendar ve /calendar/2026-01 gibi alt yollari da aktif sayar.
     */
    function navigation_is_active(string $itemPath, string $currentPath): bool
    {
        $itemPath = '/' . trim($itemPath, '/');
        $currentPath = '/' . trim($currentPath, '/');

        if ($itemPath === $currentPath) {
            return true;
        }

        return $itemPath !== '/' && strpos($currentPath, $itemPath . '/') === 0;
    }
}
