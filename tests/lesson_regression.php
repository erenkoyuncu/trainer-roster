<?php

declare(strict_types=1);

// Run from CLI: php tests/lesson_regression.php. Never uses the app database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!extension_loaded('pdo_sqlite') || !extension_loaded('mbstring')) {
    fwrite(STDERR, "Missing required extensions: pdo_sqlite and mbstring.\n");
    exit(77);
}

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;
use App\Services\CreditService;
use App\Services\LessonService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$connection = new ReflectionProperty(Database::class, 'connection');
$connection->setAccessible(true);
$connection->setValue(null, $pdo);
foreach (glob(base_path('database/migrations/*.sql')) as $file) {
    $pdo->exec(file_get_contents($file));
}

$count = 0;
function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    $GLOBALS['count']++;
    echo "[PASS] {$message}\n";
}
function user(PDO $pdo, string $role, string $name): array
{
    $pdo->prepare('INSERT INTO users (role, first_name, last_name, email, password_hash) VALUES (?, ?, ?, ?, ?)')
        ->execute([$role, $name, 'Test', $name . '@example.invalid', password_hash('test-only', PASSWORD_DEFAULT)]);
    return ['id' => (int) $pdo->lastInsertId(), 'role' => $role];
}
function payload(array $trainer, string $start, string $end, array $extra = []): array
{
    return array_replace(['title' => 'Regression lesson', 'lesson_type' => 'group', 'capacity' => '3',
        'trainer_id' => $trainer['id'], 'start_at' => '2030-01-01T' . $start,
        'end_at' => '2030-01-01T' . $end, 'status' => 'active'], $extra);
}
function balance(PDO $pdo, int $id): int
{
    $stmt = $pdo->prepare('SELECT remaining_credits FROM member_packages WHERE id = ?');
    $stmt->execute([$id]);
    return (int) $stmt->fetchColumn();
}
function movements(PDO $pdo, int $lessonId, string $type): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM credit_transactions WHERE lesson_id = ? AND transaction_type = ?');
    $stmt->execute([$lessonId, $type]);
    return (int) $stmt->fetchColumn();
}
$admin = user($pdo, 'admin', 'admin');
$t1 = user($pdo, 'trainer', 'trainer1');
$t2 = user($pdo, 'trainer', 'trainer2');
$m1 = user($pdo, 'member', 'member1');
$m2 = user($pdo, 'member', 'member2');
$credits = new CreditService();
$service = new LessonService();
$p1 = $credits->createPackage($m1['id'], ['package_size' => 5]);
$p2 = $credits->createPackage($m2['id'], ['package_size' => 5]);
check($p1 !== null && $p2 !== null, 'Synthetic packages created');
$a = $service->create(payload($t1, '09:00', '10:00'), $t1);
check($a !== null, 'Lesson created');
check($service->create(payload($t1, '09:30', '10:30'), $t1) === null, 'Overlapping trainer lesson rejected');
$b = $service->create(payload($t2, '10:00', '11:00'), $t2);
check($b !== null && $service->addParticipant($a, $m1['id'], $t1) && $service->addParticipant($b, $m1['id'], $t2), 'Back-to-back member lessons allowed');
check(!$service->update($a, payload($t1, '10:00', '11:00'), $t1) && isset($service->errors()['start_at']), 'Reschedule rejects member conflict across trainers');
check($service->find($a)['start_at'] === local_to_utc('2030-01-01T09:00'), 'Rejected update leaves original time intact');
check($service->setParticipantStatus($a, $m1['id'], 'cancelled', $t1), 'Participant cancelled');
check($service->update($a, payload($t1, '10:00', '11:00'), $t1), 'Cancelled participant does not block reschedule');
check(!$service->setParticipantStatus($a, $m1['id'], 'reserved', $t1), 'Conflicting participant reactivation rejected');
check($service->update($a, payload($t1, '09:00', '10:00'), $t1), 'Nonconflicting reschedule succeeds');
check($service->setParticipantStatus($a, $m1['id'], 'attended', $t1) && balance($pdo, $p1) === 4, 'Attendance charges original package');
check($service->setParticipantStatus($a, $m1['id'], 'attended', $t1) && movements($pdo, $a, 'lesson_attended') === 1, 'Repeated attendance does not double charge');
check(!$service->setStatus($a, 'cancelled', $t2) && !$service->setParticipantStatus($a, $m1['id'], 'absent', $t2) && !$service->addParticipant($a, $m2['id'], $t2), 'Other trainer cannot mutate lesson');
check($service->addParticipant($a, $m2['id'], $t1) && $service->setParticipantStatus($a, $m2['id'], 'attended', $t1), 'Second participant charged');
// Fail the metadata write after refunds, proving that all changes roll back together.
$pdo->exec("CREATE TRIGGER fail_edit BEFORE UPDATE OF title ON lessons BEGIN SELECT RAISE(ABORT, 'test failure'); END;");
check(!$service->update($a, payload($t1, '09:00', '10:00', ['status' => 'cancelled']), $t1), 'Injected metadata failure rejects cancellation');
check($service->find($a)['status'] === 'active' && balance($pdo, $p1) === 4 && balance($pdo, $p2) === 4 && movements($pdo, $a, 'attendance_reverted') === 0, 'Refunds and lesson status roll back together');
$pdo->exec('DROP TRIGGER fail_edit');
check($service->update($a, payload($t1, '09:00', '10:00', ['status' => 'cancelled']), $t1), 'Edit-form cancellation succeeds');
check(balance($pdo, $p1) === 5 && balance($pdo, $p2) === 5 && movements($pdo, $a, 'attendance_reverted') === 2, 'Both original packages refunded exactly once');
check($service->attendanceSummary($a)['attended'] === 2, 'Historical attendance preserved');
check($service->setStatus($a, 'cancelled', $admin) && movements($pdo, $a, 'attendance_reverted') === 2, 'Repeated cancellation is idempotent');
check(!$service->setStatus($a, 'active', $admin) && !$service->update($a, payload($t1, '09:00', '10:00'), $admin), 'Both paths reject cancelled lesson reopening');
check(!$service->setParticipantStatus($a, $m1['id'], 'absent', $t1) && $service->lastCreditMovement() === null, 'Cancelled lesson attendance immutable');
check($service->setParticipantStatus($b, $m1['id'], 'attended', $t2) && $service->setStatus($b, 'cancelled', $t2) && balance($pdo, $p1) === 5, 'Direct cancellation refunds credit');
check($service->create(payload($t1, '09:00', '10:00'), $t1) !== null, 'Cancelled lesson no longer blocks trainer');
check($service->create(payload($t2, '11:00', '12:00', ['lesson_type' => 'private', 'capacity' => '1', 'member_id' => $m1['id']]), $t2) === null, 'Unassigned private member rejected');
check($service->trainerConflict($t2['id'], local_to_utc('2030-01-01T11:00'), local_to_utc('2030-01-01T12:00')) === null, 'Failed private booking rolls back lesson insert');
check($pdo->query('PRAGMA foreign_key_check')->fetchAll() === [], 'Foreign key consistency');
echo "{$count} regression checks passed.\n";
