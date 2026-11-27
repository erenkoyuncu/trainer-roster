<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Kullanici yonetimi is kurallari.
 *
 * users + trainer_profiles/member_profiles yazma islemleri transaction icinde
 * yapilir; yarim kullanici kaydi olusmaz.
 */
class UserService
{
    public const ROLES = ['admin', 'trainer', 'member'];
    public const STATUSES = ['active', 'passive'];
    public const ACTIVITY_LEVELS = ['sedentary', 'light', 'moderate', 'active', 'very_active'];

    public const GENDERS = ['male', 'female', 'other'];

    public const MIN_PASSWORD_LENGTH = 8;

    /** Serbest metin alanlari icin teknik ust sinirlar. */
    public const MAX_NAME = 100;
    public const MAX_PHONE = 30;
    public const MAX_EMAIL = 190;
    public const MAX_SPECIALIZATION = 150;
    public const MAX_BIO = 2000;

    /** @var array<string,string> */
    private $errors = [];
    private $passwordVersion;

    public function passwordVersion(): ?int
    {
        return $this->passwordVersion;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    /* ------------------------------------------------------------------ */
    /* Okuma                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Admin kullanici listesi. Filtreler prepared statement ile uygulanir.
     */
    public function search(array $filters = [], int $limit = 200): array
    {
        $sql = 'SELECT id, role, first_name, last_name, email, phone, status, created_at
                FROM users
                WHERE 1 = 1';
        $params = [];

        $role = (string) ($filters['role'] ?? '');
        if (in_array($role, self::ROLES, true)) {
            $sql .= ' AND role = :role';
            $params[':role'] = $role;
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, self::STATUSES, true)) {
            $sql .= ' AND status = :status';
            $params[':status'] = $status;
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            // phone NULL ise LIKE sonucu NULL doner ve satir eslesmeZ; ifnull gerekmez.
            $sql .= ' AND (lower(first_name) LIKE :term
                        OR lower(last_name) LIKE :term
                        OR lower(email) LIKE :term
                        OR lower(phone) LIKE :term)';
            $params[':term'] = '%' . mb_strtolower($term) . '%';
        }

        $sql .= ' ORDER BY datetime(created_at) DESC, id DESC LIMIT :limit';

