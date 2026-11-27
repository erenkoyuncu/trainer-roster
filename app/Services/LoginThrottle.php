<?php

namespace App\Services;

use App\Core\Database;
use PDO;

/** Three sliding-window limits. AuthService serializes check and write. */
class LoginThrottle
{
    private const DECAY_MINUTES = 15;

    public function tooManyAttempts(string $email, string $ip): bool
    {
        return $this->availableIn($email, $ip) > 0;
    }

    public function availableIn(string $email, string $ip): int
    {
        $wait = 0;
        $stmt = Database::connection()->prepare(
            'SELECT attempted_at FROM login_attempts WHERE identifier = :identifier
             AND attempted_at > :threshold ORDER BY attempted_at DESC, id DESC LIMIT 1 OFFSET :offset'
        );
        foreach ($this->buckets($email, $ip) as $identifier => $limit) {
            $stmt->bindValue(':identifier', $identifier);
            $stmt->bindValue(':threshold', $this->threshold());
            $stmt->bindValue(':offset', $limit - 1, PDO::PARAM_INT);
            $stmt->execute();
            $at = $stmt->fetchColumn();
            $stmt->closeCursor();
            if ($at !== false) {
                $wait = max($wait, strtotime($at . ' UTC') + self::DECAY_MINUTES * 60 - time());
            }
        }
        return $wait;
    }

    public function recordFailure(string $email, string $ip): void
    {
        $stmt = Database::connection()->prepare('INSERT INTO login_attempts (identifier, ip_address) VALUES (:identifier, NULL)');
        foreach ($this->buckets($email, $ip) as $identifier => $limit) {
            $stmt->execute([':identifier' => $identifier]);
        }
        $this->purge();
    }

    /** Success clears this pair and account only; IP failures survive. */
    public function clear(string $email, string $ip): void
    {
        $keys = array_keys($this->buckets($email, $ip));
        Database::connection()->prepare('DELETE FROM login_attempts WHERE identifier IN (?, ?)')
            ->execute([$keys[0], $keys[1]]);
        $this->purge();
    }

    public function purge(): void
    {
        Database::connection()->prepare('DELETE FROM login_attempts WHERE attempted_at <= :threshold')
            ->execute([':threshold' => $this->threshold()]);
    }

    private function threshold(): string
    {
        return utc_now('-' . self::DECAY_MINUTES . ' minutes');
    }

    private function buckets(string $email, string $ip): array
    {
        $email = mb_strtolower(trim($email));
        // Canonicalize equivalent IPv6 representations. Never trust proxy headers.
        $packed = @inet_pton($ip);
        $ip = $packed === false ? 'unknown' : inet_ntop($packed);
        return [
            hash('sha256', $email . '|' . $ip) => 5,
            hash('sha256', 'account:' . $email) => 10,
            hash('sha256', 'ip:' . $ip) => 30,
        ];
    }
}
