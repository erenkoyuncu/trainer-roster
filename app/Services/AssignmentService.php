<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Trainer -> member atama is kurallari.
 *
 * Client'tan gelen trainer_id / member_id degerlerine guvenilmez;
 * her ikisinin de rolu database'den dogrulanir.
 */
class AssignmentService
{
    /** @var array<string,string> */
    private $errors = [];

    /** @var bool Duplicate iliski guncellendiyse true. */
    private $updatedExisting = false;

    public function errors(): array
    {
        return $this->errors;
    }

    public function updatedExisting(): bool
    {
        return $this->updatedExisting;
    }

    /**
     * Admin atama listesi.
     */
    public function all(int $limit = 200): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tm.id, tm.trainer_id, tm.member_id, tm.start_date, tm.end_date,
                    tm.status, tm.notes,
                    t.first_name AS trainer_first_name, t.last_name AS trainer_last_name,
                    m.first_name AS member_first_name, m.last_name AS member_last_name,
                    m.email AS member_email
             FROM trainer_members tm
             INNER JOIN users t ON t.id = tm.trainer_id
             INNER JOIN users m ON m.id = tm.member_id
             ORDER BY tm.status ASC, t.first_name, m.first_name
             LIMIT :limit'
        );

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM trainer_members WHERE id = :id LIMIT 1'
        );

        $stmt->execute([':id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Atama olusturur; iliski zaten varsa INSERT denemek yerine gunceller.
     * Boylece UNIQUE(trainer_id, member_id) ihlali kullaniciya SQL hatasi olarak yansimaz.
     */
    public function assign(array $input): bool
    {
        $this->errors = [];
        $this->updatedExisting = false;

        $trainerId = (int) ($input['trainer_id'] ?? 0);
        $memberId = (int) ($input['member_id'] ?? 0);

        if (!$this->userHasRole($trainerId, 'trainer')) {
            $this->errors['trainer_id'] = t('Geçerli bir eğitmen seçiniz.');
        }

        if (!$this->userHasRole($memberId, 'member')) {
            $this->errors['member_id'] = t('Geçerli bir üye seçiniz.');
        }

        if ($trainerId === $memberId && $trainerId !== 0) {
            $this->errors['member_id'] = t('Bir kullanıcı kendisine atanamaz.');
        }

        $startDate = $this->normalizeDate($input['start_date'] ?? null, 'start_date', t('Başlangıç tarihi'));
        $endDate = $this->normalizeDate($input['end_date'] ?? null, 'end_date', t('Bitiş tarihi'));

        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            $this->errors['end_date'] = t('Bitiş tarihi başlangıç tarihinden önce olamaz.');
        }

        $status = (string) ($input['status'] ?? 'active');
        if (!in_array($status, ['active', 'passive'], true)) {
            $this->errors['status'] = t('Geçersiz durum.');
        }

        if ($this->errors !== []) {
            return false;
        }

        $notes = trim((string) ($input['notes'] ?? ''));
        $notes = $notes === '' ? null : $notes;

        try {
            $existing = $this->findRelation($trainerId, $memberId);

            if ($existing) {
                $stmt = Database::connection()->prepare(
                    'UPDATE trainer_members
                     SET start_date = :start_date, end_date = :end_date,
                         status = :status, notes = :notes, updated_at = :updated_at
                     WHERE id = :id'
                );

                $stmt->execute([
                    ':start_date' => $startDate,
                    ':end_date' => $endDate,
                    ':status' => $status,
                    ':notes' => $notes,
                    ':updated_at' => utc_now(),
                    ':id' => (int) $existing['id'],
                ]);

                $this->updatedExisting = true;

                return true;
            }

            $stmt = Database::connection()->prepare(
                'INSERT INTO trainer_members (trainer_id, member_id, start_date, end_date, status, notes, updated_at)
                 VALUES (:trainer_id, :member_id, :start_date, :end_date, :status, :notes, :updated_at)'
            );

            $stmt->execute([
                ':trainer_id' => $trainerId,
                ':member_id' => $memberId,
                ':start_date' => $startDate,
                ':end_date' => $endDate,
                ':status' => $status,
                ':notes' => $notes,
                ':updated_at' => utc_now(),
            ]);

            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Atama kaydedilemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Atamayi aktif/pasif yapar. Hard delete kullanilmaz.
     */
    public function setStatus(int $assignmentId, string $status): bool
    {
        if (!in_array($status, ['active', 'passive'], true)) {
            $this->errors['status'] = t('Geçersiz durum.');

            return false;
        }

        if (!$this->find($assignmentId)) {
            $this->errors['general'] = t('Atama bulunamadı.');

            return false;
        }

        $stmt = Database::connection()->prepare(
            'UPDATE trainer_members SET status = :status, updated_at = :updated_at WHERE id = :id'
        );

        $stmt->execute([
            ':status' => $status,
            ':updated_at' => utc_now(),
            ':id' => $assignmentId,
        ]);

        return true;
    }

    /* ------------------------------------------------------------------ */

    private function findRelation(int $trainerId, int $memberId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM trainer_members
             WHERE trainer_id = :trainer_id AND member_id = :member_id
             LIMIT 1'
        );

        $stmt->execute([':trainer_id' => $trainerId, ':member_id' => $memberId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Rol dogrulamasi her zaman database uzerinden yapilir.
     */
    private function userHasRole(int $userId, string $role): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $stmt = Database::connection()->prepare(
            'SELECT id FROM users WHERE id = :id AND role = :role AND status = :status LIMIT 1'
        );

        $stmt->execute([':id' => $userId, ':role' => $role, ':status' => 'active']);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Business date (YYYY-MM-DD) dogrulamasi. UTC timestamp gibi ele alinmaz.
     */
    private function normalizeDate($value, string $field, string $label): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            $this->errors[$field] = $label . t(' geçerli bir tarih olmalıdır (YYYY-AA-GG).');

            return null;
        }

        return $value;
    }
}
