<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Vucut olcumu takibi.
 *
 * MVP kapsami: bir uye + bir gun = en fazla BIR olcum kaydi
 * (009_body_measurement_unique_date.sql).
 *
 * Tarih standardi (Phase 2.1): measurement_date bir BUSINESS DATE'tir
 * (YYYY-MM-DD, Europe/Istanbul). UTC timestamp'e cevrilmez.
 *
 * Bu fazda grafik, BMI/ideal kilo hesabi veya saglik yorumu YOKTUR;
 * yalniz mutlak fark (delta) hesaplanir.
 */
class MeasurementService
{
    /**
     * Olcum alanlari: etiket, birim ve teknik sinirlar.
     *
     * Sinirlar urun dogrulugu icin degil, hatali/zararli veri girisini
     * engellemek icindir. Tum alanlar opsiyoneldir; en az biri dolu olmalidir.
     */
    public const FIELDS = [
        'weight' => ['label' => 'Kilo', 'unit' => 'kg', 'min' => 1, 'max' => 500],
        'body_fat' => ['label' => 'Yağ oranı', 'unit' => '%', 'min' => 0, 'max' => 100],
        'muscle_mass' => ['label' => 'Kas kütlesi', 'unit' => 'kg', 'min' => 0, 'max' => 300],
        'chest' => ['label' => 'Göğüs', 'unit' => 'cm', 'min' => 1, 'max' => 400],
        'waist' => ['label' => 'Bel', 'unit' => 'cm', 'min' => 1, 'max' => 400],
        'hip' => ['label' => 'Kalça', 'unit' => 'cm', 'min' => 1, 'max' => 400],
        'arm' => ['label' => 'Kol', 'unit' => 'cm', 'min' => 1, 'max' => 250],
        'leg' => ['label' => 'Bacak', 'unit' => 'cm', 'min' => 1, 'max' => 250],
    ];

    /** Dashboard ve ozet ekranlarinda fark gosterilen alanlar. */
    public const DELTA_FIELDS = ['weight', 'body_fat', 'muscle_mass'];

