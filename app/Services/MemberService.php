<?php

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Trainer'in danisan listesi ve uye detayi.
 *
 * Listeleme kriteri, OwnershipMiddleware::requireTrainerMember() ile AYNI
 * predicate'i kullanir: listede gorunen bir uyenin detayinda 403 alinmasi
 * (veya tersi) mumkun olmamalidir.
 */
class MemberService
{
    /**
     * Trainer'a atanmis aktif uyeler.
     */
    public function listForTrainer(int $trainerId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.status,
                    tm.start_date, tm.end_date, tm.status AS assignment_status,
                    mp.target_weight, mp.height
             FROM trainer_members tm
             INNER JOIN users u ON u.id = tm.member_id
             LEFT JOIN member_profiles mp ON mp.user_id = u.id
             WHERE tm.trainer_id = :trainer_id
               AND tm.status = :status
               AND u.role = :role
               AND u.status = :user_status
               AND (tm.start_date IS NULL OR date(tm.start_date) <= date(:today))
               AND (tm.end_date IS NULL OR date(tm.end_date) >= date(:today))
             ORDER BY u.first_name, u.last_name'
        );

        $stmt->execute([
            ':trainer_id' => $trainerId,
            ':status' => 'active',
            ':role' => 'member',
            ':user_status' => 'active',
            ':today' => business_today(),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Admin gorunumu: tum aktif uyeler (atanmis trainer sayisi ile birlikte).
     */
    public function listAllForAdmin(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.status,
                    NULL AS start_date, NULL AS end_date, NULL AS assignment_status,
                    mp.target_weight, mp.height,
                    (SELECT COUNT(*) FROM trainer_members tm
                      WHERE tm.member_id = u.id AND tm.status = :status) AS trainer_count
             FROM users u
             LEFT JOIN member_profiles mp ON mp.user_id = u.id
             WHERE u.role = :role AND u.status = :user_status
             ORDER BY u.first_name, u.last_name'
        );

        $stmt->execute([
            ':status' => 'active',
            ':role' => 'member',
            ':user_status' => 'active',
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Uye detayi. Yetki kontrolu CAGIRAN tarafta (Controller + OwnershipMiddleware)
     * yapilir; bu metot yalniz veriyi doner.
     */
    public function detail(int $memberId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.gender,
                    u.birth_date, u.status, u.created_at,
                    mp.height, mp.target_weight, mp.activity_level, mp.daily_calorie_target
             FROM users u
             LEFT JOIN member_profiles mp ON mp.user_id = u.id
             WHERE u.id = :id AND u.role = :role
             LIMIT 1'
        );

        $stmt->execute([':id' => $memberId, ':role' => 'member']);

        $member = $stmt->fetch(PDO::FETCH_ASSOC);

        return $member ?: null;
    }

    /**
     * Uye bu trainer'a AKTIF olarak atanmis mi?
     *
     * listForTrainer() ve OwnershipMiddleware::requireTrainerMember() ile ayni
     * predicate'i kullanir (aktif atama + Europe/Istanbul is gunu penceresi).
     * Ozel ders katilimci kurali (LessonService) bu metodu kullanir.
     */
    public function isAssignedTo(int $trainerId, int $memberId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT tm.id
             FROM trainer_members tm
             INNER JOIN users u ON u.id = tm.member_id
             WHERE tm.trainer_id = :trainer_id
               AND tm.member_id = :member_id
               AND tm.status = :status
               AND u.role = :role
               AND u.status = :user_status
               AND (tm.start_date IS NULL OR date(tm.start_date) <= date(:today))
               AND (tm.end_date IS NULL OR date(tm.end_date) >= date(:today))
             LIMIT 1'
        );

        $stmt->execute([
            ':trainer_id' => $trainerId,
            ':member_id' => $memberId,
            ':status' => 'active',
            ':role' => 'member',
            ':user_status' => 'active',
            ':today' => business_today(),
        ]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Belirli bir trainer ile uye arasindaki atama kaydi (detay ekraninda gosterilir).
     */
    public function assignmentFor(int $trainerId, int $memberId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT start_date, end_date, status, notes
             FROM trainer_members
             WHERE trainer_id = :trainer_id AND member_id = :member_id
             LIMIT 1'
        );

        $stmt->execute([':trainer_id' => $trainerId, ':member_id' => $memberId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
