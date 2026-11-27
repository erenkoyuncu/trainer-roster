<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Ders ve katilimci is kurallari.
 *
 * Zaman standardi (Phase 2.1): start_at / end_at database'de UTC saklanir.
 * Formdan gelen Europe/Istanbul degeri local_to_utc() ile cevrilir,
 * ekrana local_datetime() / utc_to_input() ile basilir.
 *
 * Dersler calendar_events tablosuna KOPYALANMAZ; takvim ekrani ileride
 * buradaki sorgulari kullanarak birlestirme yapacaktir.
 */
class LessonService
{
    public const TYPES = ['group', 'private'];
    public const STATUSES = ['active', 'cancelled', 'completed'];
    public const PARTICIPANT_STATUSES = ['reserved', 'attended', 'cancelled', 'absent'];

    /**
     * Kapasite slotu tuketen katilimci statusleri.
     * 'cancelled' slot tuketmez; iptal eden katilimci yeni yer acar.
     */
    public const SLOT_STATUSES = ['reserved', 'attended', 'absent'];

    private const TITLE_MAX = 120;

    /** @var array<string,string> */
    private $errors = [];

    /** @var array|null Son katilim degisiminde olusan kredi hareketi (UI geri bildirimi). */
    private $lastCreditMovement;

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        $first = reset($this->errors);

