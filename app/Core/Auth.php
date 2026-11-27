<?php

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use PDO;

class Auth
{
    /** Remember token varsayilan omru (gun). */
    private const REMEMBER_DAYS = 90;

    private static $user;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user ? (int) $user['id'] : null;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return null;
        }
        $stmt = Database::connection()->prepare(
            'SELECT id, role, first_name, last_name, email, phone, status, auth_version
             FROM users WHERE id = :id AND status = :status LIMIT 1'
        );
        $stmt->execute([':id' => $userId, ':status' => 'active']);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!$user || !isset($_SESSION['auth_version']) || (int) $_SESSION['auth_version'] !== (int) $user['auth_version']) {
            self::clearSession();
            self::forgetRememberCookie();
            return null;
        }
        self::$user = $user;
        return $user;
    }

    public static function forgetUserCache(): void
    {
        self::$user = null;
    }

    /** Use only the version captured during successful credential/token verification. */
    public static function login(int $userId, int $version): void
    {
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Session regeneration failed.');
        }
        $_SESSION = ['user_id' => $userId, 'auth_version' => $version, 'last_activity' => time()];
        self::$user = null;
    }

    /** Preserve only the device which just changed its own password. */
    public static function keepCurrentSessionAfterPasswordChange(int $userId, int $version): void
    {
        $previous = $_SESSION['auth_version'] ?? null;
        self::forgetRememberCookie();
        if ((int) ($_SESSION['user_id'] ?? 0) !== $userId || $previous === null || (int) $previous + 1 !== $version) {
            self::logout();
            return;
        }
        self::login($userId, $version);
        // A second concurrent reset must not be adopted by this session.
        self::user();
    }

    public static function createRememberToken(int $userId, int $version, int $days = self::REMEMBER_DAYS): void
    {
        self::purgeExpiredTokens();
        $plainToken = self::newPlainToken();
        $expiresAt = utc_now('+' . $days . ' days');
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "INSERT INTO user_tokens (user_id, token_hash, device_name, expires_at)
             SELECT id, :hash, :device, :expires FROM users
             WHERE id = :id AND auth_version = :version AND status = 'active'"
        );
        $stmt->execute([':id' => $userId, ':version' => $version, ':hash' => self::hashToken($plainToken),
            ':device' => self::deviceName(), ':expires' => $expiresAt]);
        if ($stmt->rowCount() === 1) {
            $_SESSION['remember_token_id'] = (int) $pdo->lastInsertId();
            self::setRememberCookie($plainToken, self::timestampFromUtc($expiresAt));
        }
    }

    /** Explicit login supersedes any remember token presented by this device. */
    public static function forgetCurrentDevice(): void
    {
        self::deleteCurrentRememberToken();
        unset($_SESSION['remember_token_id']);
        self::forgetRememberCookie();
    }

    public static function restoreFromRememberToken(): void
    {
        if (!empty($_SESSION['user_id'])) {
            if (!self::user()) {
                return; // Revoked sessions must never silently restore.
            }
            $idle = max(1, (int) env('SESSION_LIFETIME', '120')) * 60;
            if (time() - (int) ($_SESSION['last_activity'] ?? 0) < $idle) {
                $_SESSION['last_activity'] = time();
                return;
            }
            self::clearSession();
        }
        $cookie = $_COOKIE['remember_token'] ?? null;
        if (!is_string($cookie) || !preg_match('/^[a-f0-9]{64}$/D', $cookie)) {
            return;
        }
        $hash = self::hashToken($cookie);
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT ut.id AS token_id, ut.user_id, ut.expires_at, u.auth_version
             FROM user_tokens ut JOIN users u ON u.id = ut.user_id
             WHERE ut.token_hash = :hash AND datetime(ut.expires_at) > datetime(:now)
             AND u.status = 'active' LIMIT 1"
        );
        $stmt->execute([':hash' => $hash, ':now' => utc_now()]);
        $token = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!$token) {
            // Do not send a deleting Set-Cookie: a concurrent successful rotation
            // may already have issued a fresh cookie to this browser.
            unset($_COOKIE['remember_token']);
            return;
        }
        $plainToken = self::newPlainToken();
        $stmt = $pdo->prepare(
            "UPDATE user_tokens SET token_hash = :new_hash, device_name = :device, last_used_at = CURRENT_TIMESTAMP
             WHERE id = :id AND token_hash = :old_hash AND datetime(expires_at) > datetime(:now)
             AND EXISTS (SELECT 1 FROM users WHERE id = user_tokens.user_id AND status = 'active' AND auth_version = :version)"
        );
        $stmt->execute([':new_hash' => self::hashToken($plainToken), ':device' => self::deviceName(),
            ':id' => $token['token_id'], ':old_hash' => $hash, ':now' => utc_now(), ':version' => $token['auth_version']]);
        if ($stmt->rowCount() !== 1) {
            unset($_COOKIE['remember_token']);
            return;
        }
        self::login((int) $token['user_id'], (int) $token['auth_version']);
        $_SESSION['remember_token_id'] = (int) $token['token_id'];
        self::setRememberCookie($plainToken, self::timestampFromUtc($token['expires_at']));
    }

    public static function logout(): void
    {
        self::forgetCurrentDevice();
        self::clearSession();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            if (ini_get('session.use_cookies')) {
                setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'],
                    'domain' => $params['domain'], 'secure' => $params['secure'],
                    'httponly' => $params['httponly'], 'samesite' => $params['samesite'] ?? 'Lax']);
            }
            session_destroy();
        }
    }

    public static function purgeExpiredTokens(): void
    {
        Database::connection()->prepare('DELETE FROM user_tokens WHERE datetime(expires_at) <= datetime(:now)')
            ->execute([':now' => utc_now()]);
    }

    public static function secureCookies(): bool
    {
        return config('app.env', 'local') === 'production'
            || (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off' && $_SERVER['HTTPS'] !== '0');
    }

    public static function requireAuth(): void
    {
        if (self::check()) {
            return;
        }

        if ((new Request())->expectsJson()) {
            Response::error(t('Bu işlem için giriş yapmalısınız.'), [], 401);
        }

        redirect(url('/login'));
    }

    public static function requireRole(array $roles): void
    {
        self::requireAuth();

        $user = self::user();

        if (!$user || !in_array($user['role'], $roles, true)) {
            self::forbidden();
        }
    }

    /**
     * Tek noktadan 403 uretimi. Middleware katmani da bunu kullanir.
     */
    public static function forbidden(): void
    {
        if ((new Request())->expectsJson()) {
            Response::error(t('Bu işlem için yetkiniz bulunmuyor.'), [], 403);
        }

        http_response_code(403);
        View::render('errors.403', [], 'app');
        exit;
    }

    private static function deleteCurrentRememberToken(): void
    {
        $pdo = Database::connection();
        if (!empty($_SESSION['remember_token_id']) && !empty($_SESSION['user_id'])) {
            $pdo->prepare('DELETE FROM user_tokens WHERE id = :id AND user_id = :user')
                ->execute([':id' => $_SESSION['remember_token_id'], ':user' => $_SESSION['user_id']]);
        }
        $cookie = $_COOKIE['remember_token'] ?? null;
        if (is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D', $cookie)) {
            $pdo->prepare('DELETE FROM user_tokens WHERE token_hash = :hash')
                ->execute([':hash' => self::hashToken($cookie)]);
        }
    }

    private static function newPlainToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * UTC timestamp degerini cookie expires icin unix timestamp'e cevirir.
     */
    private static function timestampFromUtc(string $utcDateTime): int
    {
        try {
            return (new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC')))->getTimestamp();
        } catch (Exception $e) {
            return time() + (self::REMEMBER_DAYS * 86400);
        }
    }

    private static function clearSession(): void
    {
        self::$user = null;
        $_SESSION = [];
    }

    private static function setRememberCookie(string $token, int $expires): void
    {
        setcookie('remember_token', $token, [
            'expires' => $expires,
            'path' => '/',
            'domain' => '',
            'secure' => self::secureCookies(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        $_COOKIE['remember_token'] = $token;
    }

    private static function forgetRememberCookie(): void
    {
        setcookie('remember_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'domain' => '',
            'secure' => self::secureCookies(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        unset($_COOKIE['remember_token']);
    }

    private static function deviceName(): string
    {
        $agent = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Device'));

        return mb_substr($agent, 0, 190);
    }
}