        $stmt = Database::connection()->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, role, first_name, last_name, email, phone, gender, birth_date,
                    status, created_at, updated_at
             FROM users WHERE id = :id LIMIT 1'
        );

        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    /**
     * Kullaniciyi AKTIF rolune ait profil verisiyle birlikte doner.
     *
     * Rol degistiginde eski rolun profil satiri silinmez ama burada da
     * okunmaz; is mantigi her zaman yalniz users.role ile eslesen profili gorur.
     */
    public function findWithProfile(int $id): ?array
    {
        $user = $this->find($id);

        if (!$user) {
            return null;
        }

        $user['profile'] = $this->profileFor($id, $user['role']);

        return $user;
    }

    public function profileFor(int $userId, string $role): array
    {
        $table = $this->profileTable($role);

        if ($table === null) {
            return [];
        }

        $stmt = Database::connection()->prepare(
            'SELECT * FROM ' . $table . ' WHERE user_id = :user_id LIMIT 1'
        );

        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Assignment formlari icin aktif trainer / member listesi.
     */
    public function listByRole(string $role): array
    {
        if (!in_array($role, self::ROLES, true)) {
            return [];
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, first_name, last_name, email
             FROM users
             WHERE role = :role AND status = :status
             ORDER BY first_name, last_name'
        );

        $stmt->execute([':role' => $role, ':status' => 'active']);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function counts(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT role, COUNT(*) AS total FROM users WHERE status = :status GROUP BY role'
        );

        $stmt->execute([':status' => 'active']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $counts = ['admin' => 0, 'trainer' => 0, 'member' => 0];

        foreach ($rows as $row) {
            $counts[$row['role']] = (int) $row['total'];
        }

        return $counts;
    }

    /* ------------------------------------------------------------------ */
    /* Yazma                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * @return int|null Olusturulan kullanici id'si, hata varsa null.
     */
    public function create(array $input): ?int
    {
        $this->errors = $this->validate($input, null);

        if ($this->errors !== []) {
            return null;
        }

        $pdo = Database::connection();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO users (role, first_name, last_name, email, phone, password_hash, status, updated_at)
                 VALUES (:role, :first_name, :last_name, :email, :phone, :password_hash, :status, :updated_at)'
            );

            $stmt->execute([
                ':role' => $input['role'],
                ':first_name' => trim((string) $input['first_name']),
                ':last_name' => trim((string) $input['last_name']),
                ':email' => trim((string) $input['email']),
                ':phone' => $this->nullable($input['phone'] ?? null),
                ':password_hash' => password_hash((string) $input['password'], PASSWORD_DEFAULT),
                ':status' => $input['status'],
                ':updated_at' => utc_now(),
            ]);

            $userId = (int) $pdo->lastInsertId();

            $this->syncProfile($userId, (string) $input['role'], $input);

            $pdo->commit();

            return $userId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // SQL detayi kullaniciya gosterilmez; ErrorHandler zaten loglar.
            $this->errors['general'] = t('Kullanıcı kaydedilemedi. Lütfen tekrar deneyin.');

            return null;
        }
    }

    /**
     * @param int $actingUserId Islemi yapan admin (kendi hesabi korumalari icin)
     */
    public function update(int $userId, array $input, int $actingUserId): bool
    {
        $current = $this->find($userId);

        if (!$current) {
            $this->errors['general'] = t('Kullanıcı bulunamadı.');

            return false;
        }

        $this->errors = $this->validate($input, $userId);
        $this->errors += $this->selfProtectionErrors($current, $input, $actingUserId);

        if ($this->errors !== []) {
            return false;
        }

        $pdo = Database::connection();
        $newRole = (string) $input['role'];

        try {
            $pdo->beginTransaction();

            $sql = 'UPDATE users
                    SET role = :role, first_name = :first_name, last_name = :last_name,
                        email = :email, phone = :phone, status = :status, updated_at = :updated_at';
            $params = [
                ':role' => $newRole,
                ':first_name' => trim((string) $input['first_name']),
                ':last_name' => trim((string) $input['last_name']),
                ':email' => trim((string) $input['email']),
                ':phone' => $this->nullable($input['phone'] ?? null),
                ':status' => $input['status'],
                ':updated_at' => utc_now(),
                ':id' => $userId,
            ];

            // Sifre bos birakildiysa degistirilmez.
            if (trim((string) ($input['password'] ?? '')) !== '') {
                $sql .= ', password_hash = :password_hash';
                $params[':password_hash'] = password_hash((string) $input['password'], PASSWORD_DEFAULT);
            }

            $sql .= ' WHERE id = :id';

            $pdo->prepare($sql)->execute($params);

            $this->syncProfile($userId, $newRole, $input);

            if ($newRole !== $current['role']) {
                $this->deactivateAssignmentsForRoleChange($userId, $current['role']);
            }

            $pdo->commit();

            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $this->errors['general'] = t('Kullanıcı güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /* ------------------------------------------------------------------ */
    /* Self-service (kullanicinin kendi hesabi)                            */
    /* ------------------------------------------------------------------ */

    /**
     * Kullanicinin KENDI hesabini ve aktif rolune ait profilini gunceller.
     *
     * Admin update() metodundan bilincli olarak AYRIDIR:
     *   - role ve status input'tan HIC OKUNMAZ; mevcut DB degeri korunur.
     *     Boylece uye kendini trainer, trainer kendini admin yapamaz.
     *   - sifre bu akista degistirilemez (changePassword ayri metottur).
     *   - yalniz rolun izin verdigi alanlar uygulanir; diger alanlar
     *     gonderilse bile yok sayilir.
     *
     * $userId her zaman Auth::id()'den gelir; request'ten kabul edilmez.
     */
    public function updateOwnProfile(int $userId, array $input): bool
    {
        $this->errors = [];

        $current = $this->find($userId);

        if (!$current) {
            $this->errors['general'] = t('Hesap bulunamadı.');

            return false;
        }

        // Rol DB'den okunur; input'taki role/status alanlari yok sayilir.
        $role = (string) $current['role'];

        $this->errors = $this->validateSelf($input, $userId, $role);

        if ($this->errors !== []) {
            return false;
        }

        // Role gore izin verilen alanlar disindaki her sey atilir.
        $data = array_intersect_key($input, array_flip($this->selfEditableFields($role)));

        $pdo = Database::connection();

        try {
            // users + profil tablosu TEK transaction: yarim guncelleme olmaz.
            $pdo->beginTransaction();

            // Zorunlu alanlar her zaman yazilir.
            $sets = ['first_name = :first_name', 'last_name = :last_name', 'email = :email'];
            $params = [
                ':first_name' => trim((string) $data['first_name']),
                ':last_name' => trim((string) $data['last_name']),
                ':email' => trim((string) $data['email']),
                ':updated_at' => utc_now(),
                ':id' => $userId,
            ];

            // Opsiyonel alanlar YALNIZ gonderildiginde yazilir; profil
            // tablosundaki davranisla ayni: gonderilmeyen alan mevcut
            // degerini korur, bos gonderilen alan bilincli olarak NULL olur.
            $optional = [
                'phone' => $this->nullable($data['phone'] ?? null),
                'gender' => $this->nullableEnum($data['gender'] ?? null, self::GENDERS),
                'birth_date' => $this->nullable($data['birth_date'] ?? null),
            ];

            foreach ($optional as $column => $value) {
                if (!array_key_exists($column, $data)) {
                    continue;
                }

                $sets[] = $column . ' = :' . $column;
                $params[':' . $column] = $value;
            }

            $pdo->prepare(
                'UPDATE users SET ' . implode(', ', $sets) . ', updated_at = :updated_at WHERE id = :id'
            )->execute($params);

            // Admin rolunde profil tablosu yoktur; syncProfile no-op doner.
            $this->syncProfile($userId, $role, $data);

            $pdo->commit();

            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $this->errors['general'] = t('Profil güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Kullanicinin kendi sifresini degistirir.
     *
     * Mevcut sifre password_verify() ile dogrulanir; hash veya internal hata
     * kullaniciya gosterilmez. Migration 012 trigger'i token ve session revocation islemini ayni SQL statement icinde yapar.
     */
    public function changePassword(int $userId, array $input): bool
    {
        $this->errors = [];
        $this->passwordVersion = null;

        $stmt = Database::connection()->prepare(
            "SELECT password_hash, auth_version FROM users WHERE id = :id AND status = 'active' LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $hash = $row ? $row['password_hash'] : false;

        if ($hash === false) {
            $this->errors['general'] = t('Hesap bulunamadı.');

            return false;
        }

        $currentPassword = (string) ($input['current_password'] ?? '');
        $newPassword = (string) ($input['new_password'] ?? '');
        $confirmation = (string) ($input['new_password_confirmation'] ?? '');

        if ($currentPassword === '') {
            $this->errors['current_password'] = t('Mevcut şifre zorunludur.');
        } elseif (!password_verify($currentPassword, (string) $hash)) {
            $this->errors['current_password'] = t('Mevcut şifre hatalı.');
        }

        if (mb_strlen($newPassword) < self::MIN_PASSWORD_LENGTH) {
            $this->errors['new_password'] = t('Yeni şifre en az ') . self::MIN_PASSWORD_LENGTH . t(' karakter olmalıdır.');
        } elseif (!hash_equals($newPassword, $confirmation)) {
            $this->errors['new_password_confirmation'] = t('Şifre tekrarı eşleşmiyor.');
        } elseif (password_verify($newPassword, (string) $hash)) {
            // Mevcut hash ile karsilastirilir; duz metin karsilastirmasi degil.
            $this->errors['new_password'] = t('Yeni şifre mevcut şifrenizden farklı olmalıdır.');
        }

        if ($this->errors !== []) {
            return false;
        }

        try {
            $update = Database::connection()->prepare(
                "UPDATE users SET password_hash = :password_hash, updated_at = :updated_at
                 WHERE id = :id AND password_hash = :previous_hash AND auth_version = :version AND status = 'active'"
            );
            $update->execute([
                ':password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':updated_at' => utc_now(),
                ':id' => $userId,
                ':previous_hash' => $hash,
                ':version' => $row['auth_version'],
            ]);
            if ($update->rowCount() !== 1) {
                $this->errors['general'] = t('Hesap değişti. Lütfen tekrar giriş yapın.');
                return false;
            }
            $this->passwordVersion = (int) $row['auth_version'] + 1;
            return true;
        } catch (Throwable $e) {
            $this->errors['general'] = t('Şifre güncellenemedi. Lütfen tekrar deneyin.');

            return false;
        }
    }

    /**
     * Rolun self-service olarak duzenleyebilecegi alanlar.
     *
     * role, status, password ve avatar bu listede BULUNMAZ.
     */
    public function selfEditableFields(string $role): array
    {
        $common = ['first_name', 'last_name', 'email', 'phone', 'gender', 'birth_date'];

        if ($role === 'member') {
            return array_merge($common, ['height', 'target_weight', 'activity_level', 'daily_calorie_target']);
        }

        if ($role === 'trainer') {
            return array_merge($common, ['specialization', 'experience_years', 'bio']);
        }

        return $common;
    }

    /* ------------------------------------------------------------------ */
    /* Profil senkronizasyonu                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Kullanicinin AKTIF rolune ait profil satirini olusturur/gunceller.
     *
     * Eski rolun profil satiri SILINMEZ: veri kaybini onlemek ve yanlislikla
     * yapilan rol degisikliginin geri alinabilmesi icin saklanir.
     * UNIQUE(user_id) sayesinde mukerrer satir olusmaz ve okuma tarafinda
     * (findWithProfile) yalniz aktif rolun profili kullanilir.
     */
    private function syncProfile(int $userId, string $role, array $input): void
    {
        $table = $this->profileTable($role);

        if ($table === null) {
            return;
        }

        $pdo = Database::connection();

        $exists = $pdo->prepare('SELECT id FROM ' . $table . ' WHERE user_id = :user_id LIMIT 1');
        $exists->execute([':user_id' => $userId]);
        $profileId = $exists->fetchColumn();

        if ($role === 'trainer') {
            $columns = [
                'specialization' => $this->nullable($input['specialization'] ?? null),
                'bio' => $this->nullable($input['bio'] ?? null),
                'experience_years' => $this->nullableInt($input['experience_years'] ?? null),
            ];
        } else {
            $columns = [
                'height' => $this->nullableFloat($input['height'] ?? null),
                'target_weight' => $this->nullableFloat($input['target_weight'] ?? null),
                'activity_level' => in_array((string) ($input['activity_level'] ?? ''), self::ACTIVITY_LEVELS, true)
                    ? (string) $input['activity_level']
                    : null,
                'daily_calorie_target' => $this->nullableInt($input['daily_calorie_target'] ?? null),
            ];
        }

        // Hic gonderilmemis alan mevcut degerini korur; bos gonderilen alan
        // (formda temizlenen alan) bilincli olarak NULL yapilir.
        if ($profileId) {
            $columns = array_intersect_key($columns, $input);

            if ($columns === []) {
                return;
            }
        }

        if ($profileId) {
            $sets = [];
            $params = [':user_id' => $userId, ':updated_at' => utc_now()];

            foreach ($columns as $column => $value) {
                $sets[] = $column . ' = :' . $column;
                $params[':' . $column] = $value;
            }

            $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $sets)
                . ', updated_at = :updated_at WHERE user_id = :user_id';

            $pdo->prepare($sql)->execute($params);

            return;
        }

        $names = array_keys($columns);
        $placeholders = array_map(function ($name) {
            return ':' . $name;
        }, $names);

        $sql = 'INSERT INTO ' . $table . ' (user_id, ' . implode(', ', $names) . ', updated_at)'
            . ' VALUES (:user_id, ' . implode(', ', $placeholders) . ', :updated_at)';

        $params = [':user_id' => $userId, ':updated_at' => utc_now()];

        foreach ($columns as $column => $value) {
            $params[':' . $column] = $value;
        }

        $pdo->prepare($sql)->execute($params);
    }

    /**
     * Rol degistiginde eski role ait aktif atamalar pasife alinir.
     * Trainer olmaktan cikan kullanicinin danisanlari uzerinde yetkisi kalmamalidir.
     */
    private function deactivateAssignmentsForRoleChange(int $userId, string $previousRole): void
    {
        $column = $previousRole === 'trainer' ? 'trainer_id' : ($previousRole === 'member' ? 'member_id' : null);

        if ($column === null) {
            return;
        }

        $stmt = Database::connection()->prepare(
            'UPDATE trainer_members
             SET status = :passive, updated_at = :updated_at
             WHERE ' . $column . ' = :user_id AND status = :active'
        );

        $stmt->execute([
            ':passive' => 'passive',
            ':active' => 'active',
            ':updated_at' => utc_now(),
            ':user_id' => $userId,
        ]);
    }

    private function profileTable(string $role): ?string
    {
        if ($role === 'trainer') {
            return 'trainer_profiles';
        }

        if ($role === 'member') {
            return 'member_profiles';
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Validation                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * @param int|null $userId Guncellemede kendi kaydini unique kontrolunden haric tutar.
     */
    private function validate(array $input, ?int $userId): array
    {
        $errors = $this->validateIdentity($input, $userId);

        $role = (string) ($input['role'] ?? '');
        if (!in_array($role, self::ROLES, true)) {
            $errors['role'] = t('Geçersiz rol.');
        }

        $status = (string) ($input['status'] ?? '');
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = t('Geçersiz durum.');
        }

        $password = (string) ($input['password'] ?? '');
        $confirmation = (string) ($input['password_confirmation'] ?? '');

        // Yeni kayitta sifre zorunlu; guncellemede bos birakilirsa degismez.
        if ($userId === null || $password !== '') {
            if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
                $errors['password'] = t('Şifre en az ') . self::MIN_PASSWORD_LENGTH . t(' karakter olmalıdır.');
            } elseif (!hash_equals($password, $confirmation)) {
                $errors['password_confirmation'] = t('Şifre tekrarı eşleşmiyor.');
            }
        }

        if ($role === 'trainer') {
            $errors += $this->validateTrainerProfile($input);
        }

        if ($role === 'member') {
            $errors += $this->validateMemberProfile($input);
        }

        return $errors;
    }

    /**
     * Ad / soyad / e-posta / telefon / cinsiyet / dogum tarihi.
     *
     * Hem admin update()'i hem self-service akisi ayni kurallari kullanir;
     * boylece iki yerde birbirinden sapan dogrulama olusmaz.
     *
     * @param int|null $userId Guncellemede kendi kaydini unique kontrolunden haric tutar.
     */
    private function validateIdentity(array $input, ?int $userId): array
    {
        $errors = [];

        $firstName = trim((string) ($input['first_name'] ?? ''));
        if ($firstName === '') {
            $errors['first_name'] = t('Ad zorunludur.');
        } elseif (mb_strlen($firstName) > self::MAX_NAME) {
            $errors['first_name'] = t('Ad en fazla ') . self::MAX_NAME . t(' karakter olabilir.');
        }

        $lastName = trim((string) ($input['last_name'] ?? ''));
        if ($lastName === '') {
            $errors['last_name'] = t('Soyad zorunludur.');
        } elseif (mb_strlen($lastName) > self::MAX_NAME) {
            $errors['last_name'] = t('Soyad en fazla ') . self::MAX_NAME . t(' karakter olabilir.');
        }

        $email = trim((string) ($input['email'] ?? ''));
        if ($email === '') {
            $errors['email'] = t('E-posta zorunludur.');
        } elseif (mb_strlen($email) > self::MAX_EMAIL) {
            $errors['email'] = t('E-posta en fazla ') . self::MAX_EMAIL . t(' karakter olabilir.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = t('Geçerli bir e-posta adresi giriniz.');
        } elseif ($this->emailTaken($email, $userId)) {
            // Karsilastirma lower() ile yapilir; USER@x.com ile user@x.com aynidir.
            $errors['email'] = t('Bu e-posta adresi zaten kullanılıyor.');
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && mb_strlen($phone) > self::MAX_PHONE) {
            $errors['phone'] = t('Telefon en fazla ') . self::MAX_PHONE . t(' karakter olabilir.');
        }

        // gender / birth_date yalniz gonderildiginde dogrulanir; admin
        // formlarinda bu alanlar bulunmadigi icin mevcut deger korunur.
        if (array_key_exists('gender', $input)) {
            $gender = trim((string) $input['gender']);

            if ($gender !== '' && !in_array($gender, self::GENDERS, true)) {
                $errors['gender'] = t('Geçersiz cinsiyet seçimi.');
            }
        }

        if (array_key_exists('birth_date', $input)) {
            $error = $this->birthDateError((string) $input['birth_date']);

            if ($error !== null) {
                $errors['birth_date'] = $error;
            }
        }

        return $errors;
    }

    /**
     * Self-service dogrulama.
     *
     * role / status / password BURADA HIC KONTROL EDILMEZ, cunku bu akista
     * hic uygulanmazlar. Rol, DB'deki mevcut role gore profil kurallarini
     * secmek icin parametre olarak gelir; input'tan okunmaz.
     */
    private function validateSelf(array $input, int $userId, string $role): array
    {
        $errors = $this->validateIdentity($input, $userId);

        if ($role === 'trainer') {
            $errors += $this->validateTrainerProfile($input);

            $specialization = trim((string) ($input['specialization'] ?? ''));
            if (mb_strlen($specialization) > self::MAX_SPECIALIZATION) {
                $errors['specialization'] = t('Uzmanlık en fazla ') . self::MAX_SPECIALIZATION . t(' karakter olabilir.');
            }

            $bio = trim((string) ($input['bio'] ?? ''));
            if (mb_strlen($bio) > self::MAX_BIO) {
                $errors['bio'] = t('Hakkında en fazla ') . self::MAX_BIO . t(' karakter olabilir.');
            }
        }

        if ($role === 'member') {
            $errors += $this->validateMemberProfile($input);
        }

        return $errors;
    }

    /**
     * Dogum tarihi bir BUSINESS DATE'tir (YYYY-MM-DD); UTC'ye cevrilmez.
     * Bos birakilabilir, gelecek tarih kabul edilmez.
     */
    private function birthDateError(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            return t('Doğum tarihi geçerli olmalıdır (YYYY-AA-GG).');
        }

        if ($value > business_today()) {
            return t('Doğum tarihi gelecek bir tarih olamaz.');
        }

        return null;
    }

    private function validateTrainerProfile(array $input): array
    {
        $errors = [];
        $years = $input['experience_years'] ?? '';

        if (trim((string) $years) !== '') {
            if (!ctype_digit((string) $years)) {
                $errors['experience_years'] = t('Deneyim yılı 0 veya daha büyük bir tam sayı olmalıdır.');
            }
        }

        return $errors;
    }

    private function validateMemberProfile(array $input): array
    {
        $errors = [];

        foreach (['height' => t('Boy'), 'target_weight' => t('Hedef kilo')] as $field => $label) {
            if (trim((string) ($input[$field] ?? '')) === '') {
                continue;
            }

            // Turkce klavyede ondalik ayirici virguldur; olcum/beslenme
            // modulleriyle ayni normalize_decimal() davranisi kullanilir.
            $value = normalize_decimal($input[$field]);

            if ($value === null || (float) $value <= 0) {
                $errors[$field] = $label . t(' pozitif bir sayı olmalıdır.');
            }
        }

        $target = $input['daily_calorie_target'] ?? '';
        if (trim((string) $target) !== '') {
            if (!ctype_digit((string) $target) || (int) $target <= 0) {
                $errors['daily_calorie_target'] = t('Günlük kalori hedefi pozitif bir tam sayı olmalıdır.');
            }
        }

        $activity = (string) ($input['activity_level'] ?? '');
        if ($activity !== '' && !in_array($activity, self::ACTIVITY_LEVELS, true)) {
            $errors['activity_level'] = t('Geçersiz aktivite seviyesi.');
        }

        return $errors;
    }

    /**
     * Admin kendi hesabini kilitleyemez.
     */
    private function selfProtectionErrors(array $current, array $input, int $actingUserId): array
    {
        if ((int) $current['id'] !== $actingUserId) {
            return [];
        }

        $errors = [];

        if (($input['status'] ?? '') !== 'active') {
            $errors['status'] = t('Kendi hesabınızı pasife alamazsınız.');
        }

        if ($current['role'] === 'admin' && ($input['role'] ?? '') !== 'admin') {
            $errors['role'] = t('Kendi yönetici rolünüzü değiştiremezsiniz.');
        }

        return $errors;
    }

    private function emailTaken(string $email, ?int $exceptUserId): bool
    {
        $sql = 'SELECT id FROM users WHERE lower(email) = lower(:email)';
        $params = [':email' => $email];

        if ($exceptUserId !== null) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $exceptUserId;
        }

        $stmt = Database::connection()->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

    /* ------------------------------------------------------------------ */

    private function nullable($value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Izinli listede olmayan deger sessizce NULL'a duser; validation
     * asamasinda zaten reddedildigi icin buraya gecerli deger gelir.
     */
    private function nullableEnum($value, array $allowed): ?string
    {
        $value = trim((string) $value);

        return in_array($value, $allowed, true) ? $value : null;
    }

    private function nullableInt($value): ?int
    {
        $value = trim((string) $value);

        return $value === '' ? null : (int) $value;
    }

    private function nullableFloat($value): ?float
    {
        if (trim((string) $value) === '') {
            return null;
        }

        // "182,5" -> "182.5"; dogrulama asamasiyla ayni normalizasyon.
        $normalized = normalize_decimal($value);

        return $normalized === null ? null : (float) $normalized;
    }
}
