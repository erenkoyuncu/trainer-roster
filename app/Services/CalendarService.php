<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Takvim: kisisel etkinlikler + dersler.
 *
 * TEMEL KURAL (PROJECT.md §6): dersler calendar_events tablosuna
 * KOPYALANMAZ. Iki kaynak yalniz GORUNTULEME sirasinda ortak bir
 * calendar item formatinda birlestirilir.
 *
 * Zaman standardi (Phase 2.1): start_at / end_at / reminder_at UTC saklanir,
 * ekranda Europe/Istanbul'a cevrilir.
 */
class CalendarService
{
    public const EVENT_TYPES = ['personal', 'measurement', 'reminder', 'workout', 'other'];
    public const STATUSES = ['active', 'completed', 'cancelled'];

    /** Feed'in kabul ettigi en genis aralik. */
    public const MAX_RANGE_DAYS = 90;

    private const TITLE_MAX = 120;

    /** @var array<string,string> */
    private $errors = [];

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        $first = reset($this->errors);

        return $first === false ? null : $first;
    }

    /* ================================================================== */
    /* Birlesik feed                                                       */
    /* ================================================================== */

    /**
     * Kullanicinin takvim akisi: kisisel etkinlikler + ilgili dersler.
     *
     * Kullanici kimligi HER ZAMAN cagiran taraftan (Auth::user()) gelir;
     * client'tan gelen user_id kullanilmaz.
     *
     * @param string $startUtc UTC 'Y-m-d H:i:s' (dahil)
     * @param string $endUtc   UTC 'Y-m-d H:i:s' (haric)
     * @return array Ortak calendar item formatinda, start_at ASC sirali
     */
    public function feed(array $user, string $startUtc, string $endUtc): array
    {
        $userId = (int) $user['id'];
        $items = [];

        foreach ($this->eventsForUser($userId, $startUtc, $endUtc) as $event) {
            $items[] = $this->normalizeEvent($event);
        }

        foreach ($this->lessonsFor($user, $startUtc, $endUtc) as $lesson) {
            $items[] = $this->normalizeLesson($lesson);
        }

        return $this->sortItems($items);
    }

    /**
     * Role gore ders kaynagi.
     *
     * member  : yalniz KATILDIGI dersler (lesson_members)
     * trainer : yalniz KENDI verdigi dersler (lessons.trainer_id)
     * admin   : bu fazda global takvim yok; admin yalniz kendi kisisel
     *           etkinliklerini gorur (ders kaynagi bos).
     */
    private function lessonsFor(array $user, string $startUtc, string $endUtc): array
    {
        $lessons = new LessonService();
        $userId = (int) $user['id'];

        if ($user['role'] === 'member') {
            return $lessons->lessonsForMemberRange($userId, $startUtc, $endUtc);
        }

        if ($user['role'] === 'trainer') {
            return $lessons->lessonsForTrainerRange($userId, $startUtc, $endUtc);
        }

        return [];
    }

    /**
     * Dashboard "Yaklaşan" alani: en yakin gelecekteki kayitlar.
     */
    public function upcomingForUser(array $user, int $limit = 3, int $days = 30): array
    {
        $startUtc = utc_now();
        $endUtc = utc_now('+' . $days . ' days');

        $items = array_filter($this->feed($user, $startUtc, $endUtc), function ($item) {
            return $item['status'] === 'active';
        });

        return array_slice(array_values($items), 0, $limit);
    }

    /**
     * Ortak siralama: start_at ASC, esitlikte kaynak ve id ile stabil.
     */
    private function sortItems(array $items): array
    {
        usort($items, function ($a, $b) {
            $byStart = strcmp((string) $a['start_at'], (string) $b['start_at']);

            if ($byStart !== 0) {
                return $byStart;
            }

            $bySource = strcmp($a['source'], $b['source']);

            return $bySource !== 0 ? $bySource : ($a['id'] <=> $b['id']);
        });

        return $items;
    }

    /* ================================================================== */
    /* Calendar item formati                                               */
    /* ================================================================== */

    /**
     * Ders -> calendar item. Ders takvimden duzenlenemez (editable = false);
     * detay icin Phase 5'teki /lessons/{id} ekranina gidilir.
     */
    private function normalizeLesson(array $lesson): array
    {
        return [
            'source' => 'lesson',
            'id' => (int) $lesson['id'],
            'title' => $lesson['title'],
            'start_at' => $lesson['start_at'],
            'end_at' => $lesson['end_at'],
            'type' => $lesson['lesson_type'],
            'status' => $lesson['status'],
            'editable' => false,
            'url' => '/lessons/' . (int) $lesson['id'],
            'subtitle' => trim(($lesson['trainer_first_name'] ?? '') . ' ' . ($lesson['trainer_last_name'] ?? '')),
            'participant_status' => $lesson['participant_status'] ?? null,
        ];
    }

    /**
     * Kisisel etkinlik -> calendar item.
     */
    private function normalizeEvent(array $event): array
    {
        return [
            'source' => 'event',
            'id' => (int) $event['id'],
            'title' => $event['title'],
            'start_at' => $event['start_at'],
            'end_at' => $event['end_at'],
            'type' => $event['event_type'],
            'status' => $event['status'],
            'editable' => true,
            'url' => '/calendar/events/' . (int) $event['id'],
            'subtitle' => $event['description'],
            'reminder_at' => $event['reminder_at'],
        ];
    }

    /* ================================================================== */
    /* Kisisel etkinlik okuma                                              */
    /* ================================================================== */

    /**
     * Kullanicinin tarih araligindaki kisisel etkinlikleri.
     * idx_calendar_user_start(user_id, start_at) index'ini kullanir.
     */
    public function eventsForUser(int $userId, string $startUtc, string $endUtc): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, user_id, title, description, event_type, start_at, end_at,
                    reminder_at, status
             FROM calendar_events
             WHERE user_id = :user_id
               AND start_at >= :start_at
               AND start_at < :end_at
             ORDER BY start_at ASC, id ASC'
        );

        $stmt->execute([
            ':user_id' => $userId,
            ':start_at' => $startUtc,
            ':end_at' => $endUtc,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $eventId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM calendar_events WHERE id = :id LIMIT 1'
        );

        $stmt->execute([':id' => $eventId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Kisisel etkinlik gizlilik kurali: YALNIZ sahibi erisebilir.
     *
     * Admin dahil hicbir rol baska bir kullanicinin kisisel takvim
     * kaydini goremez/duzenleyemez. Admin yalniz kendi kayitlarini yonetir.
     */
    public function isOwner(array $event, int $userId): bool
    {
        return (int) $event['user_id'] === $userId;
    }

    /* ================================================================== */
    /* Kisisel etkinlik yazma                                              */
    /* ================================================================== */

    /**
     * @return int|null Olusan etkinlik id'si, hata varsa null.
     */
    public function create(array $input, int $userId): ?int
    {
        $data = $this->validate($input);

        if ($data === null) {
            return null;
        }

        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO calendar_events
                    (user_id, title, description, event_type, start_at, end_at, reminder_at, status, updated_at)
                 VALUES
                    (:user_id, :title, :description, :event_type, :start_at, :end_at, :reminder_at, :status, :updated_at)'
            );

            // user_id formdan DEGIL, oturumdan gelir.
            $stmt->execute([
                ':user_id' => $userId,
                ':title' => $data['title'],
                ':description' => $data['description'],
                ':event_type' => $data['event_type'],
                ':start_at' => $data['start_at'],
                ':end_at' => $data['end_at'],
                ':reminder_at' => $data['reminder_at'],
                ':status' => 'active',
                ':updated_at' => utc_now(),
            ]);

            return (int) Database::connection()->lastInsertId();
        } catch (Throwable $e) {
            $this->errors['general'] = t('Etkinlik kaydedilemedi. Lütfen tekrar deneyin.');

            return null;
        }
    }

    /**
     * Yetki kontrolu CAGIRAN tarafta (Controller) yapilir.
     */
    public function update(int $eventId, array $input): bool
    {
        $data = $this->validate($input);

        if ($data === null) {
            return false;
        }

        $status = (string) ($input['status'] ?? 'active');

        if (!in_array($status, self::STATUSES, true)) {
            $this->errors['status'] = t('Geçersiz etkinlik durumu.');

            return false;
        }

        try {
            $stmt = Database::connection()->prepare(
                'UPDATE calendar_events
                 SET title = :title, description = :description, event_type = :event_type,
                     start_at = :start_at, end_at = :end_at, reminder_at = :reminder_at,
                     status = :status, updated_at = :updated_at
                 WHERE id = :id'
            );

            $stmt->execute([
                ':title' => $data['title'],
                ':description' => $data['description'],
                ':event_type' => $data['event_type'],
                ':start_at' => $data['start_at'],
                ':end_at' => $data['end_at'],
                ':reminder_at' => $data['reminder_at'],
                ':status' => $status,
                ':updated_at' => utc_now(),
                ':id' => $eventId,
            ]);

            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Etkinlik güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Durum degisimi. Hard delete YOKTUR; iptal = status 'cancelled'.
     */
    public function setStatus(int $eventId, string $status): bool
    {
        $this->errors = [];

        if (!in_array($status, self::STATUSES, true)) {
            $this->errors['status'] = t('Geçersiz etkinlik durumu.');

            return false;
        }

        $stmt = Database::connection()->prepare(
            'UPDATE calendar_events SET status = :status, updated_at = :updated_at WHERE id = :id'
        );

        $stmt->execute([':status' => $status, ':updated_at' => utc_now(), ':id' => $eventId]);

        return true;
    }

    /* ================================================================== */
    /* Validation                                                          */
    /* ================================================================== */

    /**
     * @return array|null Temizlenmis veri (UTC zamanlar); hata varsa null.
     */
    private function validate(array $input): ?array
    {
        $this->errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $this->errors['title'] = t('Başlık zorunludur.');
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $this->errors['title'] = t('Başlık en fazla ') . self::TITLE_MAX . t(' karakter olabilir.');
        }

        $type = (string) ($input['event_type'] ?? '');
        if (!in_array($type, self::EVENT_TYPES, true)) {
            $this->errors['event_type'] = t('Geçersiz etkinlik türü.');
        }

        $startAt = local_to_utc($input['start_at'] ?? null);
        if ($startAt === null) {
            $this->errors['start_at'] = t('Başlangıç zamanı geçerli olmalıdır.');
        }

        // end_at ve reminder_at opsiyoneldir; dolu ise gecerli olmalidir.
        $endAt = $this->optionalTime($input['end_at'] ?? null, 'end_at', t('Bitiş zamanı'));
        $reminderAt = $this->optionalTime($input['reminder_at'] ?? null, 'reminder_at', t('Hatırlatma zamanı'));

        if ($startAt !== null && $endAt !== null && $endAt < $startAt) {
            $this->errors['end_at'] = t('Bitiş zamanı başlangıç zamanından önce olamaz.');
        }

        // Urun karari: hatirlatma etkinlik baslangicindan SONRA olamaz.
        if ($startAt !== null && $reminderAt !== null && $reminderAt > $startAt) {
            $this->errors['reminder_at'] = t('Hatırlatma zamanı etkinlik başlangıcından sonra olamaz.');
        }

        if ($this->errors !== []) {
            return null;
        }

        $description = trim((string) ($input['description'] ?? ''));

        return [
            'title' => $title,
            'event_type' => $type,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'reminder_at' => $reminderAt,
            'description' => $description === '' ? null : $description,
        ];
    }

    /**
     * Bos birakilabilen zaman alani. Dolu ama gecersizse hata isaretlenir.
     */
    private function optionalTime($value, string $field, string $label): ?string
    {
        if (trim((string) $value) === '') {
            return null;
        }

        $utc = local_to_utc($value);

        if ($utc === null) {
            $this->errors[$field] = $label . t(' geçerli olmalıdır.');
        }

        return $utc;
    }

    /* ================================================================== */
    /* Tarih araligi                                                       */
    /* ================================================================== */

    /**
     * Feed tarih araligini dogrular ve UTC sinirlarina cevirir.
     *
     * Girdi Europe/Istanbul business date'tir (YYYY-MM-DD); donen deger
     * [startUtc, endUtc] seklinde yari acik araliktir ([start, end)).
     *
     * @return array|null ['start' => ..., 'end' => ..., 'start_date' => ..., 'end_date' => ...]
     */
    public function resolveRange(?string $startDate, ?string $endDate): ?array
    {
        $this->errors = [];

        $start = $this->businessDate($startDate, 'start', t('Başlangıç tarihi'));
        $end = $this->businessDate($endDate, 'end', t('Bitiş tarihi'));

        if ($this->errors !== []) {
            return null;
        }

        if ($end < $start) {
            $this->errors['end'] = t('Bitiş tarihi başlangıç tarihinden önce olamaz.');

            return null;
        }

        $days = (int) ((strtotime($end . ' UTC') - strtotime($start . ' UTC')) / 86400) + 1;

        if ($days > self::MAX_RANGE_DAYS) {
            $this->errors['end'] = t('Tarih aralığı en fazla ') . self::MAX_RANGE_DAYS . t(' gün olabilir.');

            return null;
        }

        return [
            'start_date' => $start,
            'end_date' => $end,
            'start' => (string) local_to_utc($start . 'T00:00'),
            // Bitis gunu dahil olsun diye ertesi gunun 00:00'i (yari acik aralik).
            'end' => (string) local_to_utc($this->addDays($end, 1) . 'T00:00'),
        ];
    }

    private function businessDate(?string $value, string $field, string $label): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            $this->errors[$field] = $label . ' zorunludur.';

            return business_today();
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            $this->errors[$field] = $label . t(' geçerli olmalıdır (YYYY-AA-GG).');

            return business_today();
        }

        return $value;
    }

    private function addDays(string $date, int $days): string
    {
        try {
            return (new \DateTimeImmutable($date))->modify('+' . $days . ' days')->format('Y-m-d');
        } catch (Throwable $e) {
            return $date;
        }
    }
}