        return $first === false ? null : $first;
    }

    /**
     * @return array|null ['delta' => int, 'remaining' => int]
     */
    public function lastCreditMovement(): ?array
    {
        return $this->lastCreditMovement;
    }

    /* ================================================================== */
    /* Okuma                                                               */
    /* ================================================================== */

    /**
     * Tek ders + trainer bilgisi + dolu slot sayisi.
     */
    public function find(int $lessonId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*,
                    t.first_name AS trainer_first_name,
                    t.last_name AS trainer_last_name,
                    (SELECT COUNT(*) FROM lesson_members lm
                      WHERE lm.lesson_id = l.id AND lm.status IN (' . $this->slotPlaceholders() . ')) AS taken
             FROM lessons l
             INNER JOIN users t ON t.id = l.trainer_id
             WHERE l.id = :id
             LIMIT 1'
        );

        $stmt->execute($this->slotParams([':id' => $lessonId]));

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Admin ders listesi (filtrelenebilir, kontrollu LIMIT).
     */
    public function search(array $filters = [], int $limit = 200): array
    {
        $sql = $this->listSelect() . ' WHERE 1 = 1';
        $params = [];

        $trainerId = (int) ($filters['trainer_id'] ?? 0);
        if ($trainerId > 0) {
            $sql .= ' AND l.trainer_id = :trainer_id';
            $params[':trainer_id'] = $trainerId;
        }

        $type = (string) ($filters['lesson_type'] ?? '');
        if (in_array($type, self::TYPES, true)) {
            $sql .= ' AND l.lesson_type = :lesson_type';
            $params[':lesson_type'] = $type;
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, self::STATUSES, true)) {
            $sql .= ' AND l.status = :status';
            $params[':status'] = $status;
        }

        // Filtre business date olarak gelir; Europe/Istanbul gun sinirlari UTC'ye cevrilir.
        $date = (string) ($filters['date'] ?? '');
        $dayStart = $date === '' ? null : local_to_utc($date . 'T00:00');

        if ($dayStart !== null) {
            $sql .= ' AND l.start_at >= :day_start AND l.start_at < :day_end';
            $params[':day_start'] = $dayStart;
            $params[':day_end'] = $this->addDay($dayStart);
        }

        $sql .= ' ORDER BY datetime(l.start_at) DESC LIMIT :limit';

        $stmt = Database::connection()->prepare($sql);

        foreach ($this->slotParams($params) as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Trainer'in dersleri, "bugun / yaklasan / gecmis" segmentleri halinde.
     */
    public function segmentsForTrainer(int $trainerId): array
    {
        return $this->segments(' AND l.trainer_id = :owner', [':owner' => $trainerId]);
    }

    /**
     * Uyenin katildigi dersler (lesson_members uzerinden), ayni segmentlerle.
     * Uye kimligi HER ZAMAN Auth::id()'den gelir; client'tan alinmaz.
     */
    public function segmentsForMember(int $memberId): array
    {
        $select = 'SELECT l.id, l.title, l.lesson_type, l.start_at, l.end_at, l.capacity, l.status,
                          t.first_name AS trainer_first_name, t.last_name AS trainer_last_name,
                          lm.status AS participant_status,
                          (SELECT COUNT(*) FROM lesson_members lm2
                            WHERE lm2.lesson_id = l.id AND lm2.status IN (' . $this->slotPlaceholders() . ')) AS taken
                   FROM lesson_members lm
                   INNER JOIN lessons l ON l.id = lm.lesson_id
                   INNER JOIN users t ON t.id = l.trainer_id';

        return $this->segments(' AND lm.member_id = :owner', [':owner' => $memberId], $select);
    }

    /**
     * Uyenin bugunku dersi (dashboard "Bugünkü Ders" karti).
     */
    public function todayForMember(int $memberId): ?array
    {
        $segments = $this->segmentsForMember($memberId);

        foreach ($segments['today'] as $lesson) {
            if ($lesson['status'] !== 'cancelled' && $lesson['participant_status'] !== 'cancelled') {
                return $lesson;
            }
        }

        return $segments['today'][0] ?? null;
    }

    /**
     * Trainer'in bugunku dersleri (dashboard).
     */
    public function todayForTrainer(int $trainerId): array
    {
        $segments = $this->segmentsForTrainer($trainerId);

        return $segments['today'];
    }

    /**
     * Trainer'in yaklasan GRUP dersleri (dashboard).
     */
    public function upcomingGroupForTrainer(int $trainerId, int $limit = 5): array
    {
        $segments = $this->segmentsForTrainer($trainerId);

        $group = array_filter($segments['upcoming'], function ($lesson) {
            return $lesson['lesson_type'] === 'group' && $lesson['status'] === 'active';
        });

        return array_slice(array_values($group), 0, $limit);
    }

    /**
     * Takvim icin tarih araligindaki dersler (uyenin katildigi).
     *
     * CalendarService bu metodu kullanir; calendar'a ozel SQL bu servise
     * sizmaz. Karsilastirma index'i bozmamak icin date() sarmalayicisi
     * olmadan dogrudan start_at uzerinde yapilir.
     *
     * @param string $startUtc UTC 'Y-m-d H:i:s' (dahil)
     * @param string $endUtc   UTC 'Y-m-d H:i:s' (haric)
     */
    public function lessonsForMemberRange(int $memberId, string $startUtc, string $endUtc): array
    {
        $sql = 'SELECT l.id, l.title, l.lesson_type, l.start_at, l.end_at, l.capacity, l.status,
                       t.first_name AS trainer_first_name, t.last_name AS trainer_last_name,
                       lm.status AS participant_status
                FROM lesson_members lm
                INNER JOIN lessons l ON l.id = lm.lesson_id
                INNER JOIN users t ON t.id = l.trainer_id
                WHERE lm.member_id = :owner
                  AND l.start_at >= :start_at
                  AND l.start_at < :end_at
                ORDER BY l.start_at ASC, l.id ASC';

        return $this->rangeQuery($sql, $memberId, $startUtc, $endUtc);
    }

    /**
     * Takvim icin tarih araligindaki dersler (egitmenin verdigi).
     */
    public function lessonsForTrainerRange(int $trainerId, string $startUtc, string $endUtc): array
    {
        $sql = 'SELECT l.id, l.title, l.lesson_type, l.start_at, l.end_at, l.capacity, l.status,
                       t.first_name AS trainer_first_name, t.last_name AS trainer_last_name,
                       NULL AS participant_status,
                       (SELECT COUNT(*) FROM lesson_members lm
                         WHERE lm.lesson_id = l.id AND lm.status IN (' . $this->slotPlaceholders() . ')) AS taken
                FROM lessons l
                INNER JOIN users t ON t.id = l.trainer_id
                WHERE l.trainer_id = :owner
                  AND l.start_at >= :start_at
                  AND l.start_at < :end_at
                ORDER BY l.start_at ASC, l.id ASC';

        return $this->rangeQuery($sql, $trainerId, $startUtc, $endUtc);
    }

    private function rangeQuery(string $sql, int $ownerId, string $startUtc, string $endUtc): array
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($this->usedParams($sql, $this->slotParams([
            ':owner' => $ownerId,
            ':start_at' => $startUtc,
            ':end_at' => $endUtc,
        ])));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Trainer haftalik programi: gune gore gruplanmis dersler.
     *
     * Hafta PAZARTESI baslar. Gun sinirlari Europe/Istanbul business date
     * uzerinden hesaplanip UTC'ye cevrilir.
     *
     * @param string $mondayDate Haftanin pazartesi gunu (YYYY-MM-DD)
     * @return array ['YYYY-MM-DD' => [lesson, ...]] — 7 gunun tamami, bos gunler dahil
     */
    public function weekForTrainer(int $trainerId, string $mondayDate): array
    {
        $sunday = (new \DateTimeImmutable($mondayDate))->modify('+6 days')->format('Y-m-d');

        $startUtc = (string) local_to_utc($mondayDate . 'T00:00');
        $endUtc = $this->addDay((string) local_to_utc($sunday . 'T00:00'));

        $sql = 'SELECT l.id, l.title, l.lesson_type, l.start_at, l.end_at, l.capacity, l.status,
                       (SELECT COUNT(*) FROM lesson_members lm
                         WHERE lm.lesson_id = l.id AND lm.status IN (' . $this->slotPlaceholders() . ')) AS taken,
                       (SELECT COUNT(*) FROM lesson_members lm3
                         WHERE lm3.lesson_id = l.id AND lm3.status = :reserved) AS pending,
                       (SELECT u.first_name || :space || u.last_name
                          FROM lesson_members lm2
                          INNER JOIN users u ON u.id = lm2.member_id
                         WHERE lm2.lesson_id = l.id AND lm2.status <> :cancelled
                         ORDER BY lm2.id ASC LIMIT 1) AS first_member
                FROM lessons l
                WHERE l.trainer_id = :trainer_id
                  AND l.start_at >= :start_at
                  AND l.start_at < :end_at
                ORDER BY l.start_at ASC, l.id ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($this->slotParams([
            ':trainer_id' => $trainerId,
            ':start_at' => $startUtc,
            ':end_at' => $endUtc,
            ':reserved' => 'reserved',
            ':cancelled' => 'cancelled',
            ':space' => ' ',
        ]));

        // 7 gunun tamami hazirlanir; bos gunler de gorunur.
        $week = [];
        $cursor = new \DateTimeImmutable($mondayDate);

        for ($i = 0; $i < 7; $i++) {
            $week[$cursor->format('Y-m-d')] = [];
            $cursor = $cursor->modify('+1 day');
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $lesson) {
            $day = local_datetime($lesson['start_at'], 'Y-m-d');

            if (isset($week[$day])) {
                $week[$day][] = $lesson;
            }
        }

        return $week;
    }

    /**
     * Yoklamasi bekleyen dersler: bitis saati gecmis ama hala 'reserved'
     * katilimcisi olan AKTIF dersler. Otomatik absent YAPILMAZ.
     */
    public function pendingAttendanceForTrainer(int $trainerId, int $limit = 5): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.id, l.title, l.start_at, l.end_at, l.lesson_type,
                    COUNT(lm.id) AS pending
             FROM lessons l
             INNER JOIN lesson_members lm ON lm.lesson_id = l.id AND lm.status = :reserved
             WHERE l.trainer_id = :trainer_id
               AND l.status = :active
               AND l.end_at < :now
             GROUP BY l.id
             ORDER BY l.start_at DESC
             LIMIT :limit'
        );

        $stmt->bindValue(':trainer_id', $trainerId, PDO::PARAM_INT);
        $stmt->bindValue(':reserved', 'reserved');
        $stmt->bindValue(':active', 'active');
        $stmt->bindValue(':now', utc_now());
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ders bazli yoklama sayaci: Geldi / Gelmedi / Bekliyor.
     */
    public function attendanceSummary(int $lessonId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT status, COUNT(*) AS total FROM lesson_members
             WHERE lesson_id = :lesson_id GROUP BY status'
        );

        $stmt->execute([':lesson_id' => $lessonId]);

        $summary = ['attended' => 0, 'absent' => 0, 'reserved' => 0, 'cancelled' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (array_key_exists($row['status'], $summary)) {
                $summary[$row['status']] = (int) $row['total'];
            }
        }

        return $summary;
    }

    /* ================================================================== */
    /* Cakisma kontrolu                                                    */
    /* ================================================================== */

    /**
     * Zaman araligi cakismasi standardi:
     *   existing.start_at < new.end_at AND existing.end_at > new.start_at
     *
     * Yani sinirda bitisen dersler cakismaz (18:00-19:00 ile 19:00-20:00 OK).
     * IPTAL EDILMIS dersler cakisma sayilmaz.
     *
     * @return array|null Cakisan ders, yoksa null
     */
    public function trainerConflict(int $trainerId, string $startUtc, string $endUtc, ?int $exceptLessonId = null): ?array
    {
        $sql = 'SELECT id, title, start_at, end_at, lesson_type
                FROM lessons
                WHERE trainer_id = :trainer_id
                  AND status <> :cancelled
                  AND start_at < :end_at
                  AND end_at > :start_at';
        $params = [
            ':trainer_id' => $trainerId,
            ':cancelled' => 'cancelled',
            ':start_at' => $startUtc,
            ':end_at' => $endUtc,
        ];

        if ($exceptLessonId !== null) {
            $sql .= ' AND id <> :except_id';
            $params[':except_id'] = $exceptLessonId;
        }

        $stmt = Database::connection()->prepare($sql . ' ORDER BY start_at ASC LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Uyenin ayni saatte baska bir derse katilimi var mi?
     *
     * IPTAL EDILMIS ders ve IPTAL EDILMIS katilim (cancelled) sayilmaz;
     * reserved / attended / absent aktif program iliskisi kabul edilir.
     * Bu kontrol dersin egitmeninden bagimsizdir — baska egitmenin grup
     * dersine kayitli uye ayni saate ozel ders alamaz.
     *
     * @return array|null Cakisan ders, yoksa null
     */
    public function memberConflict(int $memberId, string $startUtc, string $endUtc, ?int $exceptLessonId = null): ?array
    {
        $sql = 'SELECT l.id, l.title, l.start_at, l.end_at, l.lesson_type
                FROM lesson_members lm
                INNER JOIN lessons l ON l.id = lm.lesson_id
                WHERE lm.member_id = :member_id
                  AND lm.status <> :participant_cancelled
                  AND l.status <> :lesson_cancelled
                  AND l.start_at < :end_at
                  AND l.end_at > :start_at';
        $params = [
            ':member_id' => $memberId,
            ':participant_cancelled' => 'cancelled',
            ':lesson_cancelled' => 'cancelled',
            ':start_at' => $startUtc,
            ':end_at' => $endUtc,
        ];

        if ($exceptLessonId !== null) {
            $sql .= ' AND l.id <> :except_id';
            $params[':except_id'] = $exceptLessonId;
        }

        $stmt = Database::connection()->prepare($sql . ' ORDER BY l.start_at ASC LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Cakisma mesaji — ham SQL/exception degil, okunabilir aciklama.
     */
    public function conflictMessage(string $subject, array $lesson): string
    {
        return sprintf(
            t('%s bu saat aralığında başka bir dersi bulunuyor: %s (%s).'),
            $subject,
            $lesson['title'],
            lesson_time_range($lesson)
        );
    }

    /* ================================================================== */

    /**
     * Uyenin ders katilim gecmisi (en yeni ustte).
     *
     * Her satirda o katilima ait NET kredi hareketi de doner:
     * -1 dusuldu, 0 hareket yok/iade edildi.
     */
    /**
     * Uyenin katilim gecmisi.
     *
     * $startUtc/$endUtc verilirse DERS TARIHINE gore filtrelenir (bitis
     * HARIC). Raporlama katmani bu sorguyu kopyalamak yerine yeniden
     * kullanir; date() wrapper kullanilmadigi icin index calismaya devam eder.
     */
    public function participationHistory(
        int $memberId,
        int $limit = 20,
        ?string $startUtc = null,
        ?string $endUtc = null
    ): array {
        $range = '';

        if ($startUtc !== null && $endUtc !== null) {
            $range = ' AND l.start_at >= :start_utc AND l.start_at < :end_utc';
        }

        $stmt = Database::connection()->prepare(
            'SELECT lm.id AS lesson_member_id, lm.status AS participant_status,
                    l.id, l.title, l.lesson_type, l.start_at, l.end_at, l.status AS lesson_status,
                    t.first_name AS trainer_first_name, t.last_name AS trainer_last_name,
                    COALESCE((SELECT SUM(ct.amount) FROM credit_transactions ct
                              WHERE ct.lesson_member_id = lm.id
                                AND ct.transaction_type IN (:charge, :revert)), 0) AS credit_delta
             FROM lesson_members lm
             INNER JOIN lessons l ON l.id = lm.lesson_id
             INNER JOIN users t ON t.id = l.trainer_id
             WHERE lm.member_id = :member_id' . $range . '
             ORDER BY l.start_at DESC, l.id DESC
             LIMIT :limit'
        );

        $stmt->bindValue(':member_id', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':charge', 'lesson_attended');
        $stmt->bindValue(':revert', 'attendance_reverted');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

        if ($range !== '') {
            $stmt->bindValue(':start_utc', $startUtc);
            $stmt->bindValue(':end_utc', $endUtc);
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Basit katilim istatistikleri. Karmasik analytics YOKTUR.
     */
    public function participationStats(int $memberId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT status, COUNT(*) AS total
             FROM lesson_members
             WHERE member_id = :member_id
             GROUP BY status'
        );

        $stmt->execute([':member_id' => $memberId]);

        $stats = ['attended' => 0, 'absent' => 0, 'cancelled' => 0, 'reserved' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (array_key_exists($row['status'], $stats)) {
                $stats[$row['status']] = (int) $row['total'];
            }
        }

        return $stats;
    }

    /**
     * Ders katilimcilari.
     */
    public function participants(int $lessonId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT lm.member_id, lm.status, lm.joined_at,
                    u.first_name, u.last_name, u.email, u.phone
             FROM lesson_members lm
             INNER JOIN users u ON u.id = lm.member_id
             WHERE lm.lesson_id = :lesson_id
             ORDER BY u.first_name, u.last_name'
        );

        $stmt->execute([':lesson_id' => $lessonId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Uye bu derse kayitli mi (detay erisimi icin).
     */
    public function memberParticipates(int $lessonId, int $memberId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM lesson_members WHERE lesson_id = :lesson_id AND member_id = :member_id LIMIT 1'
        );

        $stmt->execute([':lesson_id' => $lessonId, ':member_id' => $memberId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Kapasite slotu tuketen katilimci sayisi. TEK kaynak.
     */
    public function occupiedSlots(int $lessonId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM lesson_members
             WHERE lesson_id = :lesson_id AND status IN (' . $this->slotPlaceholders() . ')'
        );

        $stmt->execute($this->slotParams([':lesson_id' => $lessonId]));

        return (int) $stmt->fetchColumn();
    }

    /* ================================================================== */
    /* Ownership                                                           */
    /* ================================================================== */

    /**
     * Dersi yonetme yetkisi: admin her dersi, trainer YALNIZ kendi dersini.
     * Member hicbir zaman yonetemez.
     */
    public function canManage(array $lesson, array $user): bool
    {
        if ($user['role'] === 'admin') {
            return true;
        }

        return $user['role'] === 'trainer' && (int) $lesson['trainer_id'] === (int) $user['id'];
    }

    /**
     * Detay goruntuleme yetkisi: yoneticiler + derse kayitli uye.
     */
    public function canView(array $lesson, array $user): bool
    {
        if ($this->canManage($lesson, $user)) {
            return true;
        }

        return $user['role'] === 'member'
            && $this->memberParticipates((int) $lesson['id'], (int) $user['id']);
    }

    /* ================================================================== */
    /* Yazma — ders                                                        */
    /* ================================================================== */

    /**
     * @return int|null Olusan ders id'si, hata varsa null.
     */
    public function create(array $input, array $actingUser): ?int
    {
        $this->errors = [];
        $pdo = Database::connection();
        $open = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $open = true;

            if (!in_array($actingUser['role'], ['admin', 'trainer'], true)) {
                $this->errors['general'] = t('Ders oluşturma yetkiniz yok.');
                return null;
            }

            $data = $this->validateLesson($input, $actingUser);
            if ($data === null) {
                return null;
            }

            // Cakisma kontrolu write lock altinda yapilir.
            if ($data['status'] !== 'cancelled') {
                $conflict = $this->trainerConflict($data['trainer_id'], $data['start_at'], $data['end_at']);
                if ($conflict !== null) {
                    $this->errors['start_at'] = $this->conflictMessage(t('Eğitmenin'), $conflict);
                    return null;
                }
            }

            $stmt = $pdo->prepare(
                'INSERT INTO lessons (title, lesson_type, trainer_id, start_at, end_at, capacity, description, status, updated_at)
                 VALUES (:title, :lesson_type, :trainer_id, :start_at, :end_at, :capacity, :description, :status, :updated_at)'
            );

            $stmt->execute([
                ':title' => $data['title'],
                ':lesson_type' => $data['lesson_type'],
                ':trainer_id' => $data['trainer_id'],
                ':start_at' => $data['start_at'],
                ':end_at' => $data['end_at'],
                ':capacity' => $data['capacity'],
                ':description' => $data['description'],
                ':status' => $data['status'],
                ':updated_at' => utc_now(),
            ]);

            $lessonId = (int) $pdo->lastInsertId();

            // Ozel derste opsiyonel ilk katilimci ayni transaction icinde eklenir;
            // ders olusup katilimci eklenememesi durumunda kayit geri alinir.
            $initialMember = (int) ($input['member_id'] ?? 0);

            if ($data['lesson_type'] === 'private' && $initialMember > 0) {
                $error = $this->participantGuard($lessonId, $initialMember, $data, $actingUser, 0);

                if ($error !== null) {
                    $this->errors['member_id'] = $error;
                    return null;
                }

                $this->insertParticipant($lessonId, $initialMember);
            }

            $pdo->exec('COMMIT');
            $open = false;
            return $lessonId;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Ders kaydedilemedi. Lütfen tekrar deneyin.');
            return null;
        } finally {
            $this->rollbackWrite($pdo, $open);
        }
    }

    public function update(int $lessonId, array $input, array $actingUser): bool
    {
        $this->errors = [];
        $pdo = Database::connection();
        $open = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $open = true;
            $lesson = $this->findManageable($lessonId, $actingUser);
            if ($lesson === null) {
                return false;
            }

            $data = $this->validateLesson($input, $actingUser, $lesson);
            if ($data === null || !$this->canTransition($lesson, $data['status'])) {
                return false;
            }

            if ($data['status'] !== 'cancelled') {
                $conflict = $this->trainerConflict($data['trainer_id'], $data['start_at'], $data['end_at'], $lessonId);
                if ($conflict !== null) {
                    $this->errors['start_at'] = $this->conflictMessage(t('Eğitmenin'), $conflict);
                    return false;
                }

                // Iptal edilmis katilimlar zaman cakismasi yaratmaz.
                foreach ($this->participants($lessonId) as $participant) {
                    if (!in_array($participant['status'], self::SLOT_STATUSES, true)) {
                        continue;
                    }
                    $conflict = $this->memberConflict((int) $participant['member_id'], $data['start_at'], $data['end_at'], $lessonId);
                    if ($conflict !== null) {
                        $name = $participant['first_name'] . ' ' . $participant['last_name'];
                        $this->errors['start_at'] = $this->conflictMessage($name . t(' adlı üyenin'), $conflict);
                        return false;
                    }
                }
            }

            if ($data['capacity'] < (int) $lesson['taken']) {
                $this->errors['capacity'] = t('Kapasite mevcut katılımcı sayısının (') . (int) $lesson['taken'] . t(') altına indirilemez.');
                return false;
            }

            // Durum degisimi ve iadeler metadata ile AYNI transaction icinde.
            if (!$this->applyStatusLocked($lesson, $data['status'])) {
                return false;
            }

            $stmt = $pdo->prepare(
                'UPDATE lessons
                 SET title = :title, lesson_type = :lesson_type, trainer_id = :trainer_id,
                     start_at = :start_at, end_at = :end_at, capacity = :capacity,
                     description = :description, updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute([
                ':title' => $data['title'],
                ':lesson_type' => $data['lesson_type'],
                ':trainer_id' => $data['trainer_id'],
                ':start_at' => $data['start_at'],
                ':end_at' => $data['end_at'],
                ':capacity' => $data['capacity'],
                ':description' => $data['description'],
                ':updated_at' => utc_now(),
                ':id' => $lessonId,
            ]);
            $pdo->exec('COMMIT');
            $open = false;
            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Ders güncellenemedi. Lütfen tekrar deneyin.');
            return false;
        } finally {
            $this->rollbackWrite($pdo, $open);
        }
    }

    /** Durum degisimi; iptal terminaldir, katilim gecmisi korunur. */
    public function setStatus(int $lessonId, string $status, array $actingUser): bool
    {
        $this->errors = [];
        if (!in_array($status, self::STATUSES, true)) {
            $this->errors['status'] = t('Geçersiz ders durumu.');
            return false;
        }

        $pdo = Database::connection();
        $open = false;
        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $open = true;
            $lesson = $this->findManageable($lessonId, $actingUser);
            if ($lesson === null || !$this->canTransition($lesson, $status) || !$this->applyStatusLocked($lesson, $status)) {
                return false;
            }
            $pdo->exec('COMMIT');
            $open = false;
            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Ders durumu güncellenemedi. Lütfen tekrar deneyin.');
            return false;
        } finally {
            $this->rollbackWrite($pdo, $open);
        }
    }

    private function canTransition(array $lesson, string $status): bool
    {
        if ($lesson['status'] === 'cancelled' && $status !== 'cancelled') {
            $this->errors['status'] = t('İptal edilmiş bir ders yeniden açılamaz.');
            return false;
        }
        return true;
    }

    /** Cagiran BEGIN IMMEDIATE ve COMMIT/ROLLBACK'ten sorumludur. */
    private function applyStatusLocked(array $lesson, string $status): bool
    {
        if ($lesson['status'] === $status) {
            return true;
        }
        $pdo = Database::connection();
        $lessonId = (int) $lesson['id'];
        if ($status === 'cancelled') {
            $stmt = $pdo->prepare('SELECT id, member_id FROM lesson_members WHERE lesson_id = :lesson_id AND status = :status');
            $stmt->execute([':lesson_id' => $lessonId, ':status' => 'attended']);
            $credits = new CreditService();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!$credits->applyAttendanceTransition((int) $row['id'], (int) $row['member_id'], $lessonId,
                    'attended', 'cancelled', $lesson['title'] . ' (ders iptal edildi)')) {
                    $this->errors['status'] = $credits->firstError() ?? t('Katılım kredileri iade edilemediği için ders iptal edilmedi.');
                    return false;
                }
            }
        }
        $pdo->prepare('UPDATE lessons SET status = :status, updated_at = :updated_at WHERE id = :id')
            ->execute([':status' => $status, ':updated_at' => utc_now(), ':id' => $lessonId]);
        return true;
    }

    /** Ownership kontrolu write lock altinda tekrar yapilir. */
    private function findManageable(int $lessonId, array $actingUser): ?array
    {
        $lesson = $this->find($lessonId);
        if ($lesson === null) {
            $this->errors['general'] = t('Ders bulunamadı.');
            return null;
        }
        if (!$this->canManage($lesson, $actingUser)) {
            $this->errors['general'] = t('Bu dersi yönetme yetkiniz yok.');
            return null;
        }
        return $lesson;
    }

    private function rollbackWrite(PDO $pdo, bool $open): void
    {
        if ($open) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable $ignored) {
                // Transaction zaten kapanmis olabilir.
            }
        }
    }

    /* ================================================================== */
    /* Yazma — katilimci                                                   */
    /* ================================================================== */

    /**
     * Katilimci ekler.
     *
     * Kapasite kontrolu ile INSERT arasindaki yaris (check-then-insert) icin
     * SQLite'ta BEGIN IMMEDIATE kullanilir: transaction basinda write lock
     * alinir, boylece iki es zamanli istek ayni son slotu dolduramaz.
     */
    public function addParticipant(int $lessonId, int $memberId, array $actingUser): bool
    {
        $this->errors = [];

        $pdo = Database::connection();
        $inTransaction = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $inTransaction = true;

            $lesson = $this->findManageable($lessonId, $actingUser);

            if (!$lesson) {
                $pdo->exec('ROLLBACK');

                return false;
            }

            $error = $this->participantGuard(
                $lessonId,
                $memberId,
                $lesson,
                $actingUser,
                (int) $lesson['taken']
            );

            if ($error !== null) {
                $pdo->exec('ROLLBACK');
                $this->errors['member_id'] = $error;

                return false;
            }

            $this->insertParticipant($lessonId, $memberId);

            $pdo->exec('COMMIT');

            return true;
        } catch (Throwable $e) {
            if ($inTransaction) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (Throwable $ignored) {
                    // Zaten kapanmis transaction.
                }
            }

            // UNIQUE(lesson_id, member_id) ihlali dahil hicbir SQL hatasi
            // kullaniciya ham exception olarak gosterilmez.
            $this->errors['member_id'] = t('Katılımcı eklenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Katilimci durumunu gunceller (reserved / attended / cancelled / absent).
     *
     * Slot tuketmeyen bir statusten tuketen bir statuse gecerken kapasite
     * yeniden kontrol edilir; aksi halde iptal->rezerve gecisi kapasiteyi asabilir.
     */
    public function setParticipantStatus(int $lessonId, int $memberId, string $status, array $actingUser): bool
    {
        $this->errors = [];
        $this->lastCreditMovement = null;

        if (!in_array($status, self::PARTICIPANT_STATUSES, true)) {
            $this->errors['status'] = t('Geçersiz katılımcı durumu.');

            return false;
        }

        $pdo = Database::connection();
        $inTransaction = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $inTransaction = true;

            $lesson = $this->findManageable($lessonId, $actingUser);
            if ($lesson === null) {
                $pdo->exec('ROLLBACK');
                return false;
            }
            if ($lesson['status'] === 'cancelled') {
                $pdo->exec('ROLLBACK');
                $this->errors['status'] = t('İptal edilmiş dersin yoklaması değiştirilemez.');
                return false;
            }

            $stmt = $pdo->prepare(
                'SELECT id, status FROM lesson_members
                 WHERE lesson_id = :lesson_id AND member_id = :member_id LIMIT 1'
            );
            $stmt->execute([':lesson_id' => $lessonId, ':member_id' => $memberId]);
            $participant = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$participant) {
                $pdo->exec('ROLLBACK');
                $this->errors['general'] = t('Katılımcı bulunamadı.');

                return false;
            }

            $current = $participant['status'];
            $wasOccupying = in_array((string) $current, self::SLOT_STATUSES, true);
            $willOccupy = in_array($status, self::SLOT_STATUSES, true);

            if (!$wasOccupying && $willOccupy) {
                if ((int) $lesson['taken'] >= (int) $lesson['capacity']) {
                    $pdo->exec('ROLLBACK');
                    $this->errors['status'] = t('Ders kapasitesi dolu olduğu için katılımcı tekrar aktifleştirilemiyor.');

                    return false;
                }
                $conflict = $this->memberConflict($memberId, $lesson['start_at'], $lesson['end_at'], $lessonId);
                if ($conflict !== null) {
                    $pdo->exec('ROLLBACK');
                    $this->errors['status'] = $this->conflictMessage(t('Üyenin'), $conflict);
                    return false;
                }
            }

            // Kredi hareketi AYNI transaction icinde uygulanir.
            // "Kredi dustu ama status degismedi" veya tersi bir ara durum olusamaz.
            $credits = new CreditService();

            $creditApplied = $credits->applyAttendanceTransition(
                (int) $participant['id'],
                $memberId,
                $lessonId,
                (string) $current,
                $status,
                (string) ($lesson['title'] ?? '')
            );

            if (!$creditApplied) {
                $pdo->exec('ROLLBACK');
                $this->errors = $credits->errors();

                return false;
            }

            $update = $pdo->prepare(
                'UPDATE lesson_members SET status = :status WHERE lesson_id = :lesson_id AND member_id = :member_id'
            );

            $update->execute([':status' => $status, ':lesson_id' => $lessonId, ':member_id' => $memberId]);

            $pdo->exec('COMMIT');

            $this->lastCreditMovement = $credits->lastMovement();

            return true;
        } catch (Throwable $e) {
            if ($inTransaction) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (Throwable $ignored) {
                    // yoksay
                }
            }

            $this->errors['general'] = t('Katılımcı durumu güncellenemedi.');

            return false;
        }
    }

    /* ================================================================== */
    /* Validation                                                          */
    /* ================================================================== */

    /**
     * @return array|null Temizlenmis veri; hata varsa null.
     */
    private function validateLesson(array $input, array $actingUser, ?array $existing = null): ?array
    {
        $this->errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $this->errors['title'] = t('Ders adı zorunludur.');
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $this->errors['title'] = t('Ders adı en fazla ') . self::TITLE_MAX . t(' karakter olabilir.');
        }

        $type = (string) ($input['lesson_type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            $this->errors['lesson_type'] = t('Geçersiz ders tipi.');
        }

        $status = (string) ($input['status'] ?? ($existing['status'] ?? 'active'));
        if (!in_array($status, self::STATUSES, true)) {
            $this->errors['status'] = t('Geçersiz ders durumu.');
        }

        $trainerId = $this->resolveTrainerId($input, $actingUser, $existing);

        $startAt = local_to_utc($input['start_at'] ?? null);
        if ($startAt === null) {
            $this->errors['start_at'] = t('Başlangıç zamanı geçerli olmalıdır.');
        }

        $endAt = local_to_utc($input['end_at'] ?? null);
        if ($endAt === null) {
            $this->errors['end_at'] = t('Bitiş zamanı geçerli olmalıdır.');
        }

        if ($startAt !== null && $endAt !== null && $endAt <= $startAt) {
            $this->errors['end_at'] = t('Bitiş zamanı başlangıç zamanından sonra olmalıdır.');
        }

        $capacity = $this->validateCapacity($input, $type);

        if ($this->errors !== []) {
            return null;
        }

        $description = trim((string) ($input['description'] ?? ''));

        return [
            'title' => $title,
            'lesson_type' => $type,
            'trainer_id' => $trainerId,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'capacity' => $capacity,
            'description' => $description === '' ? null : $description,
            'status' => $status,
        ];
    }

    /**
     * Ders tipi kapasite kurallari:
     *   private => tam olarak 1
     *   group   => en az 2
     *
     * Client private ders icin capacity=15 gonderse bile kabul edilmez.
     */
    private function validateCapacity(array $input, string $type): int
    {
        if ($type === 'private') {
            $raw = trim((string) ($input['capacity'] ?? '1'));

            if ($raw !== '' && $raw !== '1') {
                $this->errors['capacity'] = t('Özel derste kapasite 1 olmalıdır.');
            }

            return 1;
        }

        $raw = trim((string) ($input['capacity'] ?? ''));

        if ($raw === '' || !ctype_digit($raw)) {
            $this->errors['capacity'] = t('Kapasite tam sayı olmalıdır.');

            return 0;
        }

        $capacity = (int) $raw;

        if ($capacity < 2) {
            $this->errors['capacity'] = t('Grup dersinde kapasite en az 2 olmalıdır.');
        }

        return $capacity;
    }

    /**
     * Trainer ID'si client'a birakilmaz.
     *
     * Trainer kendi dersini olusturur/gunceller: her zaman kendi id'si.
     * Admin trainer secebilir, ancak secilen kullanicinin gercekten
     * aktif bir trainer oldugu database'den dogrulanir.
     */
    private function resolveTrainerId(array $input, array $actingUser, ?array $existing): int
    {
        if ($actingUser['role'] !== 'admin') {
            return (int) $actingUser['id'];
        }

        $trainerId = (int) ($input['trainer_id'] ?? ($existing['trainer_id'] ?? 0));

        if (!$this->isActiveTrainer($trainerId)) {
            $this->errors['trainer_id'] = t('Geçerli bir eğitmen seçiniz.');

            return 0;
        }

        return $trainerId;
    }

    /**
     * Katilimci ekleme kurallari. Hata mesaji doner, uygunsa null.
     *
     * @param array $lesson Ders kaydi (lesson_type, capacity, status)
     */
    private function participantGuard(
        int $lessonId,
        int $memberId,
        array $lesson,
        array $actingUser,
        int $taken
    ): ?string {
        if (!$this->isActiveMember($memberId)) {
            return t('Geçerli ve aktif bir üye seçiniz.');
        }

        if (($lesson['status'] ?? 'active') !== 'active') {
            return t('İptal edilmiş veya tamamlanmış derse katılımcı eklenemez.');
        }

        if ($this->memberParticipates($lessonId, $memberId)) {
            return t('Bu üye zaten derse ekli.');
        }

        if ($taken >= (int) $lesson['capacity']) {
            return t('Ders kapasitesi dolu.');
        }

        // Uye ayni saatte baska bir derse kayitli olamaz (grup dersi dahil).
        if (!empty($lesson['start_at']) && !empty($lesson['end_at'])) {
            $clash = $this->memberConflict(
                $memberId,
                (string) $lesson['start_at'],
                (string) $lesson['end_at'],
                $lessonId
            );

            if ($clash !== null) {
                return $this->conflictMessage(t('Üyenin'), $clash);
            }
        }

        // Ozel ders kurali: trainer yalniz KENDISINE ATANMIS uyeyi ekleyebilir.
        // Admin bu kurali bypass eder, ancak eklenen kisi yine aktif uye olmalidir.
        if ($lesson['lesson_type'] === 'private' && $actingUser['role'] !== 'admin') {
            $trainerId = (int) ($lesson['trainer_id'] ?? $actingUser['id']);

            if (!(new MemberService())->isAssignedTo($trainerId, $memberId)) {
                return t('Özel derse yalnızca size atanmış üyeler eklenebilir.');
            }
        }

        return null;
    }

    private function insertParticipant(int $lessonId, int $memberId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO lesson_members (lesson_id, member_id, status, joined_at)
             VALUES (:lesson_id, :member_id, :status, :joined_at)'
        );

        $stmt->execute([
            ':lesson_id' => $lessonId,
            ':member_id' => $memberId,
            ':status' => 'reserved',
            ':joined_at' => utc_now(),
        ]);
    }

    private function isActiveTrainer(int $userId): bool
    {
        return $this->userIsActive($userId, 'trainer');
    }

    private function isActiveMember(int $userId): bool
    {
        return $this->userIsActive($userId, 'member');
    }

    private function userIsActive(int $userId, string $role): bool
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

    /* ================================================================== */
    /* Yardimcilar                                                         */
    /* ================================================================== */

    private function listSelect(): string
    {
        return 'SELECT l.id, l.title, l.lesson_type, l.trainer_id, l.start_at, l.end_at,
                       l.capacity, l.status,
                       t.first_name AS trainer_first_name, t.last_name AS trainer_last_name,
                       (SELECT COUNT(*) FROM lesson_members lm
                         WHERE lm.lesson_id = l.id AND lm.status IN (' . $this->slotPlaceholders() . ')) AS taken
                FROM lessons l
                INNER JOIN users t ON t.id = l.trainer_id';
    }

    /**
     * Ortak segmentasyon: bugun / yaklasan / gecmis.
     * Gun sinirlari Europe/Istanbul is gunune gore hesaplanip UTC'ye cevrilir.
     */
    private function segments(string $condition, array $params, ?string $select = null): array
    {
        $today = business_today();
        $dayStart = local_to_utc($today . 'T00:00');
        $dayEnd = $this->addDay($dayStart);

        $select = $select ?? $this->listSelect();

        $run = function (string $extra, string $order) use ($select, $condition, $params, $dayStart, $dayEnd) {
            $sql = $select . ' WHERE 1 = 1' . $condition . $extra . $order;

            $all = $this->slotParams($params + [
                ':day_start' => $dayStart,
                ':day_end' => $dayEnd,
            ]);

            // Sorguda gecmeyen placeholder'i bind etmek PDO'da hata verir.
            $stmt = Database::connection()->prepare($sql);
            $stmt->execute($this->usedParams($sql, $all));

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        };

        return [
            'today' => $run(
                ' AND l.start_at >= :day_start AND l.start_at < :day_end',
                ' ORDER BY datetime(l.start_at) ASC'
            ),
            'upcoming' => $run(
                ' AND l.start_at >= :day_end',
                ' ORDER BY datetime(l.start_at) ASC LIMIT 100'
            ),
            'past' => $run(
                ' AND l.start_at < :day_start',
                ' ORDER BY datetime(l.start_at) DESC LIMIT 100'
            ),
        ];
    }

    private function addDay(?string $utcDateTime): string
    {
        if ($utcDateTime === null) {
            return utc_now();
        }

        try {
            return (new \DateTimeImmutable($utcDateTime, new \DateTimeZone('UTC')))
                ->modify('+1 day')
                ->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return utc_now();
        }
    }

    /**
     * SLOT_STATUSES icin named placeholder listesi (:slot0, :slot1, ...).
     */
    private function slotPlaceholders(): string
    {
        $names = [];

        foreach (array_keys(self::SLOT_STATUSES) as $index) {
            $names[] = ':slot' . $index;
        }

        return implode(', ', $names);
    }

    private function slotParams(array $params): array
    {
        foreach (self::SLOT_STATUSES as $index => $status) {
            $params[':slot' . $index] = $status;
        }

        return $params;
    }

    /**
     * Yalniz SQL icinde gercekten gecen placeholder'lari birakir.
     */
    private function usedParams(string $sql, array $params): array
    {
        return array_filter($params, function ($key) use ($sql) {
            return strpos($sql, $key) !== false;
        }, ARRAY_FILTER_USE_KEY);
    }
}
