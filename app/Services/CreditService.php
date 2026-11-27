<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Ders paketleri ve kredi defteri.
 *
 * Kredi hareketleri APPEND-ONLY bir defterde (credit_transactions) tutulur;
 * satirlar hicbir zaman UPDATE/DELETE edilmez. Paketlerin remaining_credits
 * degeri bu defterle tutarli sekilde guncellenir.
 *
 * TRANSACTION SOZLESMESI:
 *   - applyAttendanceTransition() CAGIRANIN actigi transaction icinde calisir
 *     (LessonService::setParticipantStatus). Kendi BEGIN/COMMIT'ini acmaz.
 *   - createPackage() ve manualAdjust() kendi BEGIN IMMEDIATE'ini yonetir.
 * SQLite ic ice transaction desteklemedigi icin bu ayrim zorunludur.
 */
class CreditService
{
    /** UI'da sunulan hazir paket boyutlari. Backend pozitif her tam sayiyi kabul eder. */
    public const PACKAGE_SIZES = [8, 12, 16];

    public const MAX_PACKAGE_SIZE = 200;

    /** Uyari esikleri: toplam kalan krediye gore. */
    public const WARNING_LOW = 3;
    public const WARNING_CRITICAL = 1;

    /** Paket son kullanma uyarisinin gosterilmeye baslandigi gun sayisi. */
    public const EXPIRY_WARNING_DAYS = 7;

    private const ATTENDED = 'attended';

    /**
     * Kullanilabilir paket predicate'i.
     *
     * Suresi gecmis paket kredi tuketiminde KULLANILMAZ ve toplam
     * kullanilabilir krediye dahil edilmez. expires_at bir business
     * date'tir; son gun dahildir.
     */
    /**
     * KULLANILABILIR paket predicate'i.
     *
     * Tek is kurali: paket aktif olmali ve suresi dolmamis olmali.
     * Raporlama katmani da (ReportService) ayni sabiti kullanir; kural
     * hicbir yerde kopyalanmaz. :today bir BUSINESS DATE'tir.
     */
    public const USABLE_PACKAGE_SQL = " status = 'active'
                             AND (expires_at IS NULL OR expires_at >= :today)";

    /** @var array<string,string> */
    private $errors = [];

    /** @var array|null Son islemde olusan kredi hareketi (UI geri bildirimi icin). */
    private $lastMovement;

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
     * @return array|null ['delta' => int, 'remaining' => int] veya null (hareket yok)
     */
    public function lastMovement(): ?array
    {
        return $this->lastMovement;
    }

    /* ================================================================== */
    /* Okuma                                                               */
    /* ================================================================== */

    /**
     * KULLANILABILIR paketler, tuketim sirasinda (en eski once).
     * Suresi gecmis paketler bu listeye girmez.
     */
    public function activePackages(int $memberId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM member_packages
             WHERE member_id = :member_id AND' . self::USABLE_PACKAGE_SQL . '
             ORDER BY started_at ASC, id ASC'
        );

        $stmt->execute([':member_id' => $memberId, ':today' => business_today()]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Toplam kullanilabilir kredi = KULLANILABILIR paketlerin remaining toplami.
     * Suresi gecmis paketin kredisi bu toplama DAHIL DEGILDIR.
     */
    public function totalRemaining(int $memberId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(remaining_credits), 0) FROM member_packages
             WHERE member_id = :member_id AND' . self::USABLE_PACKAGE_SQL
        );

        $stmt->execute([':member_id' => $memberId, ':today' => business_today()]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Paketin GORUNEN durumu.
     *
     * NOT: member_packages.status kolonu {active, completed, cancelled}
     * degerlerini tutar. "expired" ayri bir kolon degeri DEGIL, expires_at
     * uzerinden TURETILEN bir durumdur (bkz. rapor: CHECK constraint
     * rebuild'i credit_transactions.package_id degerlerini silecegi icin
     * tercih edilmedi).
     */
    public function packageState(array $package): string
    {
        if ($package['status'] === 'cancelled') {
            return 'cancelled';
        }

        if ($package['status'] === 'completed') {
            return 'completed';
        }

        if (!empty($package['expires_at']) && $package['expires_at'] < business_today()) {
            return 'expired';
        }

        return 'active';
    }

    /**
     * Paketin bitisine kalan gun. Bitis tarihi yoksa null.
     */
    public function daysUntilExpiry(array $package): ?int
    {
        if (empty($package['expires_at'])) {
            return null;
        }

        $today = new \DateTimeImmutable(business_today());
        $expires = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $package['expires_at']);

        if (!$expires) {
            return null;
        }

        return (int) $today->diff($expires)->format('%r%a');
    }

