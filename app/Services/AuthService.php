<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use PDO;

class AuthService
{
    /** @var string|null Son basarisiz denemenin kullaniciya gosterilecek mesaji. */
    private $errorMessage;

    public function attempt(string $email, string $password, bool $remember = false, string $ip = ''): bool
    {
        $throttle = new LoginThrottle();
        $pdo = Database::connection();
        // Serialize checks and failure accounting across SQLite workers.
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $wait = $throttle->availableIn($email, $ip);
            if ($wait > 0) {
                $pdo->exec('COMMIT');
                $this->errorMessage = sprintf(t('Çok fazla başarısız giriş denemesi yapıldı. Lütfen %d dakika sonra tekrar deneyin.'), max(1, (int) ceil($wait / 60)));
                return false;
            }
            $user = $this->findByEmail($email);
            $hash = $user['password_hash'] ?? '$2y$12$nKVP2rrFmYBPOijPpJPZZ.optMVtH/ctr9nZ8b6YFKXG1BK5zeWFu';
            $verified = password_verify($password, $hash);
            if (!$user || $user['status'] !== 'active' || !$verified) {
                $throttle->recordFailure($email, $ip);
                $pdo->exec('COMMIT');
                $this->errorMessage = t('E-posta veya şifre hatalı.');
                return false;
            }
            $throttle->clear($email, $ip);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
        Auth::forgetCurrentDevice();
        Auth::login((int) $user['id'], (int) $user['auth_version']);
        if ($remember) {
            Auth::createRememberToken((int) $user['id'], (int) $user['auth_version']);
        }

        $this->errorMessage = null;

        return true;
    }

    public function errorMessage(): string
    {
        return $this->errorMessage ?? t('E-posta veya şifre hatalı.');
    }

    public function logout(): void
    {
        Auth::logout();
    }

    private function findByEmail(string $email): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, password_hash, status, auth_version
             FROM users
             WHERE lower(email) = lower(:email)
             LIMIT 1'
        );

        $stmt->execute([':email' => trim($email)]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }
}