    public const MAX_NOTES = 500;
    public const HISTORY_LIMIT = 30;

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
    /* Okuma                                                               */
    /* ================================================================== */

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM body_measurements WHERE id = :id LIMIT 1'
        );

        $stmt->execute([':id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Olcum gizlilik kurali: yalniz kaydin sahibi erisebilir.
     * Trainer/admin erisimi /members/{id}/measurements uzerinden ve SALT OKUNURDUR.
     */
    public function isOwner(array $record, int $userId): bool
    {
        return (int) $record['user_id'] === $userId;
    }

    /**
     * En son olcum. Dashboard ve member detail ozeti bunu kullanir;
     * bu ekranlar icin 30 kayitlik gecmis CEKILMEZ.
     */
    public function latestFor(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM body_measurements
             WHERE user_id = :user_id
             ORDER BY measurement_date DESC, id DESC
             LIMIT 1'
        );

        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Verilen tarihten ONCEKI en yakin olcum (delta hesabi icin).
     */
    public function previousBefore(int $userId, string $measurementDate): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM body_measurements
             WHERE user_id = :user_id
               AND measurement_date < :measurement_date
             ORDER BY measurement_date DESC, id DESC
             LIMIT 1'
        );

        $stmt->execute([':user_id' => $userId, ':measurement_date' => $measurementDate]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Son N kayit. Sinirsiz gecmis CEKILMEZ.
     * idx_body_measurements_user_date index'ini bozmamak icin
     * measurement_date uzerinde date() sarmalayicisi kullanilmaz.
     */
    public function history(int $userId, int $limit = self::HISTORY_LIMIT): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM body_measurements
             WHERE user_id = :user_id
             ORDER BY measurement_date DESC, id DESC
             LIMIT :limit'
        );

        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ayni gune ait mevcut kayit (duplicate kontrolu icin).
     *
     * @param int|null $exceptId Guncellemede kendi kaydini haric tutar.
     */
    public function findByDate(int $userId, string $date, ?int $exceptId = null): ?array
    {
        $sql = 'SELECT * FROM body_measurements
                WHERE user_id = :user_id AND measurement_date = :measurement_date';
        $params = [':user_id' => $userId, ':measurement_date' => $date];

        if ($exceptId !== null) {
            $sql .= ' AND id <> :except_id';
            $params[':except_id'] = $exceptId;
        }

        $stmt = Database::connection()->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Son olcum + bir onceki olcume gore MUTLAK fark.
     *
     * Yuzde degisim, trend analizi veya saglik yorumu YAPILMAZ.
     * Onceki kayit yoksa ya da alan bos ise fark uretilmez (null).
     *
     * @return array ['latest' => ?array, 'previous' => ?array, 'deltas' => array]
     */
    public function summaryFor(int $userId): array
    {
        $latest = $this->latestFor($userId);

        if ($latest === null) {
            return ['latest' => null, 'previous' => null, 'deltas' => []];
        }

        $previous = $this->previousBefore($userId, (string) $latest['measurement_date']);

        return [
            'latest' => $latest,
            'previous' => $previous,
            'deltas' => $this->deltas($latest, $previous),
        ];
    }

    /**
     * Alan bazli mutlak fark: latest - previous.
     */
    public function deltas(?array $latest, ?array $previous): array
    {
        $deltas = [];

        if ($latest === null || $previous === null) {
            return $deltas;
        }

        foreach (self::DELTA_FIELDS as $field) {
            if ($latest[$field] === null || $previous[$field] === null) {
                continue;
            }

            $deltas[$field] = round((float) $latest[$field] - (float) $previous[$field], 2);
        }

        return $deltas;
    }

    /* ================================================================== */
    /* Yazma                                                               */
    /* ================================================================== */

    /**
     * @return int|null Olusan kayit id'si, hata varsa null.
     */
    public function create(array $input, int $userId): ?int
    {
        $data = $this->validate($input);

        if ($data === null) {
            return null;
        }

        // Ayni gun icin mevcut kayit SESSIZCE EZILMEZ; kullaniciya bildirilir.
        if ($this->findByDate($userId, $data['measurement_date']) !== null) {
            $this->errors['measurement_date'] = t('Bu tarih için zaten bir ölçüm kaydınız var. Mevcut kaydı düzenleyebilirsiniz.');

            return null;
        }

        try {
            $columns = array_keys(self::FIELDS);

            $stmt = Database::connection()->prepare(
                'INSERT INTO body_measurements (user_id, measurement_date, ' . implode(', ', $columns) . ', notes)
                 VALUES (:user_id, :measurement_date, :' . implode(', :', $columns) . ', :notes)'
            );

            $params = [
                ':user_id' => $userId,
                ':measurement_date' => $data['measurement_date'],
                ':notes' => $data['notes'],
            ];

            foreach ($columns as $column) {
                $params[':' . $column] = $data[$column];
            }

            $stmt->execute($params);

            return (int) Database::connection()->lastInsertId();
        } catch (Throwable $e) {
            // UNIQUE(user_id, measurement_date) son guvenlik katmanidir:
            // es zamanli iki istekte ikinci kayit burada reddedilir ve
            // kullaniciya ham SQL hatasi degil kontrollu mesaj gosterilir.
            $this->errors['measurement_date'] = t('Bu tarih için zaten bir ölçüm kaydınız var.');

            return null;
        }
    }

    /**
     * Yetki kontrolu CAGIRAN tarafta (Controller) yapilir.
     */
    public function update(int $id, array $input): bool
    {
        $existing = $this->find($id);

        if ($existing === null) {
            $this->errors['general'] = t('Ölçüm kaydı bulunamadı.');

            return false;
        }

        $data = $this->validate($input);

        if ($data === null) {
            return false;
        }

        // Kayit, baska bir olcumun tarihine tasinamaz.
        if ($this->findByDate((int) $existing['user_id'], $data['measurement_date'], $id) !== null) {
            $this->errors['measurement_date'] = t('Bu tarih için başka bir ölçüm kaydınız var.');

            return false;
        }

        try {
            $sets = ['measurement_date = :measurement_date', 'notes = :notes'];
            $params = [
                ':measurement_date' => $data['measurement_date'],
                ':notes' => $data['notes'],
                ':id' => $id,
            ];

            foreach (array_keys(self::FIELDS) as $column) {
                $sets[] = $column . ' = :' . $column;
                $params[':' . $column] = $data[$column];
            }

            $stmt = Database::connection()->prepare(
                'UPDATE body_measurements SET ' . implode(', ', $sets) . ' WHERE id = :id'
            );

            $stmt->execute($params);

            return true;
        } catch (Throwable $e) {
            $this->errors['measurement_date'] = t('Bu tarih için başka bir ölçüm kaydınız var.');

            return false;
        }
    }

    /* ================================================================== */
    /* Validation                                                          */
    /* ================================================================== */

    /**
     * @return array|null Temizlenmis veri; hata varsa null.
     */
    private function validate(array $input): ?array
    {
        $this->errors = [];

        $data = ['measurement_date' => $this->validateDate($input['measurement_date'] ?? null)];
        $filled = 0;

        foreach (self::FIELDS as $field => $rules) {
            $value = $this->validateField($input[$field] ?? null, $field, $rules);
            $data[$field] = $value;

            if ($value !== null) {
                $filled++;
            }
        }

        // Yalniz tarih + bos alanlarla kayit olusturulamaz.
        if ($filled === 0 && !isset($this->errors['measurement_date'])) {
            $this->errors['general'] = t('En az bir ölçüm alanı doldurulmalıdır.');
        }

        $notes = trim((string) ($input['notes'] ?? ''));

        if (mb_strlen($notes) > self::MAX_NOTES) {
            $this->errors['notes'] = t('Not en fazla ') . self::MAX_NOTES . t(' karakter olabilir.');
        }

        if ($this->errors !== []) {
            return null;
        }

        $data['notes'] = $notes === '' ? null : $notes;

        return $data;
    }

    /**
     * Urun karari: GELECEK tarihli olcum olusturulamaz.
     * Gecmis tarihli kayit eklenebilir.
     */
    private function validateDate($value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            $this->errors['measurement_date'] = t('Ölçüm tarihi zorunludur.');

            return business_today();
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            $this->errors['measurement_date'] = t('Ölçüm tarihi geçerli olmalıdır (YYYY-AA-GG).');

            return business_today();
        }

        if ($value > business_today()) {
            $this->errors['measurement_date'] = t('Gelecek tarihli ölçüm kaydı oluşturulamaz.');
        }

        return $value;
    }

    /**
     * Opsiyonel sayisal olcum alani. Bos ise null doner.
     */
    private function validateField($value, string $field, array $rules): ?float
    {
        $value = normalize_decimal($value);

        if ($value === null) {
            return null;
        }

        if (!is_numeric($value)) {
            $this->errors[$field] = t($rules['label']) . t(' sayısal olmalıdır.');

            return null;
        }

        $number = (float) $value;

        if ($number < $rules['min'] || $number > $rules['max']) {
            $this->errors[$field] = sprintf(
                t('%s %s ile %s %s arasında olmalıdır.'),
                t($rules['label']),
                format_number($rules['min']),
                format_number($rules['max']),
                $rules['unit']
            );

            return null;
        }

        return $number;
    }
}