    /**
     * Yakinda suresi dolacak KULLANILABILIR paket (uyari icin).
     */
    public function expiringSoon(int $memberId, int $days = self::EXPIRY_WARNING_DAYS): ?array
    {
        foreach ($this->activePackages($memberId) as $package) {
            $left = $this->daysUntilExpiry($package);

            if ($left !== null && $left <= $days) {
                $package['days_left'] = $left;

                return $package;
            }
        }

        return null;
    }

    /**
     * Kredi durumu view model'i (kart, rozet ve uyarilar icin).
     */
    public function summaryFor(int $memberId): array
    {
        $remaining = $this->totalRemaining($memberId);
        $packages = $this->activePackages($memberId);

        return [
            'remaining' => $remaining,
            'active_packages' => count($packages),
            'latest_package' => $this->latestPackage($memberId),
            'level' => $this->warningLevel($remaining),
        ];
    }

    /**
     * empty | critical | low | normal
     */
    public function warningLevel(int $remaining): string
    {
        if ($remaining <= 0) {
            return 'empty';
        }

        if ($remaining <= self::WARNING_CRITICAL) {
            return 'critical';
        }

        if ($remaining <= self::WARNING_LOW) {
            return 'low';
        }

        return 'normal';
    }

    public function latestPackage(int $memberId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM member_packages
             WHERE member_id = :member_id
             ORDER BY started_at DESC, id DESC
             LIMIT 1'
        );

