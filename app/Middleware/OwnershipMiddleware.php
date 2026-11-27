<?php

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Database;
use PDO;

class OwnershipMiddleware
{
    public static function requireSelf(int $userId): void
    {
        $current = self::currentUser();

        if ($current['role'] === 'admin') {
            return;
        }

        if ((int) $current['id'] !== $userId) {
            Auth::forbidden();
        }
    }

    public static function requireTrainerMember(int $memberId): void
    {
        $current = self::currentUser();

        if ($current['role'] === 'admin') {
            return;
        }

        if ($current['role'] !== 'trainer') {
            Auth::forbidden();
        }

        // start_date / end_date business date (YYYY-MM-DD) kolonlaridir.
        // SQLite date('now') UTC dondugu icin uygulama timezone'undaki gun
        // PHP tarafinda hesaplanip parametre olarak gonderilir.
        $today = business_today();

        $stmt = Database::connection()->prepare(
            'SELECT id
             FROM trainer_members
             WHERE trainer_id = :trainer_id
               AND member_id = :member_id
               AND status = :status
               AND (start_date IS NULL OR date(start_date) <= date(:today))
               AND (end_date IS NULL OR date(end_date) >= date(:today))
             LIMIT 1'
        );

        $stmt->execute([
            ':trainer_id' => (int) $current['id'],
            ':member_id' => $memberId,
            ':status' => 'active',
            ':today' => $today,
        ]);

        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            Auth::forbidden();
        }
    }

    /**
     * Giris yapilmamissa akis Auth::requireAuth() icinde kesilir.
     */
    private static function currentUser(): array
    {
        Auth::requireAuth();

        $current = Auth::user();

        if (!$current) {
            Auth::forbidden();
        }

        return $current;
    }
}
