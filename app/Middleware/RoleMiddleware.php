<?php

namespace App\Middleware;

use App\Core\Auth;

class RoleMiddleware
{
    public static function require(array $roles): void
    {
        Auth::requireRole($roles);
    }

    public static function admin(): void
    {
        self::require(['admin']);
    }

    public static function trainer(): void
    {
        self::require(['trainer']);
    }

    public static function member(): void
    {
        self::require(['member']);
    }

    public static function trainerOrAdmin(): void
    {
        self::require(['trainer', 'admin']);
    }

    public static function memberOrAdmin(): void
    {
        self::require(['member', 'admin']);
    }

    /**
     * Role farketmeksizin giris yapmis olmayi zorunlu kilar.
     */
    public static function authenticated(): void
    {
        Auth::requireAuth();
    }
}
