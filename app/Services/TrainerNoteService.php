<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * PT NOTLARI (trainer_member_notes tablosu).
 *
 * Trainer'in kendisine atanmis uye HAKKINDA tuttugu profesyonel notlardir.
 * Uye bu notlari HICBIR ekranda goremez — internal trainer notes.
 *
 * Kullanicinin kendi kisisel notlari bu domainde DEGIL, notes tablosunda ve
 * NoteService icinde tutulur. Iki domain hicbir sorguda birlestirilmez.
 *
 * Yetki modeli (Phase 9 karari):
 *   - Trainer: yalniz KENDI yazdigi notlari gorur ve duzenler. Uyeye erisim
 *     yetkisi (assignment) tek basina not erisimi icin YETERLI DEGILDIR;
 *     her sorgu ayrica trainer_id = Auth::id() tasir. Boylece ayni uyeye
 *     atanmis ikinci bir egitmen digerinin notlarini goremez.
 *   - Admin: tum PT notlarini SALT OKUNUR gorur, yazamaz/duzenleyemez.
 *     Boylece not yazarinin kimligi hicbir zaman bozulmaz.
 *   - Uye: erisemez.
 *
 * Atama pasiflesirse notlar DB'de KORUNUR; trainer uye detayina
 * eremedigi icin notlarina da eremez, admin gecmis olarak gormeye devam eder.
 */
class TrainerNoteService
{
    public const MAX_NOTE = 5000;

    /** Uye detayinda gosterilen son not sayisi. */
    public const RECENT_LIMIT = 3;

    /** Liste/ozet kartinda gosterilen kisa onizleme uzunlugu. */
    public const PREVIEW_LENGTH = 140;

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
    /* Okuma — trainer (yalniz kendi notlari)                              */
    /* ================================================================== */

    /**
     * Bir egitmenin bir uye hakkindaki notlari.
     *
     * trainer_id + member_id filtresi SQL'in parcasidir; cagiran taraf
     * yalniz member_id vererek baska egitmenin notlarina ulasamaz.
     */
    public function forTrainerMember(int $trainerId, int $memberId, ?int $limit = null): array
    {
        $sql = 'SELECT * FROM trainer_member_notes
                WHERE trainer_id = :trainer_id AND member_id = :member_id
                ORDER BY created_at DESC, id DESC';

        $stmt = Database::connection()->prepare($limit === null ? $sql : $sql . ' LIMIT :limit');
        $stmt->bindValue(':trainer_id', $trainerId, PDO::PARAM_INT);
        $stmt->bindValue(':member_id', $memberId, PDO::PARAM_INT);

        if ($limit !== null) {
            $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ================================================================== */
    /* Okuma — admin (salt okunur, tum egitmenler)                         */
    /* ================================================================== */

    /**
     * Uye hakkindaki TUM PT notlari, yazar adiyla birlikte.
     *
     * YALNIZ admin baglaminda cagrilmalidir; trainer akisinda kullanilmaz.
     */
    public function forMember(int $memberId, ?int $limit = null): array
    {
        $sql = 'SELECT n.*, u.first_name AS trainer_first_name, u.last_name AS trainer_last_name
                FROM trainer_member_notes n
                INNER JOIN users u ON u.id = n.trainer_id
                WHERE n.member_id = :member_id
                ORDER BY n.created_at DESC, n.id DESC';

        $stmt = Database::connection()->prepare($limit === null ? $sql : $sql . ' LIMIT :limit');
        $stmt->bindValue(':member_id', $memberId, PDO::PARAM_INT);

        if ($limit !== null) {
            $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tek not. Yazarlik BURADA dogrulanmaz; cagiran isAuthor() kullanir.
     */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM trainer_member_notes WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Not hem bu egitmene hem de bu uyeye mi ait?
     *
     * Iki kosul birlikte kontrol edilir: baska uyenin baglamindan gonderilen
     * gecerli bir note id'si de reddedilir.
     */
    public function isAuthor(array $note, int $trainerId, ?int $memberId = null): bool
    {
        if ((int) $note['trainer_id'] !== $trainerId) {
            return false;
        }

        return $memberId === null || (int) $note['member_id'] === $memberId;
    }

    public function countForTrainerMember(int $trainerId, int $memberId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM trainer_member_notes
             WHERE trainer_id = :trainer_id AND member_id = :member_id'
        );
        $stmt->execute([':trainer_id' => $trainerId, ':member_id' => $memberId]);

        return (int) $stmt->fetchColumn();
    }

    public function countForMember(int $memberId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM trainer_member_notes WHERE member_id = :member_id'
        );
        $stmt->execute([':member_id' => $memberId]);

        return (int) $stmt->fetchColumn();
    }

    /* ================================================================== */
    /* Yazma — yalniz not sahibi egitmen                                   */
    /* ================================================================== */

    /**
     * $trainerId HER ZAMAN Auth::id()'den gelir; request'ten kabul edilmez.
     *
     * @return int|null Not id'si, hata varsa null.
     */
    public function create(int $trainerId, int $memberId, array $input): ?int
    {
        $note = $this->validate($input);

        if ($note === null) {
            return null;
        }

        try {
            $pdo = Database::connection();

            $stmt = $pdo->prepare(
                'INSERT INTO trainer_member_notes (trainer_id, member_id, note, updated_at)
                 VALUES (:trainer_id, :member_id, :note, :updated_at)'
            );

            $stmt->execute([
                ':trainer_id' => $trainerId,
                ':member_id' => $memberId,
                ':note' => $note,
                ':updated_at' => utc_now(),
            ]);

            return (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            $this->errors['general'] = t('Not kaydedilemedi. Lütfen tekrar deneyin.');

            return null;
        }
    }

    /**
     * Notu gunceller. UPDATE ayrica trainer_id ile sinirlandirilir; boylece
     * controller kontrolu atlansa bile baska egitmenin notu degistirilemez.
     *
     * Concurrency (Phase 9 karari): notlar icin optimistic locking YOKTUR,
     * son yazan kazanir.
     */
    public function update(int $noteId, int $trainerId, array $input): bool
    {
        $note = $this->validate($input);

        if ($note === null) {
            return false;
        }

        try {
            $stmt = Database::connection()->prepare(
                'UPDATE trainer_member_notes
                 SET note = :note, updated_at = :updated_at
                 WHERE id = :id AND trainer_id = :trainer_id'
            );

            $stmt->execute([
                ':note' => $note,
                ':updated_at' => utc_now(),
                ':id' => $noteId,
                ':trainer_id' => $trainerId,
            ]);

            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Not güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /* ================================================================== */

    private function validate(array $input): ?string
    {
        $this->errors = [];

        $note = trim((string) ($input['note'] ?? ''));

        if ($note === '') {
            $this->errors['note'] = t('Not içeriği zorunludur.');
        } elseif (mb_strlen($note) > self::MAX_NOTE) {
            $this->errors['note'] = t('Not en fazla ') . self::MAX_NOTE . t(' karakter olabilir.');
        }

        return $this->errors ? null : $note;
    }
}
