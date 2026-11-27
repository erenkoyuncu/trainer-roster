<?php

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

/**
 * Operasyonel raporlar.
 *
 * Tum sayilar MEVCUT transactional tablolardan CANLI hesaplanir; analytics
 * tablosu, ozet tablosu veya redundant kolon YOKTUR.
 *
 * Tarih semantigi (Phase 2.1 standardi):
 *   - Kullanici donemi BUSINESS DATE olarak secer (YYYY-MM-DD, Europe/Istanbul).
 *   - DB'deki start_at / created_at kolonlari UTC timestamp'tir.
 *   - Bu yuzden aralik, yerel gun sinirlarindan UTC'ye cevrilir ve sorgularda
 *     "kolon >= :start_utc AND kolon < :end_utc" (bitis HARIC) kullanilir.
 *     date(start_at) gibi wrapper KULLANILMAZ; boylece index'ler calisir.
 *
 * Kredi tarih capasi iki rapor arasinda BILINCLI olarak farklidir:
 *   - Trainer raporu OPERASYONEL'dir: krediler DERS TARIHINE gore toplanir,
 *     boylece ayni karttaki ders/katilim sayilariyla tutarli kalir.
 *   - Member raporu MUHASEBE'dir: krediler DEFTER TARIHINE (created_at) gore
 *     toplanir; bir donemde dusulup baska donemde iade edilen kredi her
 *     donemde kendi hareketi olarak gorunur.
 */
class ReportService
{
    /** Custom aralik icin ust sinir. */
    public const MAX_RANGE_DAYS = 365;

    /** Ders dokumunde gosterilen maksimum satir (pagination yok). */
    public const LESSON_LIMIT = 100;

    public const PERIODS = ['this_month', 'last_month', 'custom'];

    /** Katilim kredisini etkileyen defter tipleri. */
    private const ATTENDANCE_TYPES = ['lesson_attended', 'attendance_reverted'];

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
    /* Donem                                                               */
    /* ================================================================== */

    /**
     * Query string'ten donem araligini cozer ve dogrular.
     *
     * Gecersiz custom aralikta hata uretir ve GUVENLI varsayilana
     * (bu ay) duser; rapor ekrani bos kalmaz.
     *
     * @return array{period:string,start:string,end:string,start_utc:string,end_utc:string,days:int,label:string}
     */
    public function resolveRange(array $query): array
    {
        $this->errors = [];

        $period = (string) ($query['period'] ?? 'this_month');

        if (!in_array($period, self::PERIODS, true)) {
            $period = 'this_month';
        }

        if ($period === 'custom') {
            $start = $this->parseDate((string) ($query['start'] ?? ''));
            $end = $this->parseDate((string) ($query['end'] ?? ''));

            if ($start === null) {
                $this->errors['start'] = t('Başlangıç tarihi geçerli olmalıdır (YYYY-AA-GG).');
            }

            if ($end === null) {
                $this->errors['end'] = t('Bitiş tarihi geçerli olmalıdır (YYYY-AA-GG).');
            }

            if ($start !== null && $end !== null) {
                if ($end < $start) {
                    $this->errors['end'] = t('Bitiş tarihi başlangıçtan önce olamaz.');
                } elseif ($this->dayCount($start, $end) > self::MAX_RANGE_DAYS) {
                    $this->errors['end'] = t('Aralık en fazla ') . self::MAX_RANGE_DAYS . t(' gün olabilir.');
                }
            }

            if ($this->errors === []) {
                return $this->buildRange('custom', $start, $end);
            }

            // Hatali aralikta rapor yine bir donem gosterir.
            $period = 'this_month';
        }

        if ($period === 'last_month') {
            $first = $this->monthStart('-1 month');

            return $this->buildRange('last_month', $first, $this->monthEnd($first));
        }

        $first = $this->monthStart('now');

        return $this->buildRange('this_month', $first, $this->monthEnd($first));
    }

