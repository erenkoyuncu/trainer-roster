<?php

declare(strict_types=1);

// CLI only. Synthetic data, private temporary PHP sessions, in-memory SQLite.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!extension_loaded('pdo_sqlite') || !extension_loaded('mbstring')) {
    fwrite(STDERR, "Missing required extensions: pdo_sqlite and mbstring.\n"); exit(77);
}
require dirname(__DIR__) . '/bootstrap/app.php';
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Services\AuthService;
use App\Services\LoginThrottle;
use App\Services\UserService;

$dir = sys_get_temp_dir() . '/gym-auth-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
register_shutdown_function(static function () use ($dir) {
    if (session_status() === PHP_SESSION_ACTIVE) { session_destroy(); }
    foreach (glob($dir . '/*') as $file) { unlink($file); }
    rmdir($dir);
});
ini_set('session.save_path', $dir);
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_start();
ob_start(); // PHP session regeneration / cookie calls require unsent headers.
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$prop = new ReflectionProperty(Database::class, 'connection');
$prop->setAccessible(true);
$prop->setValue(null, $pdo);
foreach (glob(base_path('database/migrations/*.sql')) as $file) {
    $pdo->exec(file_get_contents($file));
}
$count = 0;
function check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('[FAIL] ' . $label); }
    $GLOBALS['count']++;
    echo '[PASS] ' . $label . PHP_EOL;
}
function scalar(string $sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function device(array $session = [], ?string $cookie = null): void {
    $_SESSION = $session;
    $_COOKIE = $cookie === null ? [] : ['remember_token' => $cookie];
    Auth::forgetUserCache();
}
try {
    $pdo->prepare("INSERT INTO users (role, first_name, last_name, email, password_hash) VALUES ('member','Test','Member','member@example.invalid',?)")
        ->execute([password_hash('test-password', PASSWORD_DEFAULT)]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (role, first_name, last_name, email, password_hash) VALUES ('admin','Test','Admin','admin@example.invalid',?)")
        ->execute([password_hash('admin-password', PASSWORD_DEFAULT)]);
    $admin = (int) $pdo->lastInsertId();
    $service = new AuthService();
    $oldCsrf = Csrf::token(); $oldSid = session_id();
    check($service->attempt('member@example.invalid', 'test-password', true, '192.0.2.1'), 'Valid login');
    check(Auth::id() === $id && session_id() !== $oldSid && Csrf::token() !== $oldCsrf, 'Session ID and CSRF rotated');
    $session = $_SESSION; $token = $_COOKIE['remember_token'];
    check(scalar('SELECT token_hash FROM user_tokens') === hash('sha256', $token), 'Only token hash stored');
    $expiry = scalar('SELECT expires_at FROM user_tokens');
    device([], $token); Auth::restoreFromRememberToken();
    $rotated = $_COOKIE['remember_token']; $other = $_SESSION;
    check(Auth::id() === $id && $rotated !== $token, 'Remember token restored and rotated');
    check(scalar('SELECT expires_at FROM user_tokens') === $expiry, 'Remember lifetime not extended');
    device([], $token); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Old remember token cannot be replayed');
    device([], $rotated); Auth::restoreFromRememberToken();
    check(Auth::check(), 'New token remains valid');
    device($session, $rotated); Auth::forgetCurrentDevice();
    check((int) scalar('SELECT COUNT(*) FROM user_tokens') === 0, 'Device token revoked by ID despite rotation');
    device($other); Auth::createRememberToken($id, 1);
    $secondToken = $_COOKIE['remember_token']; $secondSession = $_SESSION;
    $users = new UserService();
    check($users->changePassword($id, ['current_password'=>'test-password', 'new_password'=>'changed-password', 'new_password_confirmation'=>'changed-password']), 'Self password change');
    check((int) scalar('SELECT auth_version FROM users WHERE id = 1') === 2 && (int) scalar('SELECT COUNT(*) FROM user_tokens') === 0, 'Password change atomically revokes tokens and bumps stamp');
    Auth::keepCurrentSessionAfterPasswordChange($id, (int) $users->passwordVersion());
    check(Auth::id() === $id && (int) $_SESSION['auth_version'] === 2, 'Current self-change session retained');
    device($secondSession, $secondToken); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Other device session revoked');
    device([], $secondToken); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Other device remember token revoked');
    check(!$service->attempt('member@example.invalid', 'test-password', false, '192.0.2.1'), 'Old password rejected');
    check($service->attempt('member@example.invalid', 'changed-password', true, '192.0.2.1'), 'New password accepted');
    $beforeAdmin = $_SESSION; $beforeAdminToken = $_COOKIE['remember_token'];
    $input = ['role'=>'member', 'status'=>'active', 'first_name'=>'Test', 'last_name'=>'Member', 'email'=>'member@example.invalid', 'password'=>'admin-reset-password', 'password_confirmation'=>'admin-reset-password'];
    check($users->update($id, $input, $admin), 'Admin password reset');
    check((int) scalar('SELECT auth_version FROM users WHERE id = 1') === 3 && (int) scalar('SELECT COUNT(*) FROM user_tokens') === 0, 'Admin reset revokes tokens and sessions');
    device($beforeAdmin, $beforeAdminToken); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Admin reset invalidates active session');
    check($service->attempt('member@example.invalid', 'admin-reset-password', true, '192.0.2.1'), 'Admin reset password accepted');
    $beforePassive = $_SESSION;
    $input['password'] = $input['password_confirmation'] = ''; $input['status'] = 'passive';
    check($users->update($id, $input, $admin), 'Admin deactivation');
    device($beforePassive); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Passive account session rejected');
    $input['status'] = 'active';
    check($users->update($id, $input, $admin), 'Admin reactivation');
    device($beforePassive); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Reactivation does not revive old session');
    check($service->attempt('member@example.invalid', 'admin-reset-password', false, '192.0.2.1'), 'Login without remember');
    $_SESSION['last_activity'] = time() - 999999; Auth::forgetUserCache(); Auth::restoreFromRememberToken();
    check(!Auth::check(), 'Idle session without remember expires');
    check($service->attempt('member@example.invalid', 'admin-reset-password', true, '192.0.2.1'), 'Remember login before logout');
    unset($_COOKIE['remember_token']); Auth::logout();
    check(!Auth::check() && (int) scalar('SELECT COUNT(*) FROM user_tokens') === 0, 'Logout revokes remembered device even without cookie');
    $t = new LoginThrottle(); $pdo->exec('DELETE FROM login_attempts');
    for ($i=0; $i<5; $i++) {
        if ($service->attempt('member@example.invalid', 'incorrect', false, '192.0.2.20')) {
            throw new RuntimeException('Unexpected login success');
        }
    }
    check(!$service->attempt('member@example.invalid', 'admin-reset-password', false, '192.0.2.20'), 'AuthService enforces pair limit even for correct password');
    $pdo->exec('DELETE FROM login_attempts');
    for ($i=0; $i<5; $i++) { $t->recordFailure('pair@example.invalid', '192.0.2.10'); }
    check($t->tooManyAttempts('PAIR@example.invalid', '192.0.2.10'), 'Pair limit: 5 failures');
    check(!$t->tooManyAttempts('pair@example.invalid', '192.0.2.11'), 'Other IP not blocked by pair limit alone');
    for ($i=0; $i<10; $i++) { $t->recordFailure('account@example.invalid', '198.51.100.' . ($i+1)); }
    check($t->tooManyAttempts('account@example.invalid', '203.0.113.1'), 'Account limit: 10 across IPs');
    for ($i=0; $i<30; $i++) { $t->recordFailure('ip' . $i . '@example.invalid', '2001:db8::1'); }
    check($t->tooManyAttempts('another@example.invalid', '2001:0db8:0:0:0:0:0:1'), 'IP limit: 30 across accounts, canonical IPv6');
    $t->clear('ip0@example.invalid', '2001:db8::1');
    check($t->tooManyAttempts('another@example.invalid', '2001:db8::1'), 'Successful account clearing cannot reset IP bucket');
    $pdo->exec("UPDATE login_attempts SET attempted_at = datetime('now','-16 minutes')");
    check(!$t->tooManyAttempts('account@example.invalid', '2001:db8::1'), 'Rate limits expire');
    $t->purge(); check((int) scalar('SELECT COUNT(*) FROM login_attempts') === 0, 'Expired attempts purged');
    check($pdo->query('PRAGMA foreign_key_check')->fetchAll() === [], 'Foreign key consistency');
    echo $count . " auth regression checks passed.\n";
    ob_end_flush();
} catch (Throwable $e) {
    ob_end_flush(); fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1);
}