        $stmt->execute([':member_id' => $memberId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function packageHistory(int $memberId, int $limit = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM member_packages
             WHERE member_id = :member_id
             ORDER BY started_at DESC, id DESC
             LIMIT :limit'
        );

        $stmt->bindValue(':member_id', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Kredi defteri (append-only, en yeni ustte).
     */
    public function transactionHistory(int $memberId, int $limit = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ct.*, l.title AS lesson_title, l.lesson_type,
                    p.package_size
             FROM credit_transactions ct
             LEFT JOIN lessons l ON l.id = ct.lesson_id
             LEFT JOIN member_packages p ON p.id = ct.package_id
             WHERE ct.member_id = :member_id
             ORDER BY ct.id DESC
             LIMIT :limit'
        );

        $stmt->bindValue(':member_id', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Trainer dashboard uyarilari: kredisi azalan ATANMIS uyeler.
     * Atanmamis uyeler bu sorguya hicbir kosulda girmez.
     */
    public function lowCreditMembersForTrainer(int $trainerId, int $threshold = self::WARNING_LOW, int $limit = 5): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.first_name, u.last_name,
                    COALESCE((SELECT SUM(mp.remaining_credits) FROM member_packages mp
                              WHERE mp.member_id = u.id AND mp.status = :pkg_status
                                AND (mp.expires_at IS NULL OR mp.expires_at >= :today)), 0) AS remaining
             FROM trainer_members tm
             INNER JOIN users u ON u.id = tm.member_id
             WHERE tm.trainer_id = :trainer_id
               AND tm.status = :status
               AND u.role = :role
               AND u.status = :user_status
               AND (tm.start_date IS NULL OR date(tm.start_date) <= date(:today))
               AND (tm.end_date IS NULL OR date(tm.end_date) >= date(:today))
             ORDER BY remaining ASC, u.first_name ASC
             LIMIT :limit'
        );

        $stmt->bindValue(':trainer_id', $trainerId, PDO::PARAM_INT);
        $stmt->bindValue(':pkg_status', 'active');
        $stmt->bindValue(':status', 'active');
        $stmt->bindValue(':role', 'member');
        $stmt->bindValue(':user_status', 'active');
        $stmt->bindValue(':today', business_today());
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_filter($rows, function ($row) use ($threshold) {
            return (int) $row['remaining'] <= $threshold;
        }));
    }

    /* ================================================================== */
    /* Paket olusturma                                                     */
    /* ================================================================== */

    /**
     * Paket + "package_created" defter kaydi TEK transaction icinde yazilir.
     *
     * @return int|null Paket id'si, hata varsa null.
     */
    public function createPackage(int $memberId, array $input): ?int
    {
        $this->errors = [];
        $this->lastMovement = null;

        $size = trim((string) ($input['package_size'] ?? ''));

        if ($size === '' || !ctype_digit($size) || (int) $size <= 0) {
            $this->errors['package_size'] = t('Paket büyüklüğü pozitif bir tam sayı olmalıdır.');

            return null;
        }

        $size = (int) $size;

        if ($size > self::MAX_PACKAGE_SIZE) {
            $this->errors['package_size'] = t('Paket büyüklüğü en fazla ') . self::MAX_PACKAGE_SIZE . t(' olabilir.');

            return null;
        }

        $expiresAt = trim((string) ($input['expires_at'] ?? ''));

        if ($expiresAt !== '' && !$this->isBusinessDate($expiresAt)) {
            $this->errors['expires_at'] = t('Bitiş tarihi geçerli olmalıdır (YYYY-AA-GG).');

            return null;
        }

        $notes = trim((string) ($input['notes'] ?? ''));

        $pdo = Database::connection();
        $open = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $open = true;

            $packageId = $this->insertPackage($memberId, $size, $size, [
                'expires_at' => $expiresAt === '' ? null : $expiresAt,
                'notes' => $notes === '' ? null : $notes,
            ]);

            $this->recordTransaction([
                'member_id' => $memberId,
                'package_id' => $packageId,
                'amount' => $size,
                'transaction_type' => 'package_created',
                'description' => $size . ' derslik paket tanımlandı.',
            ]);

            $pdo->exec('COMMIT');

            $this->lastMovement = ['delta' => $size, 'remaining' => $this->totalRemaining($memberId)];

            return $packageId;
        } catch (Throwable $e) {
            $this->rollbackQuietly($open);
            $this->errors['general'] = t('Paket oluşturulamadı. Lütfen tekrar deneyin.');

            return null;
        }
    }

    /* ================================================================== */
    /* Paket iptali                                                        */
    /* ================================================================== */

    /**
     * Paketi iptal eder ve kullanilmayan krediyi defterde kapatir.
     *
     * Kurallar:
     *   - paket bu uyeye ait olmali
     *   - completed / cancelled / expired paket iptal edilemez
     *   - kalan kredi 0'a cekilir, defterde -remaining kaydi olusur
     *
     * Geri alma YOKTUR; yanlis iptalde yeni paket veya manuel duzeltme gerekir.
     * Paket + defter tek transaction icinde yazilir.
     */
    public function cancelPackage(int $memberId, int $packageId): bool
    {
        $this->errors = [];
        $this->lastMovement = null;

        $pdo = Database::connection();
        $open = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $open = true;

            $stmt = $pdo->prepare(
                'SELECT * FROM member_packages WHERE id = :id AND member_id = :member_id LIMIT 1'
            );
            $stmt->execute([':id' => $packageId, ':member_id' => $memberId]);
            $package = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$package) {
                $pdo->exec('ROLLBACK');
                $this->errors['general'] = t('Paket bulunamadı.');

                return false;
            }

            $state = $this->packageState($package);

            if ($state !== 'active') {
                $pdo->exec('ROLLBACK');

                $labels = [
                    'completed' => t('Tamamlanmış paket iptal edilemez.'),
                    'cancelled' => t('Bu paket zaten iptal edilmiş.'),
                    'expired' => t('Süresi dolmuş paket iptal edilemez.'),
                ];

                $this->errors['general'] = $labels[$state] ?? t('Bu paket iptal edilemez.');

                return false;
            }

            $remaining = (int) $package['remaining_credits'];