    /* ================================================================== */
    /* Trainer                                                             */
    /* ================================================================== */

    /**
     * Egitmenin donem ozeti. YALNIZ kendi dersleri (lessons.trainer_id).
     */
    public function trainerSummary(int $trainerId, array $range): array
    {
        $lessons = $this->lessonStatusCounts(
            'trainer_id = :trainer_id',
            [':trainer_id' => $trainerId],
            $range
        );

        $attendance = $this->attendanceCounts(
            'l.trainer_id = :trainer_id',
            [':trainer_id' => $trainerId],
            $range
        );

        return [
            'lessons' => $lessons,
            'attendance' => $attendance,
            'rate' => self::attendanceRate($attendance['attended'], $attendance['absent']),
            'pending' => $this->pendingAttendanceCount($trainerId, $range),
            // Ders tarihine gore NET kredi hareketi (dusum + iade).
            'credit_delta' => $this->trainerCreditDelta($trainerId, $range),
        ];
    }

    /**
     * Aktif atanmis uyeler bazinda dokum.
     *
     * N+1 YOKTUR: katilim, kredi ve kalan bakiye onceden gruplanmis alt
     * sorgulardan LEFT JOIN ile gelir; uye sayisi kadar sorgu atilmaz.
     *
     * Kapsam notu: burada YALNIZ hali hazirda AKTIF atanmis uyeler listelenir.
     * Atamasi pasiflesmis eski danisanin dersleri egitmenin toplamlarinda
     * gorunmeye devam eder ama bu tabloda satiri olmaz.
     */
    public function trainerMemberBreakdown(int $trainerId, array $range): array
    {
        $sql = "SELECT u.id, u.first_name, u.last_name,
                       COALESCE(att.attended, 0)  AS attended,
                       COALESCE(att.absent, 0)    AS absent,
                       COALESCE(att.cancelled, 0) AS cancelled,
                       COALESCE(att.reserved, 0)  AS reserved,
                       COALESCE(cr.credit_delta, 0) AS credit_delta,
                       COALESCE(rem.remaining, 0) AS remaining
                FROM trainer_members tm
                INNER JOIN users u ON u.id = tm.member_id
                LEFT JOIN (
                    SELECT lm.member_id,
                           SUM(CASE WHEN lm.status = 'attended'  THEN 1 ELSE 0 END) AS attended,
                           SUM(CASE WHEN lm.status = 'absent'    THEN 1 ELSE 0 END) AS absent,
                           SUM(CASE WHEN lm.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
                           SUM(CASE WHEN lm.status = 'reserved'  THEN 1 ELSE 0 END) AS reserved
                    FROM lesson_members lm
                    INNER JOIN lessons l ON l.id = lm.lesson_id
                    WHERE l.trainer_id = :trainer_att
                      AND l.status <> 'cancelled'
                      AND l.start_at >= :start_att AND l.start_at < :end_att
                    GROUP BY lm.member_id
                ) att ON att.member_id = u.id
                LEFT JOIN (
                    SELECT lm.member_id, SUM(ct.amount) AS credit_delta
                    FROM credit_transactions ct
                    INNER JOIN lesson_members lm ON lm.id = ct.lesson_member_id
                    INNER JOIN lessons l ON l.id = lm.lesson_id
                    WHERE l.trainer_id = :trainer_cr
                      AND l.start_at >= :start_cr AND l.start_at < :end_cr
                      AND ct.transaction_type IN ('lesson_attended', 'attendance_reverted')
                    GROUP BY lm.member_id
                ) cr ON cr.member_id = u.id
                LEFT JOIN (
                    SELECT member_id, SUM(remaining_credits) AS remaining
                    FROM member_packages
                    WHERE" . CreditService::USABLE_PACKAGE_SQL . "
                    GROUP BY member_id
                ) rem ON rem.member_id = u.id
                WHERE tm.trainer_id = :trainer_id
                  AND tm.status = 'active'
                  AND u.role = 'member'
                  AND u.status = 'active'
                  AND (tm.start_date IS NULL OR date(tm.start_date) <= date(:today_start))
                  AND (tm.end_date IS NULL OR date(tm.end_date) >= date(:today_end))
                ORDER BY u.first_name, u.last_name";

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([
            ':trainer_att' => $trainerId,
            ':start_att' => $range['start_utc'],
            ':end_att' => $range['end_utc'],
            ':trainer_cr' => $trainerId,
            ':start_cr' => $range['start_utc'],
            ':end_cr' => $range['end_utc'],
            // CreditService::USABLE_PACKAGE_SQL icindeki :today
            ':today' => business_today(),
            ':trainer_id' => $trainerId,
            ':today_start' => business_today(),
            ':today_end' => business_today(),
        ]);

        return array_map([$this, 'withRate'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Donemdeki ders dokumu (katilimci sayaclariyla).
     */
    public function trainerLessons(int $trainerId, array $range, int $limit = self::LESSON_LIMIT): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT l.id, l.title, l.lesson_type, l.status, l.start_at, l.end_at, l.capacity,
                    COALESCE(SUM(CASE WHEN lm.status <> 'cancelled' THEN 1 ELSE 0 END), 0) AS participants,
                    COALESCE(SUM(CASE WHEN lm.status = 'attended' THEN 1 ELSE 0 END), 0) AS attended,
                    COALESCE(SUM(CASE WHEN lm.status = 'absent'   THEN 1 ELSE 0 END), 0) AS absent,
                    COALESCE(SUM(CASE WHEN lm.status = 'reserved' THEN 1 ELSE 0 END), 0) AS reserved
             FROM lessons l
             LEFT JOIN lesson_members lm ON lm.lesson_id = l.id
             WHERE l.trainer_id = :trainer_id
               AND l.start_at >= :start_utc AND l.start_at < :end_utc
             GROUP BY l.id
             ORDER BY l.start_at DESC, l.id DESC
             LIMIT :limit"
        );

        $stmt->bindValue(':trainer_id', $trainerId, PDO::PARAM_INT);
        $stmt->bindValue(':start_utc', $range['start_utc']);
        $stmt->bindValue(':end_utc', $range['end_utc']);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ================================================================== */
    /* Member                                                              */
    /* ================================================================== */

    /**
     * Uyenin donem ozeti + guncel (donemsel OLMAYAN) paket goruntusu.
     */
    public function memberSummary(int $memberId, array $range): array
    {
        $attendance = $this->attendanceCounts(
            'lm.member_id = :member_id',
            [':member_id' => $memberId],
            $range
        );

        return [
            'attendance' => $attendance,
            'rate' => self::attendanceRate($attendance['attended'], $attendance['absent']),
            // Defter tarihine gore NET tuketim (dusum + ayni donemdeki iade).
            'credit_delta' => $this->memberLedgerSum($memberId, $range, self::ATTENDANCE_TYPES),
        ];
    }

    /**
     * Uyenin donemdeki kredi hareketleri (defter tarihine gore).
     */
    public function memberLedger(int $memberId, array $range, int $limit = self::LESSON_LIMIT): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ct.id, ct.amount, ct.transaction_type, ct.created_at, ct.description
             FROM credit_transactions ct
             WHERE ct.member_id = :member_id
               AND ct.created_at >= :start_utc AND ct.created_at < :end_utc
             ORDER BY ct.created_at DESC, ct.id DESC
             LIMIT :limit'
        );

        $stmt->bindValue(':member_id', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':start_utc', $range['start_utc']);
        $stmt->bindValue(':end_utc', $range['end_utc']);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ================================================================== */
    /* Admin                                                               */
    /* ================================================================== */

    public function adminSummary(array $range): array
    {
        $lessons = $this->lessonStatusCounts('1 = 1', [], $range);
        $attendance = $this->attendanceCounts('1 = 1', [], $range);

        return [
            'active_members' => $this->activeUserCount('member'),
            'active_trainers' => $this->activeUserCount('trainer'),
            'lessons' => $lessons,
            'attendance' => $attendance,
            'rate' => self::attendanceRate($attendance['attended'], $attendance['absent']),
            'packages' => $this->packageStats($range),
            'credit' => $this->creditBreakdown($range),
        ];
    }

    /**
     * Donemde olusturulan / iptal edilen paketler.
     *
     * Iptal sayisi member_packages.updated_at'ten TAHMIN EDILMEZ (guvenilmez);
     * defterdeki package_cancelled kaydi kullanilir. Ayni paket iki kez iptal
     * edilemedigi icin bu sayim guvenlidir.
     */
    public function packageStats(array $range): array
    {
        $created = Database::connection()->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(total_credits), 0) AS credits
             FROM member_packages
             WHERE created_at >= :start_utc AND created_at < :end_utc'
        );
        $created->execute([':start_utc' => $range['start_utc'], ':end_utc' => $range['end_utc']]);
        $createdRow = $created->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'credits' => 0];

