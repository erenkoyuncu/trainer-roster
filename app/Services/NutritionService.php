<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Gunluk kalori ve makro takibi.
 *
 * MVP kapsami: bir kullanici + bir gun = TEK kayit (UNIQUE(user_id, date)).
 * Besin veritabani, ogun kirilimi ve tarif sistemi bu fazda YOKTUR.
 *
 * Tarih standardi (Phase 2.1): daily_nutrition.date bir BUSINESS DATE'tir
 * (YYYY-MM-DD, Europe/Istanbul). UTC timestamp'e cevrilmez.
 */
class NutritionService
{
    /* Makul ust sinirlar — bilimsel olarak imkansiz degerlerin DB'ye
       girmesini engeller. Alt sinir her alanda 0'dir; negatif kabul edilmez. */
    public const MAX_CALORIES = 20000;
    public const MAX_MACRO_GRAMS = 2000;
    public const MAX_WATER_ML = 20000;
    public const MAX_NOTES = 500;

    /** History varsayilan penceresi. */
    public const HISTORY_DAYS = 30;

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

    /**
     * Belirli gunun kaydi. Kayit yoksa null — OTOMATIK SATIR OLUSTURULMAZ.
     * Okuma islemi hicbir zaman side-effect uretmez.
     */
    public function dayFor(int $userId, string $date): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM daily_nutrition WHERE user_id = :user_id AND date = :date LIMIT 1'
        );

        $stmt->execute([':user_id' => $userId, ':date' => $date]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Ekran/dashboard icin hesaplanmis gorunum modeli.
     *
     * Kayit yoksa hedef olarak member_profiles.daily_calorie_target gosterilir
     * ama DB'ye hicbir sey yazilmaz (has_record = false).
     */
    public function dayView(int $userId, string $date): array
    {
        $record = $this->dayFor($userId, $date);

        if ($record === null) {
            return $this->progress([
                'date' => $date,
                'calorie_target' => $this->defaultTargetFor($userId),
                'calorie_consumed' => 0,
                'protein' => 0,
                'carbohydrate' => 0,
                'fat' => 0,
                'water_ml' => 0,
                'notes' => null,
            ], false);
        }

        return $this->progress($record, true);
    }

    /**
     * Kalori ilerleme hesaplari. Tek yerde yapilir; view'da tekrar edilmez.
     */
    public function progress(array $record, bool $hasRecord): array
    {
        $target = (int) ($record['calorie_target'] ?? 0);
        $consumed = (int) ($record['calorie_consumed'] ?? 0);

        // Hedef 0 iken bolme yapilmaz.
        $percent = $target > 0 ? (int) round($consumed / $target * 100) : 0;

        return [
            'has_record' => $hasRecord,
            'date' => $record['date'],
            'calorie_target' => $target,
            'calorie_consumed' => $consumed,
            'calorie_remaining' => max(0, $target - $consumed),
            'calorie_over' => max(0, $consumed - $target),
            'percent' => $percent,
            // Progress bar genisligi %100'u asmaz; metinde gercek oran gosterilir.
            'percent_bar' => min(100, max(0, $percent)),
            'protein' => (float) ($record['protein'] ?? 0),
            'carbohydrate' => (float) ($record['carbohydrate'] ?? 0),
            'fat' => (float) ($record['fat'] ?? 0),
            'water_ml' => (int) ($record['water_ml'] ?? 0),
            'notes' => $record['notes'] ?? null,
            'updated_at' => $record['updated_at'] ?? null,
        ];
    }

    /**
     * Son N gunluk gecmis. Sinirsiz gecmis CEKILMEZ.
     * idx_daily_nutrition_user_date index'ini kullanmak icin date kolonu
     * date() sarmalayicisi olmadan karsilastirilir.
     */
    public function history(int $userId, int $days = self::HISTORY_DAYS): array
    {
        $end = business_today();
        $start = $this->shiftDate($end, -($days - 1));

        $stmt = Database::connection()->prepare(
            'SELECT * FROM daily_nutrition
             WHERE user_id = :user_id
               AND date >= :start
               AND date <= :end
             ORDER BY date DESC'
        );

        $stmt->execute([':user_id' => $userId, ':start' => $start, ':end' => $end]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * En son kayit (member detail ozeti icin).
     */
    public function latestFor(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM daily_nutrition WHERE user_id = :user_id ORDER BY date DESC LIMIT 1'
        );

        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * member_profiles.daily_calorie_target — yalniz VARSAYILAN hedef kaynagi.
     */
    public function defaultTargetFor(int $userId): int
    {
        $profile = (new UserService())->profileFor($userId, 'member');

        return (int) ($profile['daily_calorie_target'] ?? 0);
    }

    /* ================================================================== */
    /* Yazma                                                               */
    /* ================================================================== */

    /**
     * Gunluk kaydi olusturur veya gunceller (UPSERT).
     *
     * Ayni user_id + date icin ikinci satir OLUSAMAZ: SQLite
     * ON CONFLICT(user_id, date) DO UPDATE tek ifadede atomik calisir,
     * boylece es zamanli iki kayit isteginde duplicate row olusmaz ve
     * UNIQUE ihlali kullaniciya ham exception olarak yansimaz.
     *
     * user_id HER ZAMAN cagiran taraftan (Auth::id()) gelir.
     */
    public function save(array $input, int $userId): bool
    {
        $data = $this->validate($input);

        if ($data === null) {
            return false;
        }

        $existing = $this->dayFor($userId, $data['date']);
        $data['calorie_target'] = $this->resolveTarget($input, $existing, $userId);

        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO daily_nutrition
                    (user_id, date, calorie_target, calorie_consumed, protein, carbohydrate, fat, water_ml, notes, updated_at)
                 VALUES
                    (:user_id, :date, :calorie_target, :calorie_consumed, :protein, :carbohydrate, :fat, :water_ml, :notes, :updated_at)
                 ON CONFLICT(user_id, date) DO UPDATE SET
                    calorie_target = excluded.calorie_target,
                    calorie_consumed = excluded.calorie_consumed,
                    protein = excluded.protein,
                    carbohydrate = excluded.carbohydrate,
                    fat = excluded.fat,
                    water_ml = excluded.water_ml,
                    notes = excluded.notes,
                    updated_at = excluded.updated_at'
            );

            $stmt->execute([
                ':user_id' => $userId,
                ':date' => $data['date'],
                ':calorie_target' => $data['calorie_target'],
                ':calorie_consumed' => $data['calorie_consumed'],
                ':protein' => $data['protein'],
                ':carbohydrate' => $data['carbohydrate'],
                ':fat' => $data['fat'],
                ':water_ml' => $data['water_ml'],
                ':notes' => $data['notes'],
                ':updated_at' => utc_now(),
            ]);

            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Kayıt saklanamadı. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Kalori hedefi SNAPSHOT davranisi.
     *
     * 1. Formda acikca gonderildiyse o deger kullanilir.
     * 2. Gonderilmediyse ve gun kaydi zaten varsa MEVCUT hedef korunur —
     *    boylece profil hedefi sonradan degisse bile gecmis gunun hedefi
     *    geriye donuk degismez.
     * 3. Ikisi de yoksa profildeki gunluk hedef baslangic degeri olur.
     */
    private function resolveTarget(array $input, ?array $existing, int $userId): int
    {
        $raw = trim((string) ($input['calorie_target'] ?? ''));

        if ($raw !== '') {
            return (int) $raw;
        }

        if ($existing !== null && $existing['calorie_target'] !== null) {
            return (int) $existing['calorie_target'];
        }

        return $this->defaultTargetFor($userId);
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

        $date = $this->validateDate($input['date'] ?? null);

        $target = $this->validateInt($input['calorie_target'] ?? null, 'calorie_target', t('Kalori hedefi'), self::MAX_CALORIES);
        $consumed = $this->validateInt($input['calorie_consumed'] ?? null, 'calorie_consumed', t('Tüketilen kalori'), self::MAX_CALORIES);
        $water = $this->validateInt($input['water_ml'] ?? null, 'water_ml', t('Su miktarı'), self::MAX_WATER_ML);

        $protein = $this->validateDecimal($input['protein'] ?? null, 'protein', 'Protein');
        $carbs = $this->validateDecimal($input['carbohydrate'] ?? null, 'carbohydrate', t('Karbonhidrat'));
        $fat = $this->validateDecimal($input['fat'] ?? null, 'fat', t('Yağ'));

        $notes = trim((string) ($input['notes'] ?? ''));

        if (mb_strlen($notes) > self::MAX_NOTES) {
            $this->errors['notes'] = t('Not en fazla ') . self::MAX_NOTES . t(' karakter olabilir.');
        }

        if ($this->errors !== []) {
            return null;
        }

        return [
            'date' => $date,
            'calorie_target' => $target,
            'calorie_consumed' => $consumed,
            'protein' => $protein,
            'carbohydrate' => $carbs,
            'fat' => $fat,
            'water_ml' => $water,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * Business date dogrulamasi.
     *
     * Urun karari: GELECEK tarihli kayit olusturulamaz — bu gercek tuketim
     * takibidir. Bugun ve gecmis gunler duzenlenebilir. Trainer/admin'in
     * bu kurali bypass etmesi de soz konusu degildir (yazma yetkisi yok).
     */
    private function validateDate($value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            $this->errors['date'] = t('Tarih zorunludur.');

            return business_today();
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            $this->errors['date'] = t('Tarih geçerli olmalıdır (YYYY-AA-GG).');

            return business_today();
        }

        if ($value > business_today()) {
            $this->errors['date'] = t('Gelecek tarihli kayıt oluşturulamaz.');
        }

        return $value;
    }

    private function validateInt($value, string $field, string $label, int $max): int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return 0;
        }

        if (!ctype_digit($value)) {
            $this->errors[$field] = $label . t(' 0 veya daha büyük bir tam sayı olmalıdır.');

            return 0;
        }

        $number = (int) $value;

        if ($number > $max) {
            $this->errors[$field] = $label . t(' en fazla ') . $max . ' olabilir.';
        }

        return $number;
    }

    private function validateDecimal($value, string $field, string $label): float
    {
        // Virgullu girisi de kabul eder (1,5 -> 1.5); ortak helper.
        $value = normalize_decimal($value);

        if ($value === null) {
            return 0.0;
        }

        if (!is_numeric($value)) {
            $this->errors[$field] = $label . t(' sayısal olmalıdır.');

            return 0.0;
        }

        $number = (float) $value;

        if ($number < 0) {
            $this->errors[$field] = $label . t(' negatif olamaz.');

            return 0.0;
        }

        if ($number > self::MAX_MACRO_GRAMS) {
            $this->errors[$field] = $label . t(' en fazla ') . self::MAX_MACRO_GRAMS . t(' g olabilir.');
        }

        return $number;
    }

    /* ================================================================== */
    /* Tarih yardimcilari (business date — UTC mantigi kullanilmaz)        */
    /* ================================================================== */

    /**
     * Takvim gunu kaydirma. Timestamp/timezone mantigi kullanilmaz.
     */
    public function shiftDate(string $date, int $days): string
    {
        try {
            $sign = $days >= 0 ? '+' : '-';

            return (new \DateTimeImmutable($date))
                ->modify($sign . abs($days) . ' days')
                ->format('Y-m-d');
        } catch (Throwable $e) {
            return $date;
        }
    }

    /**
     * Ekranlarda kullanilacak tarih dogrulamasi (yazma disi).
     * Gecersiz veya gelecek tarih bugune duser.
     */
    public function normalizeViewDate(?string $value): string
    {
        $value = trim((string) $value);
        $today = business_today();

        if ($value === '') {
            return $today;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value || $value > $today) {
            return $today;
        }

        return $value;
    }
}