            $pdo->prepare(
                'UPDATE member_packages
                 SET remaining_credits = 0, status = :status, updated_at = :updated_at
                 WHERE id = :id'
            )->execute([':status' => 'cancelled', ':updated_at' => utc_now(), ':id' => $packageId]);

            // Defterde kapanis kaydi: kullanilmayan kredi acikca dusulur.
            $this->recordTransaction([
                'member_id' => $memberId,
                'package_id' => $packageId,
                'amount' => -$remaining,
                'transaction_type' => 'package_cancelled',
                'description' => 'Paket iptal edildi. Kullanılmayan ' . $remaining . ' kredi kapatıldı.',
            ]);

            $pdo->exec('COMMIT');

            $this->lastMovement = ['delta' => -$remaining, 'remaining' => $this->totalRemaining($memberId)];

            return true;
        } catch (Throwable $e) {
            $this->rollbackQuietly($open);
            $this->errors['general'] = t('Paket iptal edilemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /* ================================================================== */
    /* Manuel duzeltme                                                     */
    /* ================================================================== */

    /**
     * Manuel +1 / -1.
     *
     * +1 : en YENI aktif pakete eklenir (total ve remaining +1).
     *      Aktif paket yoksa 1 kredilik duzeltme paketi olusturulur.
     * -1 : en ESKI kullanilabilir aktif paketten dusulur. Kredi yoksa reddedilir.
     */
    public function manualAdjust(int $memberId, int $delta): bool
    {
        $this->errors = [];
        $this->lastMovement = null;

        if ($delta !== 1 && $delta !== -1) {
            $this->errors['general'] = t('Geçersiz kredi düzeltmesi.');

            return false;
        }

        $pdo = Database::connection();
        $open = false;

        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $open = true;

            if ($delta === 1) {
                $package = $this->newestActivePackage($memberId);

                if ($package === null) {
                    $packageId = $this->insertPackage($memberId, 1, 1, [
                        'notes' => 'Manuel kredi düzeltmesi.',
                    ]);
                } else {
                    $packageId = (int) $package['id'];

                    $pdo->prepare(
                        'UPDATE member_packages
                         SET total_credits = total_credits + 1,
                             remaining_credits = remaining_credits + 1,
                             updated_at = :updated_at
                         WHERE id = :id'
                    )->execute([':updated_at' => utc_now(), ':id' => $packageId]);
                }

                $this->recordTransaction([
                    'member_id' => $memberId,
                    'package_id' => $packageId,
                    'amount' => 1,
                    'transaction_type' => 'manual_add',
                    'description' => 'Manuel kredi eklendi.',
                ]);
            } else {
                $package = $this->oldestConsumablePackage($memberId);

                if ($package === null) {
                    $pdo->exec('ROLLBACK');
                    $this->errors['general'] = t('Üyenin kullanılabilir ders kredisi bulunmuyor.');

                    return false;
                }

                $packageId = (int) $package['id'];
                $this->decrementPackage($packageId);

                $this->recordTransaction([
                    'member_id' => $memberId,
                    'package_id' => $packageId,
                    'amount' => -1,
                    'transaction_type' => 'manual_subtract',
                    'description' => 'Manuel kredi düşüldü.',
                ]);
            }

            $pdo->exec('COMMIT');

            $this->lastMovement = ['delta' => $delta, 'remaining' => $this->totalRemaining($memberId)];

            return true;
        } catch (Throwable $e) {
            $this->rollbackQuietly($open);
            $this->errors['general'] = t('Kredi güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /* ================================================================== */
    /* Katilim gecisi — kredi motoru                                       */
    /* ================================================================== */

    /**
     * Katilim durumu degisiminin kredi karsiligini uygular.
     *
     * DIKKAT: Bu metot CAGIRANIN transaction'i icinde calisir; kendi
     * BEGIN/COMMIT'ini acmaz. Hata durumunda false doner ve caginin
     * tamami rollback edilmelidir.
     *
     * Kural: attended DISINDAN attended'a gecis -1, attended'DAN cikis +1,
     * diger tum gecisler 0. Ayni durumda kalmak da 0'dir.
     *
     * Idempotans: gercek hareket defterden dogrulanir — ayni katilim kaydi
     * icin ikinci kez "attended" gelirse tekrar dusum YAPILMAZ.
     */
    public function applyAttendanceTransition(
        int $lessonMemberId,
        int $memberId,
        int $lessonId,
        string $currentStatus,
        string $newStatus,
        string $lessonTitle = ''
    ): bool {
        $this->errors = [];
        $this->lastMovement = null;

        $wasAttended = $currentStatus === self::ATTENDED;
        $willAttend = $newStatus === self::ATTENDED;

        if ($wasAttended === $willAttend) {
            return true; // Kredi hareketi yok.
        }

        $charged = $this->isChargedFor($lessonMemberId);

        if ($willAttend) {
            // Defter zaten dusulmus diyorsa tekrar dusme (duplicate koruma).
            if ($charged) {
                return true;
            }

            return $this->chargeAttendance($lessonMemberId, $memberId, $lessonId, $lessonTitle);
        }

        // attended -> attended disi: yalniz gercekten dusulmusse iade et.
        if (!$charged) {
            return true;
        }

        return $this->revertAttendance($lessonMemberId, $memberId, $lessonId, $lessonTitle);
    }

    /**
     * Bu katilim kaydi icin kredi su an dusulmus mu?
     * Defterin net toplami -1 ise dusulmus, 0 ise dusulmemis/iade edilmistir.
     */
    public function isChargedFor(int $lessonMemberId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM credit_transactions
             WHERE lesson_member_id = :lesson_member_id
               AND transaction_type IN (:charge, :revert)'
        );

        $stmt->execute([
            ':lesson_member_id' => $lessonMemberId,
            ':charge' => 'lesson_attended',
            ':revert' => 'attendance_reverted',
        ]);

        return (int) $stmt->fetchColumn() < 0;
    }

    /**
     * En eski kullanilabilir aktif paketten 1 kredi duser.
     */
    private function chargeAttendance(int $lessonMemberId, int $memberId, int $lessonId, string $lessonTitle): bool
    {
        $package = $this->oldestConsumablePackage($memberId);

        if ($package === null) {
            // Kredi yoksa katilim ATTENDED yapilamaz — admin dahil bypass yok.
            $this->errors['status'] = t('Üyenin kullanılabilir ders kredisi bulunmuyor.');

            return false;
        }

        $packageId = (int) $package['id'];
        $this->decrementPackage($packageId);

        $this->recordTransaction([
            'member_id' => $memberId,
            'package_id' => $packageId,
            'lesson_id' => $lessonId,
            'lesson_member_id' => $lessonMemberId,
            'amount' => -1,
            'transaction_type' => 'lesson_attended',
            'description' => $lessonTitle !== '' ? $lessonTitle . ' — Geldi' : 'Derse katıldı.',
        ]);

        $this->lastMovement = ['delta' => -1, 'remaining' => $this->totalRemaining($memberId)];

        return true;
    }

    /**
     * Krediyi DUSULDUGU pakete geri ekler.
     *
     * Iade baska bir pakete gitmez: orijinal paket, ilgili katilim kaydinin
     * son 'lesson_attended' defter satirindan bulunur. Paket bu arada
     * completed olduysa ve kredi geri geldiyse tekrar active yapilir.
     */
    private function revertAttendance(int $lessonMemberId, int $memberId, int $lessonId, string $lessonTitle): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT package_id FROM credit_transactions
             WHERE lesson_member_id = :lesson_member_id AND transaction_type = :type
             ORDER BY id DESC LIMIT 1'
        );

        $stmt->execute([':lesson_member_id' => $lessonMemberId, ':type' => 'lesson_attended']);
        $packageId = $stmt->fetchColumn();

        if ($packageId === false || $packageId === null) {
            // Defterde dusum var ama paket bulunamiyor (paket silinmis olabilir).
            $this->errors['status'] = t('Kredi iadesi için ilgili paket bulunamadı.');

            return false;
        }

        $packageId = (int) $packageId;

        Database::connection()->prepare(
            'UPDATE member_packages
             SET remaining_credits = remaining_credits + 1,
                 status = CASE WHEN status = :completed THEN :active ELSE status END,
                 updated_at = :updated_at
             WHERE id = :id'
        )->execute([
            ':completed' => 'completed',
            ':active' => 'active',
            ':updated_at' => utc_now(),
            ':id' => $packageId,
        ]);

        $this->recordTransaction([
            'member_id' => $memberId,
            'package_id' => $packageId,
            'lesson_id' => $lessonId,
            'lesson_member_id' => $lessonMemberId,
            'amount' => 1,
            'transaction_type' => 'attendance_reverted',
            'description' => $lessonTitle !== '' ? $lessonTitle . ' — Katılım geri alındı' : 'Katılım geri alındı.',
        ]);

        $this->lastMovement = ['delta' => 1, 'remaining' => $this->totalRemaining($memberId)];

        return true;
    }

    /* ================================================================== */
    /* Paket secimi ve yardimcilar                                         */
    /* ================================================================== */

    /**
     * Tuketim sirasi: en ESKI aktif paket once (package stacking).
     */
    private function oldestConsumablePackage(int $memberId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM member_packages
             WHERE member_id = :member_id AND remaining_credits > 0 AND' . self::USABLE_PACKAGE_SQL . '
             ORDER BY started_at ASC, id ASC
             LIMIT 1'
        );

        $stmt->execute([':member_id' => $memberId, ':today' => business_today()]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function newestActivePackage(int $memberId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM member_packages
             WHERE member_id = :member_id AND' . self::USABLE_PACKAGE_SQL . '
             ORDER BY started_at DESC, id DESC
             LIMIT 1'
        );

        $stmt->execute([':member_id' => $memberId, ':today' => business_today()]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * 1 kredi duser; paket bitince status = completed olur.
     */
    private function decrementPackage(int $packageId): void
    {
        Database::connection()->prepare(
            'UPDATE member_packages
             SET remaining_credits = remaining_credits - 1,
                 status = CASE WHEN remaining_credits - 1 <= 0 THEN :completed ELSE status END,
                 updated_at = :updated_at
             WHERE id = :id AND remaining_credits > 0'
        )->execute([
            ':completed' => 'completed',
            ':updated_at' => utc_now(),
            ':id' => $packageId,
        ]);
    }

    private function insertPackage(int $memberId, int $size, int $credits, array $extra = []): int
    {
        Database::connection()->prepare(
            'INSERT INTO member_packages
                (member_id, package_size, total_credits, remaining_credits, started_at, expires_at, status, notes, updated_at)
             VALUES
                (:member_id, :package_size, :total_credits, :remaining_credits, :started_at, :expires_at, :status, :notes, :updated_at)'
        )->execute([
            ':member_id' => $memberId,
            ':package_size' => $size,
            ':total_credits' => $credits,
            ':remaining_credits' => $credits,
            ':started_at' => business_today(),
            ':expires_at' => $extra['expires_at'] ?? null,
            ':status' => 'active',
            ':notes' => $extra['notes'] ?? null,
            ':updated_at' => utc_now(),
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /**
     * Defter kaydi. Yalniz INSERT — mevcut satirlar degistirilmez.
     */
    private function recordTransaction(array $row): void
    {
        Database::connection()->prepare(
            'INSERT INTO credit_transactions
                (member_id, package_id, lesson_id, lesson_member_id, amount, transaction_type, description, created_at)
             VALUES
                (:member_id, :package_id, :lesson_id, :lesson_member_id, :amount, :transaction_type, :description, :created_at)'
        )->execute([
            ':member_id' => $row['member_id'],
            ':package_id' => $row['package_id'] ?? null,
            ':lesson_id' => $row['lesson_id'] ?? null,
            ':lesson_member_id' => $row['lesson_member_id'] ?? null,
            ':amount' => $row['amount'],
            ':transaction_type' => $row['transaction_type'],
            ':description' => $row['description'] ?? null,
            ':created_at' => utc_now(),
        ]);
    }

    private function isBusinessDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value;
    }

    private function rollbackQuietly(bool $open): void
    {
        if (!$open) {
            return;
        }

        try {
            Database::connection()->exec('ROLLBACK');
        } catch (Throwable $ignored) {
            // Zaten kapanmis transaction.
        }
    }
}