        $cancelled = Database::connection()->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(-amount), 0) AS credits
             FROM credit_transactions
             WHERE transaction_type = 'package_cancelled'
               AND created_at >= :start_utc AND created_at < :end_utc"
        );
        $cancelled->execute([':start_utc' => $range['start_utc'], ':end_utc' => $range['end_utc']]);
        $cancelledRow = $cancelled->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'credits' => 0];

        return [
            'created' => (int) $createdRow['total'],
            'created_credits' => (int) $createdRow['credits'],
            'cancelled' => (int) $cancelledRow['total'],
            'cancelled_credits' => (int) $cancelledRow['credits'],
        ];
    }

    /**
     * Defter tipine gore donem hareketi.
     *
     * DIKKAT: net toplam "kalan kredi" DEGILDIR; yalnizca bu donemdeki
     * hareketlerin toplamidir.
     */
    public function creditBreakdown(array $range): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT transaction_type, COUNT(*) AS movements, COALESCE(SUM(amount), 0) AS amount
             FROM credit_transactions
             WHERE created_at >= :start_utc AND created_at < :end_utc
             GROUP BY transaction_type
             ORDER BY transaction_type'
        );
        $stmt->execute([':start_utc' => $range['start_utc'], ':end_utc' => $range['end_utc']]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $net = 0;

        foreach ($rows as $row) {
            $net += (int) $row['amount'];
        }

        return ['rows' => $rows, 'net' => $net];
    }

    /**
     * Egitmen bazinda dokum.
     *
     * MVP karari: YALNIZ aktif egitmenler listelenir. Pasife alinmis bir
     * egitmenin donem icindeki dersleri genel toplamlara dahildir ama bu
     * tabloda satiri olmaz.
     */
    public function adminTrainerBreakdown(array $range): array
    {
        $sql = "SELECT u.id, u.first_name, u.last_name,
                       COALESCE(les.total, 0)     AS total_lessons,
                       COALESCE(les.completed, 0) AS completed,
                       COALESCE(les.cancelled, 0) AS cancelled,
                       COALESCE(att.attended, 0)  AS attended,
                       COALESCE(att.absent, 0)    AS absent
                FROM users u
                LEFT JOIN (
                    SELECT trainer_id,
                           COUNT(*) AS total,
                           SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
                           SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
                    FROM lessons
                    WHERE start_at >= :start_les AND start_at < :end_les
                    GROUP BY trainer_id
                ) les ON les.trainer_id = u.id
                LEFT JOIN (
                    SELECT l.trainer_id,
                           SUM(CASE WHEN lm.status = 'attended' THEN 1 ELSE 0 END) AS attended,
                           SUM(CASE WHEN lm.status = 'absent'   THEN 1 ELSE 0 END) AS absent
                    FROM lesson_members lm
                    INNER JOIN lessons l ON l.id = lm.lesson_id
                    WHERE l.status <> 'cancelled'
                      AND l.start_at >= :start_att AND l.start_at < :end_att
                    GROUP BY l.trainer_id
                ) att ON att.trainer_id = u.id
                WHERE u.role = 'trainer' AND u.status = 'active'
                ORDER BY u.first_name, u.last_name";

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([
            ':start_les' => $range['start_utc'],
            ':end_les' => $range['end_utc'],
            ':start_att' => $range['start_utc'],
            ':end_att' => $range['end_utc'],
        ]);

        return array_map([$this, 'withRate'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /* ================================================================== */
    /* Ortak hesaplar                                                      */
    /* ================================================================== */

    /**
     * Katilim orani = attended / (attended + absent).
     *
     * reserved ve cancelled PAYDAYA GIRMEZ: henuz yoklamasi alinmamis veya
     * iptal edilmis kayit basari/basarisizlik sayilmaz.
     *
     * Payda 0 ise null doner ve UI "—" gosterir; 0% yaniltici olurdu.
     */
    public static function attendanceRate(int $attended, int $absent): ?float
    {
        $total = $attended + $absent;

        if ($total <= 0) {
            return null;
        }

        return round(($attended / $total) * 100, 1);
    }

    /* ================================================================== */

    private function withRate(array $row): array
    {
        $row['rate'] = self::attendanceRate((int) $row['attended'], (int) $row['absent']);

        return $row;
    }

    /**
     * lessons.status bazinda donem sayimi.
     *
     * $where sabit, kod icinde yazilmis bir ifadedir; kullanici girdisi
     * yalnizca bagli parametrelerle gelir.
     */
    private function lessonStatusCounts(string $where, array $params, array $range): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT status, COUNT(*) AS total
             FROM lessons
             WHERE ' . $where . '
               AND start_at >= :start_utc AND start_at < :end_utc
             GROUP BY status'
        );

        $stmt->execute($params + [':start_utc' => $range['start_utc'], ':end_utc' => $range['end_utc']]);

        $counts = ['active' => 0, 'completed' => 0, 'cancelled' => 0, 'total' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[$row['status']] = (int) $row['total'];
            $counts['total'] += (int) $row['total'];
        }

        return $counts;
    }

    /**
     * lesson_members.status bazinda donem sayimi (ders tarihine gore).
     *
     * IPTAL EDILMIS DERSLER HARICTIR (Phase 12): ders kurumsal olarak
     * yapilmamis sayildigi icin icindeki attended/absent kayitlari
     * operasyonel katilim oranini etkilemez. Kayitlar lesson_members'ta
     * audit olarak durmaya devam eder ve iade hareketi defterde gorunur.
     */
    private function attendanceCounts(string $where, array $params, array $range): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT lm.status, COUNT(*) AS total
             FROM lesson_members lm
             INNER JOIN lessons l ON l.id = lm.lesson_id
             WHERE " . $where . "
               AND l.status <> 'cancelled'
               AND l.start_at >= :start_utc AND l.start_at < :end_utc
             GROUP BY lm.status"
        );

        $stmt->execute($params + [':start_utc' => $range['start_utc'], ':end_utc' => $range['end_utc']]);

        $counts = ['attended' => 0, 'absent' => 0, 'cancelled' => 0, 'reserved' => 0, 'total' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[$row['status']] = (int) $row['total'];
            $counts['total'] += (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Bitis saati gecmis ama hala reserved katilimcisi olan kayitlar.
     * Otomatik absent YAPILMAZ; bu yalnizca bir hatirlaticidir.
     */
    private function pendingAttendanceCount(int $trainerId, array $range): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*)
             FROM lesson_members lm
             INNER JOIN lessons l ON l.id = lm.lesson_id
             WHERE l.trainer_id = :trainer_id
               AND l.status <> 'cancelled'
               AND lm.status = 'reserved'
               AND l.end_at < :now
               AND l.start_at >= :start_utc AND l.start_at < :end_utc"
        );

        $stmt->execute([
            ':trainer_id' => $trainerId,
            ':now' => utc_now(),
            ':start_utc' => $range['start_utc'],
            ':end_utc' => $range['end_utc'],
        ]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Egitmenin donemdeki derslerine bagli NET kredi hareketi.
     *
     * Baska egitmenin hareketi sizamaz: zincir credit_transactions ->
     * lesson_members -> lessons uzerinden kurulur ve lessons.trainer_id
     * filtresi uygulanir.
     */
    private function trainerCreditDelta(int $trainerId, array $range): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(ct.amount), 0)
             FROM credit_transactions ct
             INNER JOIN lesson_members lm ON lm.id = ct.lesson_member_id
             INNER JOIN lessons l ON l.id = lm.lesson_id
             WHERE l.trainer_id = :trainer_id
               AND ct.transaction_type IN ('lesson_attended', 'attendance_reverted')
               AND l.start_at >= :start_utc AND l.start_at < :end_utc"
        );

        $stmt->execute([
            ':trainer_id' => $trainerId,
            ':start_utc' => $range['start_utc'],
            ':end_utc' => $range['end_utc'],
        ]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Uyenin donemdeki defter toplami (created_at bazli).
     *
     * @param string[] $types
     */
    private function memberLedgerSum(int $memberId, array $range, array $types): int
    {
        $placeholders = [];
        $params = [
            ':member_id' => $memberId,
            ':start_utc' => $range['start_utc'],
            ':end_utc' => $range['end_utc'],
        ];

        // Tip listesi kod icinde sabittir; yine de parametre olarak baglanir.
        foreach (array_values($types) as $index => $type) {
            $key = ':type' . $index;
            $placeholders[] = $key;
            $params[$key] = $type;
        }

        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(amount), 0)
             FROM credit_transactions
             WHERE member_id = :member_id
               AND transaction_type IN (' . implode(', ', $placeholders) . ')
               AND created_at >= :start_utc AND created_at < :end_utc'
        );

        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    private function activeUserCount(string $role): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM users WHERE role = :role AND status = :status'
        );

        $stmt->execute([':role' => $role, ':status' => 'active']);

        return (int) $stmt->fetchColumn();
    }

    /* ================================================================== */
    /* Tarih yardimcilari                                                  */
    /* ================================================================== */

    /**
     * Yerel gun sinirlarini UTC'ye cevirir. Bitis HARIC (exclusive):
     * yerel 2026-08-31 icin sinir yerel 2026-09-01 00:00'in UTC karsiligidir.
     */
    private function buildRange(string $period, string $start, string $end): array
    {
        $startUtc = local_to_utc($start . ' 00:00');
        $endUtc = local_to_utc($this->addDays($end, 1) . ' 00:00');

        return [
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'start_utc' => (string) $startUtc,
            'end_utc' => (string) $endUtc,
            'days' => $this->dayCount($start, $end),
            'label' => business_date_full($start) . ' – ' . business_date_full($end),
        ];
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return ($date && $date->format('Y-m-d') === $value) ? $value : null;
    }

    private function monthStart(string $modifier): string
    {
        return date('Y-m-01', strtotime($modifier, strtotime(business_today())) ?: time());
    }

    private function monthEnd(string $monthStart): string
    {
        return date('Y-m-t', strtotime($monthStart) ?: time());
    }

    private function addDays(string $date, int $days): string
    {
        return date('Y-m-d', strtotime($date . ' +' . $days . ' day') ?: time());
    }

    /** Baslangic ve bitis DAHIL gun sayisi. */
    private function dayCount(string $start, string $end): int
    {
        $diff = strtotime($end) - strtotime($start);

        return (int) floor($diff / 86400) + 1;
    }
}
