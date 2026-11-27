<?php

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * KISISEL notlar (notes tablosu).
 *
 * Bu domain TAMAMEN owner-private'dir: bir notu yalnizca yazan kullanici
 * gorebilir ve duzenleyebilir. Trainer kendisine atanmis uyenin kisisel
 * notlarini goremez; admin de sessiz bypass ile goremez. Privacy yaklasimi
 * calendar_events (Phase 6) ile aynidir.
 *
 * Trainer'in uye HAKKINDA tuttugu profesyonel notlar bu tabloda DEGIL,
 * trainer_member_notes tablosunda ve TrainerNoteService icinde tutulur.
 * Iki domain hicbir sorguda birlestirilmez.
 *
 * Tarih standardi (Phase 2.1): note_date bir BUSINESS DATE'tir
 * (YYYY-MM-DD, Europe/Istanbul), UTC'ye cevrilmez.
 */
class NoteService
{
    public const MAX_TITLE = 150;
    public const MAX_CONTENT = 5000;

    /** Liste kartinda gosterilen kisa onizleme uzunlugu. */
    public const PREVIEW_LENGTH = 120;

    /** Dashboard gibi ozet alanlarda cekilen kayit sayisi. */
    public const RECENT_LIMIT = 3;

    /**
     * Sabit siralama: once sabitlenmis notlar, sonra tarih, sonra id.
     * Ayni note_date'e sahip notlarda id tie-breaker gorevi gorur.
     */
    private const ORDER = ' ORDER BY is_pinned DESC, note_date DESC, id DESC';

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
    /* Okuma — her zaman user_id filtresiyle                               */
    /* ================================================================== */

    /**
     * Kullanicinin kendi notlari. $query verilirse baslik/icerikte arar.
     *
     * user_id filtresi SQL'in parcasidir; cagiran taraf bunu atlayamaz.
     */
    public function forUser(int $userId, ?string $query = null): array
    {
        $sql = 'SELECT * FROM notes WHERE user_id = :user_id';
        $params = [':user_id' => $userId];

        $query = trim((string) $query);

        if ($query !== '') {
            // LIKE joker karakterleri kullanici girdisinde literal kabul edilir.
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);

            $sql .= " AND (title LIKE :q ESCAPE '\\' OR content LIKE :q ESCAPE '\\')";
            $params[':q'] = '%' . $escaped . '%';
        }

        $stmt = Database::connection()->prepare($sql . self::ORDER);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tek not. Sahiplik BURADA dogrulanmaz; cagiran isOwner() kullanir.
     * Boylece "yok" ile "baskasinin" ayrimi controller'da yapilabilir.
     */
    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM notes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function isOwner(array $note, int $userId): bool
    {
        return (int) $note['user_id'] === $userId;
    }

    /**
     * Dashboard/ozet icin son notlar.
     */
    public function recentFor(int $userId, int $limit = self::RECENT_LIMIT): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM notes WHERE user_id = :user_id' . self::ORDER . ' LIMIT :limit'
        );

        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Dashboard'da gosterilen TEK sabit not. Yoksa null.
     */
    public function pinnedFor(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM notes
             WHERE user_id = :user_id AND is_pinned = 1
             ORDER BY note_date DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function countFor(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM notes WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /* ================================================================== */
    /* Yazma                                                               */
    /* ================================================================== */

    /**
     * Yeni kisisel not.
     *
     * $userId HER ZAMAN Auth::id()'den gelir; $input icindeki olasi
     * user_id alani okunmaz bile.
     *
     * @return int|null Not id'si, hata varsa null.
     */
    public function create(array $input, int $userId): ?int
    {
        $data = $this->validate($input);

        if ($data === null) {
            return null;
        }

        try {
            $pdo = Database::connection();

            $stmt = $pdo->prepare(
                'INSERT INTO notes (user_id, title, content, note_date, is_pinned, updated_at)
                 VALUES (:user_id, :title, :content, :note_date, :is_pinned, :updated_at)'
            );

            $stmt->execute([
                ':user_id' => $userId,
                ':title' => $data['title'],
                ':content' => $data['content'],
                ':note_date' => $data['note_date'],
                ':is_pinned' => $data['is_pinned'],
                ':updated_at' => utc_now(),
            ]);

            return (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            $this->errors['general'] = t('Not kaydedilemedi. Lütfen tekrar deneyin.');

            return null;
        }
    }

    /**
     * Var olan notu gunceller.
     *
     * Sahiplik controller'da dogrulanir; yine de UPDATE user_id ile
     * sinirlandirilir — savunma tek katmana birakilmaz.
     */
    public function update(int $id, array $input, int $userId): bool
    {
        $data = $this->validate($input);

        if ($data === null) {
            return false;
        }

        try {
            $stmt = Database::connection()->prepare(
                'UPDATE notes
                 SET title = :title, content = :content, note_date = :note_date,
                     is_pinned = :is_pinned, updated_at = :updated_at
                 WHERE id = :id AND user_id = :user_id'
            );

            $stmt->execute([
                ':title' => $data['title'],
                ':content' => $data['content'],
                ':note_date' => $data['note_date'],
                ':is_pinned' => $data['is_pinned'],
                ':updated_at' => utc_now(),
                ':id' => $id,
                ':user_id' => $userId,
            ]);

            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Not güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Sabitle / sabiti kaldir. Diger alanlara dokunmaz.
     */
    public function setPinned(int $id, int $userId, bool $pinned): bool
    {
        try {
            $stmt = Database::connection()->prepare(
                'UPDATE notes SET is_pinned = :is_pinned, updated_at = :updated_at
                 WHERE id = :id AND user_id = :user_id'
            );

            $stmt->execute([
                ':is_pinned' => $pinned ? 1 : 0,
                ':updated_at' => utc_now(),
                ':id' => $id,
                ':user_id' => $userId,
            ]);

            return $stmt->rowCount() > 0;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Not güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /* ================================================================== */

    /**
     * @return array|null Temizlenmis veri, hata varsa null.
     */
    private function validate(array $input): ?array
    {
        $this->errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        $content = trim((string) ($input['content'] ?? ''));

        if ($title === '') {
            $this->errors['title'] = t('Başlık zorunludur.');
        } elseif (mb_strlen($title) > self::MAX_TITLE) {
            $this->errors['title'] = t('Başlık en fazla ') . self::MAX_TITLE . t(' karakter olabilir.');
        }

        if ($content === '') {
            $this->errors['content'] = t('Not içeriği zorunludur.');
        } elseif (mb_strlen($content) > self::MAX_CONTENT) {
            $this->errors['content'] = t('Not en fazla ') . self::MAX_CONTENT . t(' karakter olabilir.');
        }

        $noteDate = $this->validateDate($input['note_date'] ?? null);

        if ($this->errors) {
            return null;
        }

        return [
            'title' => $title,
            'content' => $content,
            'note_date' => $noteDate,
            // Checkbox gonderilmediginde 0; beklenmeyen deger her zaman 0'a duser.
            'is_pinned' => (string) ($input['is_pinned'] ?? '0') === '1' ? 1 : 0,
        ];
    }

    /**
     * Urun karari: not bir hatirlatici DEGILDIR, bu yuzden GELECEK tarihli
     * kisisel not olusturulabilir. (Olcum/beslenme kayitlarindan farkli.)
     */
    private function validateDate($value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return business_today();
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            $this->errors['note_date'] = t('Tarih geçerli olmalıdır (YYYY-AA-GG).');

            return business_today();
        }

        return $value;
    }
}
