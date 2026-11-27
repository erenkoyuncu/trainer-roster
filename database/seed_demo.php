<?php

declare(strict_types=1);

/**
 * Local-only synthetic demo fixture. Run once on a separate demo database.
 * Requires APP_ENV=local, DB_DATABASE=database/demo.sqlite, and --demo.
 * Existing non-admin accounts are never reset or modified.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;
use App\Services\MeasurementService;
use App\Services\NutritionService;

const DEMO_PASSWORD = 'Demo1234!';

$expected = realpath(base_path('database')) . DIRECTORY_SEPARATOR . 'demo.sqlite';
if (config('app.env') !== 'local' || ($argv[1] ?? '') !== '--demo' || $argc !== 2
    || config('database.database') !== $expected) {
    fwrite(STDERR, "Demo seeding requires APP_ENV=local, DB_DATABASE=database/demo.sqlite and --demo.\n");
    exit(1);
}
$pdo = Database::connection();
$pdo->exec('BEGIN IMMEDIATE');
try {
    $accounts = $pdo->query('SELECT role, status FROM users')->fetchAll();
    if (count($accounts) !== 1 || $accounts[0]['role'] !== 'admin' || $accounts[0]['status'] !== 'active') {
        throw new RuntimeException('Demo seeding requires a fresh database with exactly one active admin. No changes made.');
    }
    foreach (['trainer_profiles', 'member_profiles', 'trainer_members', 'lessons', 'lesson_members', 'calendar_events', 'daily_nutrition', 'body_measurements', 'member_packages', 'credit_transactions', 'notes', 'trainer_member_notes'] as $table) {
        if ((int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() !== 0) {
            throw new RuntimeException('Demo database must have no existing business records.');
        }
    }


$stats = [
    'users' => ['created' => 0, 'updated' => 0],
    'profiles' => ['created' => 0, 'updated' => 0],
    'assignments' => ['created' => 0, 'updated' => 0],
    'lessons' => ['created' => 0, 'updated' => 0],
    'participants' => ['created' => 0, 'updated' => 0],
    'calendar_events' => ['created' => 0, 'updated' => 0],
    'nutrition' => ['created' => 0, 'updated' => 0],
    'measurements' => ['created' => 0, 'updated' => 0],
    'packages' => ['created' => 0, 'updated' => 0],
    'notes' => ['created' => 0, 'updated' => 0],
    'trainer_notes' => ['created' => 0, 'updated' => 0],
];

/* ====================================================================== */
/* Tarih yardimcilari — hepsi business_today() esas alinir                 */
/* ====================================================================== */

$today = business_today();

/** Business date kaydirma (timestamp/timezone mantigi kullanilmaz). */
$day = static function (int $offset) use ($today): string {
    $sign = $offset >= 0 ? '+' : '-';

    return (new DateTimeImmutable($today))
        ->modify($sign . abs($offset) . ' days')
        ->format('Y-m-d');
};

/** Europe/Istanbul yerel saatini UTC timestamp'e cevirir. */
$at = static function (int $dayOffset, string $time) use ($day): string {
    return (string) local_to_utc($day($dayOffset) . 'T' . $time);
};

/* ====================================================================== */
/* Kullanicilar                                                           */
/* ====================================================================== */

/**
 * E-posta anahtariyla kullanici olusturur veya gunceller.
 * Sifre her calistirmada password_hash() ile yeniden yazilir (duz metin yok).
 */
$upsertUser = static function (array $user) use ($pdo, &$stats): int {
    $find = $pdo->prepare('SELECT id FROM users WHERE lower(email) = lower(:email) LIMIT 1');
    $find->execute([':email' => $user['email']]);
    $id = $find->fetchColumn();

    $params = [
        ':role' => $user['role'],
        ':first_name' => $user['first_name'],
        ':last_name' => $user['last_name'],
        ':email' => $user['email'],
        ':phone' => $user['phone'] ?? null,
        ':password_hash' => password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT),
        ':status' => 'active',
        ':updated_at' => utc_now(),
    ];

    if ($id !== false) {
        $params[':id'] = (int) $id;

        $pdo->prepare(
            'UPDATE users
             SET role = :role, first_name = :first_name, last_name = :last_name,
                 email = :email, phone = :phone, password_hash = :password_hash,
                 status = :status, updated_at = :updated_at
             WHERE id = :id'
        )->execute($params);

        $stats['users']['updated']++;

        return (int) $id;
    }

    $pdo->prepare(
        'INSERT INTO users (role, first_name, last_name, email, phone, password_hash, status, updated_at)
         VALUES (:role, :first_name, :last_name, :email, :phone, :password_hash, :status, :updated_at)'
    )->execute($params);

    $stats['users']['created']++;

    return (int) $pdo->lastInsertId();
};

/** trainer_profiles / member_profiles — user_id UNIQUE oldugu icin upsert. */
$upsertProfile = static function (string $table, int $userId, array $columns) use ($pdo, &$stats): void {
    $find = $pdo->prepare('SELECT id FROM ' . $table . ' WHERE user_id = :user_id LIMIT 1');
    $find->execute([':user_id' => $userId]);
    $exists = $find->fetchColumn();

    $params = [':user_id' => $userId, ':updated_at' => utc_now()];
    foreach ($columns as $column => $value) {
        $params[':' . $column] = $value;
    }

    if ($exists !== false) {
        $sets = [];
        foreach (array_keys($columns) as $column) {
            $sets[] = $column . ' = :' . $column;
        }

        $pdo->prepare(
            'UPDATE ' . $table . ' SET ' . implode(', ', $sets)
            . ', updated_at = :updated_at WHERE user_id = :user_id'
        )->execute($params);

        $stats['profiles']['updated']++;

        return;
    }

    $names = array_keys($columns);
    $pdo->prepare(
        'INSERT INTO ' . $table . ' (user_id, ' . implode(', ', $names) . ', updated_at)
         VALUES (:user_id, :' . implode(', :', $names) . ', :updated_at)'
    )->execute($params);

    $stats['profiles']['created']++;
};

$trainerId = $upsertUser([
    'role' => 'trainer',
    'first_name' => 'Mert',
    'last_name' => 'Yılmaz',
    'email' => 'trainer@gym.test',
    'phone' => null,
]);

$upsertProfile('trainer_profiles', $trainerId, [
    'specialization' => 'Fonksiyonel Antrenman & Fitness',
    'experience_years' => 7,
    'bio' => 'Kuvvet, kondisyon ve kişiye özel antrenman programları üzerine çalışan personal trainer.',
]);

$memberId = $upsertUser([
    'role' => 'member',
    'first_name' => 'Alex',
    'last_name' => 'Demir',
    'email' => 'member@gym.test',
    'phone' => null,
]);

$upsertProfile('member_profiles', $memberId, [
    'height' => 180,
    'target_weight' => 80,
    'activity_level' => 'moderate',
    'daily_calorie_target' => 2400,
]);

$member2Id = $upsertUser([
    'role' => 'member',
    'first_name' => 'Deniz',
    'last_name' => 'Kaya',
    'email' => 'member2@gym.test',
    'phone' => null,
]);

$upsertProfile('member_profiles', $member2Id, [
    'height' => 168,
    'target_weight' => 62,
    'activity_level' => 'active',
    'daily_calorie_target' => 2000,
]);

/* ====================================================================== */
/* Atama — YALNIZ Alex. Deniz bilincli olarak atanmaz (ownership demosu).   */
/* ====================================================================== */

$find = $pdo->prepare(
    'SELECT id FROM trainer_members WHERE trainer_id = :trainer_id AND member_id = :member_id LIMIT 1'
);
$find->execute([':trainer_id' => $trainerId, ':member_id' => $memberId]);
$assignmentId = $find->fetchColumn();

$assignmentParams = [
    ':trainer_id' => $trainerId,
    ':member_id' => $memberId,
    ':start_date' => $day(-30),
    ':end_date' => $day(90),
    ':status' => 'active',
    ':notes' => 'Demo PT danışan ilişkisi',
    ':updated_at' => utc_now(),
];

if ($assignmentId !== false) {
    $assignmentParams[':id'] = (int) $assignmentId;
    $pdo->prepare(
        'UPDATE trainer_members
         SET start_date = :start_date, end_date = :end_date, status = :status,
             notes = :notes, updated_at = :updated_at
         WHERE id = :id AND trainer_id = :trainer_id AND member_id = :member_id'
    )->execute($assignmentParams);
    $stats['assignments']['updated']++;
} else {
    $pdo->prepare(
        'INSERT INTO trainer_members (trainer_id, member_id, start_date, end_date, status, notes, updated_at)
         VALUES (:trainer_id, :member_id, :start_date, :end_date, :status, :notes, :updated_at)'
    )->execute($assignmentParams);
    $stats['assignments']['created']++;
}

/* ====================================================================== */
/* Dersler ve katilimcilar                                                */
/* ====================================================================== */

/** Anahtar: trainer_id + title + start_at. */
$upsertLesson = static function (array $lesson) use ($pdo, &$stats): int {
    $find = $pdo->prepare(
        'SELECT id FROM lessons
         WHERE trainer_id = :trainer_id AND title = :title AND start_at = :start_at
         LIMIT 1'
    );
    $find->execute([
        ':trainer_id' => $lesson['trainer_id'],
        ':title' => $lesson['title'],
        ':start_at' => $lesson['start_at'],
    ]);
    $id = $find->fetchColumn();

    $params = [
        ':title' => $lesson['title'],
        ':lesson_type' => $lesson['lesson_type'],
        ':trainer_id' => $lesson['trainer_id'],
        ':start_at' => $lesson['start_at'],
        ':end_at' => $lesson['end_at'],
        ':capacity' => $lesson['capacity'],
        ':description' => $lesson['description'] ?? null,
        ':status' => $lesson['status'],
        ':updated_at' => utc_now(),
    ];

    if ($id !== false) {
        $params[':id'] = (int) $id;
        $pdo->prepare(
            'UPDATE lessons
             SET title = :title, lesson_type = :lesson_type, trainer_id = :trainer_id,
                 start_at = :start_at, end_at = :end_at, capacity = :capacity,
                 description = :description, status = :status, updated_at = :updated_at
             WHERE id = :id'
        )->execute($params);
        $stats['lessons']['updated']++;

        return (int) $id;
    }

    $pdo->prepare(
        'INSERT INTO lessons (title, lesson_type, trainer_id, start_at, end_at, capacity, description, status, updated_at)
         VALUES (:title, :lesson_type, :trainer_id, :start_at, :end_at, :capacity, :description, :status, :updated_at)'
    )->execute($params);
    $stats['lessons']['created']++;

    return (int) $pdo->lastInsertId();
};

/** UNIQUE(lesson_id, member_id) — durum guncellenir, satir cogalmaz. */
$upsertParticipant = static function (int $lessonId, int $participantId, string $status) use ($pdo, &$stats): void {
    $find = $pdo->prepare(
        'SELECT id FROM lesson_members WHERE lesson_id = :lesson_id AND member_id = :member_id LIMIT 1'
    );
    $find->execute([':lesson_id' => $lessonId, ':member_id' => $participantId]);
    $id = $find->fetchColumn();

    if ($id !== false) {
        $pdo->prepare('UPDATE lesson_members SET status = :status WHERE id = :id')
            ->execute([':status' => $status, ':id' => (int) $id]);
        $stats['participants']['updated']++;

        return;
    }

    $pdo->prepare(
        'INSERT INTO lesson_members (lesson_id, member_id, status, joined_at)
         VALUES (:lesson_id, :member_id, :status, :joined_at)'
    )->execute([
        ':lesson_id' => $lessonId,
        ':member_id' => $participantId,
        ':status' => $status,
        ':joined_at' => utc_now(),
    ]);
    $stats['participants']['created']++;
};

$lessons = [
    [
        'title' => 'PT Kuvvet Antrenmanı',
        'lesson_type' => 'private',
        'capacity' => 1,
        'start' => [0, '18:00'],
        'end' => [0, '19:00'],
        'status' => 'active',
        'description' => 'Kişiye özel kuvvet seansı.',
        'participants' => [[$memberId, 'reserved']],
    ],
    [
        'title' => 'Fonksiyonel Antrenman',
        'lesson_type' => 'group',
        'capacity' => 12,
        'start' => [0, '20:00'],
        'end' => [0, '21:00'],
        'status' => 'active',
        'description' => 'Tüm vücut fonksiyonel grup dersi.',
        'participants' => [[$memberId, 'reserved'], [$member2Id, 'reserved']],
    ],
    [
        'title' => 'Core & Mobility',
        'lesson_type' => 'group',
        'capacity' => 15,
        'start' => [1, '19:00'],
        'end' => [1, '20:00'],
        'status' => 'active',
        'description' => 'Merkez bölge kuvveti ve hareketlilik.',
        'participants' => [[$memberId, 'reserved']],
    ],
    [
        'title' => 'PT Alt Vücut',
        'lesson_type' => 'private',
        'capacity' => 1,
        'start' => [-3, '18:00'],
        'end' => [-3, '19:00'],
        'status' => 'completed',
        'description' => 'Bacak ve kalça odaklı seans.',
        'participants' => [[$memberId, 'attended']],
    ],
    [
        'title' => 'Sabah Grup Dersi',
        'lesson_type' => 'group',
        'capacity' => 10,
        'start' => [-9, '08:00'],
        'end' => [-9, '09:00'],
        'status' => 'completed',
        'description' => 'Sabah kondisyon grubu.',
        'participants' => [[$member2Id, 'attended']],
    ],
    [
        'title' => 'HIIT Grup Dersi',
        'lesson_type' => 'group',
        'capacity' => 10,
        'start' => [-6, '19:00'],
        'end' => [-6, '20:00'],
        'status' => 'completed',
        'description' => 'Yüksek yoğunluklu interval antrenman.',
        'participants' => [[$memberId, 'attended'], [$member2Id, 'absent']],
    ],

    /*
     * Haftalik program gorunumunu doldurmak icin bugun/yarin ek dersler.
     * Ayni egitmende saat cakismasi olmayacak sekilde secildi.
     */
    [
        'title' => 'PT Sabah Seansı',
        'lesson_type' => 'private',
        'capacity' => 1,
        'start' => [0, '07:30'],
        'end' => [0, '08:30'],
        'status' => 'active',
        'description' => 'Güne başlangıç özel seansı.',
        'participants' => [[$member2Id, 'reserved']],
    ],
    [
        'title' => 'Öğle Mobility',
        'lesson_type' => 'group',
        'capacity' => 8,
        'start' => [0, '12:00'],
        'end' => [0, '13:00'],
        'status' => 'active',
        'description' => 'Kısa hareketlilik seansı.',
        'participants' => [[$memberId, 'reserved']],
    ],
    [
        'title' => 'Sabah Kondisyon',
        'lesson_type' => 'group',
        'capacity' => 10,
        'start' => [1, '08:00'],
        'end' => [1, '09:00'],
        'status' => 'active',
        'description' => 'Sabah kondisyon grubu.',
        'participants' => [[$member2Id, 'reserved']],
    ],
    [
        'title' => 'PT Üst Vücut',
        'lesson_type' => 'private',
        'capacity' => 1,
        'start' => [1, '17:00'],
        'end' => [1, '18:00'],
        'status' => 'active',
        'description' => 'Sırt ve omuz odaklı seans.',
        'participants' => [[$memberId, 'reserved']],
    ],
    [
        'title' => 'Akşam Kondisyon',
        'lesson_type' => 'group',
        'capacity' => 12,
        'start' => [2, '19:00'],
        'end' => [2, '20:00'],
        'status' => 'active',
        'description' => 'Hafta ortası kondisyon grubu.',
        'participants' => [[$memberId, 'reserved'], [$member2Id, 'reserved']],
    ],
    /*
     * Dun bitti ama yoklamasi alinmadi: trainer dashboard "Yoklama Bekliyor"
     * ve haftalik programdaki uyari cipini gosterir. Otomatik absent YOKTUR.
     */
    [
        'title' => 'Dün Akşam Grup Dersi',
        'lesson_type' => 'group',
        'capacity' => 12,
        'start' => [-1, '19:00'],
        'end' => [-1, '20:00'],
        'status' => 'active',
        'description' => 'Yoklaması bekleyen ders.',
        'participants' => [[$memberId, 'reserved'], [$member2Id, 'reserved']],
    ],
];

foreach ($lessons as $lesson) {
    $lessonId = $upsertLesson([
        'title' => $lesson['title'],
        'lesson_type' => $lesson['lesson_type'],
        'trainer_id' => $trainerId,
        'start_at' => $at($lesson['start'][0], $lesson['start'][1]),
        'end_at' => $at($lesson['end'][0], $lesson['end'][1]),
        'capacity' => $lesson['capacity'],
        'description' => $lesson['description'],
        'status' => $lesson['status'],
    ]);

    foreach ($lesson['participants'] as [$participantId, $status]) {
        $upsertParticipant($lessonId, $participantId, $status);
    }
}

/* ====================================================================== */
/* Takvim — KISISEL etkinlikler. Dersler buraya KOPYALANMAZ.              */
/* ====================================================================== */

/** Anahtar: user_id + title + start_at. */
$upsertEvent = static function (array $event) use ($pdo, &$stats): void {
    $find = $pdo->prepare(
        'SELECT id FROM calendar_events
         WHERE user_id = :user_id AND title = :title AND start_at = :start_at
         LIMIT 1'
    );
    $find->execute([
        ':user_id' => $event['user_id'],
        ':title' => $event['title'],
        ':start_at' => $event['start_at'],
    ]);
    $id = $find->fetchColumn();

    $params = [
        ':user_id' => $event['user_id'],
        ':title' => $event['title'],
        ':description' => $event['description'] ?? null,
        ':event_type' => $event['event_type'],
        ':start_at' => $event['start_at'],
        ':end_at' => $event['end_at'] ?? null,
        ':reminder_at' => $event['reminder_at'] ?? null,
        ':status' => 'active',
        ':updated_at' => utc_now(),
    ];

    if ($id !== false) {
        $params[':id'] = (int) $id;
        $pdo->prepare(
            'UPDATE calendar_events
             SET description = :description, event_type = :event_type, end_at = :end_at,
                 reminder_at = :reminder_at, status = :status, updated_at = :updated_at
             WHERE id = :id AND user_id = :user_id AND title = :title AND start_at = :start_at'
        )->execute($params);
        $stats['calendar_events']['updated']++;

        return;
    }

    $pdo->prepare(
        'INSERT INTO calendar_events
            (user_id, title, description, event_type, start_at, end_at, reminder_at, status, updated_at)
         VALUES
            (:user_id, :title, :description, :event_type, :start_at, :end_at, :reminder_at, :status, :updated_at)'
    )->execute($params);
    $stats['calendar_events']['created']++;
};

$events = [
    // Alex
    ['user_id' => $memberId, 'title' => 'Sabah yürüyüşü', 'event_type' => 'workout',
     'start_at' => $at(0, '09:00'), 'end_at' => $at(0, '09:45'),
     'description' => 'Tempolu 45 dakika.'],
    ['user_id' => $memberId, 'title' => 'Su içmeyi unutma', 'event_type' => 'reminder',
     'start_at' => $at(0, '16:30'), 'reminder_at' => $at(0, '16:00'),
     'description' => 'Günlük su hedefi 3 litre.'],
    ['user_id' => $memberId, 'title' => 'Vücut ölçümü', 'event_type' => 'measurement',
     'start_at' => $at(1, '10:00'), 'reminder_at' => $at(1, '09:30')],
    ['user_id' => $memberId, 'title' => 'Dinlenme ve esneme', 'event_type' => 'personal',
     'start_at' => $at(2, '21:00'), 'end_at' => $at(2, '21:30')],

    // Deniz
    ['user_id' => $member2Id, 'title' => 'Sabah koşusu', 'event_type' => 'workout',
     'start_at' => $at(0, '07:30'), 'end_at' => $at(0, '08:15')],
    ['user_id' => $member2Id, 'title' => 'Yoga dersi', 'event_type' => 'personal',
     'start_at' => $at(1, '19:00'), 'end_at' => $at(1, '20:00')],

    // Mert (trainer)
    ['user_id' => $trainerId, 'title' => 'Program planlama', 'event_type' => 'personal',
     'start_at' => $at(1, '11:00'), 'end_at' => $at(1, '12:00'),
     'description' => 'Haftalık danışan programlarının hazırlanması.'],
];

foreach ($events as $event) {
    $upsertEvent($event);
}

/* ====================================================================== */
/* Beslenme — NutritionService kullanilir (UPSERT, dogal olarak idempotent)*/
/* ====================================================================== */

$nutrition = new NutritionService();

/**
 * Servis uzerinden kaydeder; kayit zaten varsa gunceller.
 * Deger listesi sabittir — random yoktur, her calistirmada ayni sonuc.
 */
$saveNutrition = static function (int $userId, string $date, array $values) use ($nutrition, $pdo, &$stats): void {
    $find = $pdo->prepare('SELECT id FROM daily_nutrition WHERE user_id = :user_id AND date = :date LIMIT 1');
    $find->execute([':user_id' => $userId, ':date' => $date]);
    $existed = $find->fetchColumn() !== false;

    if (!$nutrition->save(array_merge(['date' => $date], $values), $userId)) {
        throw new RuntimeException('Demo nutrition failed: ' . $date . ': ' . $nutrition->firstError());
    }

    $existed ? $stats['nutrition']['updated']++ : $stats['nutrition']['created']++;
};

/* Alex — son 14 gun. offset => [consumed, protein, carb, fat, water]
   4 gun once hedef asilmis (2600/2400) ki over-target UI gorulebilsin. */
$ekoNutrition = [
    13 => [2320, 148, 232, 71, 2600],
    12 => [2185, 139, 210, 66, 2400],
    11 => [2410, 155, 245, 74, 3000],
    10 => [2260, 142, 221, 68, 2800],
    9 => [2540, 168, 268, 82, 3200],
    8 => [2105, 133, 188, 58, 2200],
    7 => [2380, 151, 238, 72, 2900],
    6 => [2295, 146, 226, 69, 2500],
    5 => [2440, 159, 251, 77, 3100],
    4 => [2600, 172, 296, 88, 3500],
    3 => [2170, 136, 203, 61, 2300],
    2 => [2355, 150, 236, 73, 2700],
    1 => [2265, 144, 219, 67, 2450],
];

foreach ($ekoNutrition as $offset => [$consumed, $protein, $carb, $fat, $water]) {
    $saveNutrition($memberId, $day(-$offset), [
        'calorie_target' => 2400,
        'calorie_consumed' => $consumed,
        'protein' => $protein,
        'carbohydrate' => $carb,
        'fat' => $fat,
        'water_ml' => $water,
    ]);
}

// Bugun — dashboard'da gercek kalori/kalan/progress/makro gorunmesi icin.
$saveNutrition($memberId, $today, [
    'calorie_target' => 2400,
    'calorie_consumed' => 1850,
    'protein' => 145,
    'carbohydrate' => 190,
    'fat' => 62,
    'water_ml' => 2500,
    'notes' => 'Akşam antrenmanı öncesi güncel kayıt.',
]);

/* Deniz — son 5 gun (hedef 2000). */
$denizNutrition = [
    4 => [1940, 118, 195, 58, 2100],
    3 => [2060, 124, 212, 63, 2400],
    2 => [1875, 112, 181, 55, 1900],
    1 => [1990, 121, 199, 60, 2200],
    0 => [1760, 108, 172, 52, 1800],
];

foreach ($denizNutrition as $offset => [$consumed, $protein, $carb, $fat, $water]) {
    $saveNutrition($member2Id, $day(-$offset), [
        'calorie_target' => 2000,
        'calorie_consumed' => $consumed,
        'protein' => $protein,
        'carbohydrate' => $carb,
        'fat' => $fat,
        'water_ml' => $water,
    ]);
}

/* ====================================================================== */
/* Olcumler — MeasurementService (ayni gun icin ikinci kayit acmaz)       */
/* ====================================================================== */

$measurements = new MeasurementService();

/**
 * Kayit varsa gunceller, yoksa servis uzerinden olusturur.
 * MeasurementService::create() bilincli olarak duplicate acmaz.
 */
$saveMeasurement = static function (int $userId, string $date, array $values) use ($measurements, $pdo, &$stats): void {
    $existing = $measurements->findByDate($userId, $date);

    if ($existing !== null) {
        $sets = [];
        $params = [':id' => (int) $existing['id']];

        foreach ($values as $column => $value) {
            $sets[] = $column . ' = :' . $column;
            $params[':' . $column] = $value;
        }

        $pdo->prepare('UPDATE body_measurements SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
        $stats['measurements']['updated']++;

        return;
    }

    if ($measurements->create(array_merge(['measurement_date' => $date], $values), $userId) === null) {
        throw new RuntimeException('Demo measurement failed: ' . $date . ': ' . $measurements->firstError());
    }

    $stats['measurements']['created']++;
};

/* Alex — son ~6 haftada 6 kayit, tutarli bir ilerleme egrisi. */
$ekoMeasurements = [
    42 => ['weight' => 86.4, 'body_fat' => 20.4, 'muscle_mass' => 35.2],
    35 => ['weight' => 85.8, 'body_fat' => 20.0, 'muscle_mass' => 35.4],
    28 => ['weight' => 85.1, 'body_fat' => 19.6, 'muscle_mass' => 35.6],
    21 => ['weight' => 84.6, 'body_fat' => 19.2, 'muscle_mass' => 35.8],
    7 => ['weight' => 84.1, 'body_fat' => 18.9, 'muscle_mass' => 36.0],
];

foreach ($ekoMeasurements as $offset => $values) {
    $saveMeasurement($memberId, $day(-$offset), $values);
}

$saveMeasurement($memberId, $today, [
    'weight' => 83.7,
    'body_fat' => 18.5,
    'muscle_mass' => 36.2,
    'chest' => 104,
    'waist' => 88,
    'hip' => 100,
    'arm' => 36.5,
    'leg' => 58,
    'notes' => 'Demo ilerleme ölçümü.',
]);

/* Deniz — 3 kayit (Mert atanmadigi icin bu veriye ERISEMEZ). */
$denizMeasurements = [
    28 => ['weight' => 66.2, 'body_fat' => 25.1, 'muscle_mass' => 26.4],
    14 => ['weight' => 65.4, 'body_fat' => 24.6, 'muscle_mass' => 26.7],
    0 => ['weight' => 64.8, 'body_fat' => 24.1, 'muscle_mass' => 27.0, 'waist' => 74],
];

foreach ($denizMeasurements as $offset => $values) {
    $saveMeasurement($member2Id, $day(-$offset), $values);
}

/* ====================================================================== */
/* Paketler ve kredi defteri                                              */
/* ====================================================================== */

/*
 * Idempotanslik: demo paketleri notes alanindaki etiketle bulunur.
 * Kredi defteri APPEND-ONLY oldugu icin seed, gecmis attended derslerin
 * dusumlerini tutarli bir baslangic durumu olarak kurar; tekrar
 * calistirmada mukerrer defter satiri olusmaz.
 */
$demoPackage = static function (int $memberId, int $size, int $consumed, string $tag, ?string $expiresAt) use ($pdo, $day, &$stats): void {
    $find = $pdo->prepare(
        'SELECT id FROM member_packages WHERE member_id = :member_id AND notes = :notes LIMIT 1'
    );
    $find->execute([':member_id' => $memberId, ':notes' => $tag]);
    $packageId = $find->fetchColumn();

    $remaining = max(0, $size - $consumed);
    $status = $remaining > 0 ? 'active' : 'completed';

    if ($packageId !== false) {
        $pdo->prepare(
            'UPDATE member_packages
             SET package_size = :size, total_credits = :size, remaining_credits = :remaining,
                 started_at = :started_at, expires_at = :expires_at, status = :status, updated_at = :updated_at
             WHERE id = :id'
        )->execute([
            ':size' => $size,
            ':remaining' => $remaining,
            ':started_at' => $day(-30),
            ':expires_at' => $expiresAt,
            ':status' => $status,
            ':updated_at' => utc_now(),
            ':id' => (int) $packageId,
        ]);
        $stats['packages']['updated']++;

        return;
    }

    $pdo->prepare(
        'INSERT INTO member_packages
            (member_id, package_size, total_credits, remaining_credits, started_at, expires_at, status, notes, updated_at)
         VALUES
            (:member_id, :size, :size, :remaining, :started_at, :expires_at, :status, :notes, :updated_at)'
    )->execute([
        ':member_id' => $memberId,
        ':size' => $size,
        ':remaining' => $remaining,
        ':started_at' => $day(-30),
        ':expires_at' => $expiresAt,
        ':status' => $status,
        ':notes' => $tag,
        ':updated_at' => utc_now(),
    ]);
    $stats['packages']['created']++;
};

/** Defter satiri; ayni anahtar varsa tekrar yazilmaz. */
$demoTransaction = static function (array $row) use ($pdo): void {
    $sql = 'SELECT id FROM credit_transactions WHERE member_id = :member_id AND transaction_type = :type';
    $params = [':member_id' => $row['member_id'], ':type' => $row['transaction_type']];

    if (!empty($row['lesson_member_id'])) {
        $sql .= ' AND lesson_member_id = :lesson_member_id';
        $params[':lesson_member_id'] = $row['lesson_member_id'];
    } else {
        $sql .= ' AND package_id = :package_id AND lesson_member_id IS NULL';
        $params[':package_id'] = $row['package_id'];
    }

    $find = $pdo->prepare($sql . ' LIMIT 1');
    $find->execute($params);

    if ($find->fetchColumn() !== false) {
        return;
    }

    $pdo->prepare(
        'INSERT INTO credit_transactions
            (member_id, package_id, lesson_id, lesson_member_id, amount, transaction_type, description, created_at)
         VALUES
            (:member_id, :package_id, :lesson_id, :lesson_member_id, :amount, :transaction_type, :description, :created_at)'
    )->execute([
        ':member_id' => $row['member_id'],
        ':package_id' => $row['package_id'] ?? null,
        ':lesson_id' => $row['lesson_id'] ?? null,
        ':lesson_member_id' => $row['lesson_member_id'] ?? null,
        ':amount' => $row['amount'],
        ':transaction_type' => $row['transaction_type'],
        ':description' => $row['description'] ?? null,
        ':created_at' => utc_now(),
    ]);
};

/** Uyenin attended katilimlari (defter icin). */
$attendedParticipations = static function (int $memberId) use ($pdo): array {
    $stmt = $pdo->prepare(
        'SELECT lm.id AS lesson_member_id, l.id AS lesson_id, l.title
         FROM lesson_members lm
         INNER JOIN lessons l ON l.id = lm.lesson_id
         WHERE lm.member_id = :member_id AND lm.status = :status
         ORDER BY l.start_at ASC'
    );
    $stmt->execute([':member_id' => $memberId, ':status' => 'attended']);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
};

$seedPackage = static function (
    int $memberId,
    int $size,
    string $tag,
    ?string $expiresAt = null
) use ($pdo, $demoPackage, $demoTransaction, $attendedParticipations): void {
    $attended = $attendedParticipations($memberId);
    $demoPackage($memberId, $size, count($attended), $tag, $expiresAt);

    $find = $pdo->prepare('SELECT id FROM member_packages WHERE member_id = :member_id AND notes = :notes LIMIT 1');
    $find->execute([':member_id' => $memberId, ':notes' => $tag]);
    $packageId = (int) $find->fetchColumn();

    $demoTransaction([
        'member_id' => $memberId,
        'package_id' => $packageId,
        'amount' => $size,
        'transaction_type' => 'package_created',
        'description' => $size . ' derslik paket tanımlandı.',
    ]);

    foreach ($attended as $participation) {
        $demoTransaction([
            'member_id' => $memberId,
            'package_id' => $packageId,
            'lesson_id' => (int) $participation['lesson_id'],
            'lesson_member_id' => (int) $participation['lesson_member_id'],
            'amount' => -1,
            'transaction_type' => 'lesson_attended',
            'description' => $participation['title'] . ' — Geldi',
        ]);
    }
};

// Alex: 12 derslik paket, gecmis 2 attended ders -> 10 kredi kalir.
// Bitis tarihi rahat (+45 gun): normal aktif paket gorunumu.
$seedPackage($memberId, 12, 'Demo 12 derslik paket', $day(45));

// Deniz: 8 derslik paket, gecmis 1 attended ders -> 7 kredi kalir.
// Bitis tarihi yakin (+5 gun): 'suresi yaklasiyor' uyarisini gosterir.
$seedPackage($member2Id, 8, 'Demo 8 derslik paket', $day(5));
/* ====================================================================== */
/* Notlar — IKI AYRI DOMAIN                                               */
/* ====================================================================== */

/*
 * notes                : kullanicinin KENDI kisisel notlari (owner-private)
 * trainer_member_notes : trainer'in uye HAKKINDA tuttugu PT notlari
 *
 * Bu iki tablo seed icinde de birlestirilmez. Uye kendi kisisel notunu
 * gorur ama PT notlarini goremez; trainer ise tam tersi.
 *
 * Idempotanslik: kisisel not baslik+kullanici, PT notu ise metin+egitmen+uye
 * ile bulunur; tekrar calistirmada mukerrer satir olusmaz.
 */
$demoNote = static function (int $userId, string $title, string $content, int $pinned, string $noteDate) use ($pdo, &$stats): void {
    $find = $pdo->prepare('SELECT id FROM notes WHERE user_id = :user_id AND title = :title LIMIT 1');
    $find->execute([':user_id' => $userId, ':title' => $title]);
    $id = $find->fetchColumn();

    if ($id !== false) {
        $pdo->prepare(
            'UPDATE notes SET content = :content, note_date = :note_date,
                    is_pinned = :is_pinned, updated_at = :updated_at
             WHERE id = :id'
        )->execute([
            ':content' => $content,
            ':note_date' => $noteDate,
            ':is_pinned' => $pinned,
            ':updated_at' => utc_now(),
            ':id' => (int) $id,
        ]);
        $stats['notes']['updated']++;

        return;
    }

    $pdo->prepare(
        'INSERT INTO notes (user_id, title, content, note_date, is_pinned, updated_at)
         VALUES (:user_id, :title, :content, :note_date, :is_pinned, :updated_at)'
    )->execute([
        ':user_id' => $userId,
        ':title' => $title,
        ':content' => $content,
        ':note_date' => $noteDate,
        ':is_pinned' => $pinned,
        ':updated_at' => utc_now(),
    ]);
    $stats['notes']['created']++;
};

$demoTrainerNote = static function (int $trainerId, int $memberId, string $note, string $createdAt) use ($pdo, &$stats): void {
    $find = $pdo->prepare(
        'SELECT id FROM trainer_member_notes
         WHERE trainer_id = :trainer_id AND member_id = :member_id AND note = :note
         LIMIT 1'
    );
    $find->execute([':trainer_id' => $trainerId, ':member_id' => $memberId, ':note' => $note]);

    if ($find->fetchColumn() !== false) {
        $stats['trainer_notes']['updated']++;

        return;
    }

    $pdo->prepare(
        'INSERT INTO trainer_member_notes (trainer_id, member_id, note, created_at, updated_at)
         VALUES (:trainer_id, :member_id, :note, :created_at, :updated_at)'
    )->execute([
        ':trainer_id' => $trainerId,
        ':member_id' => $memberId,
        ':note' => $note,
        // Notlar farkli gunlerde yazilmis gibi gorunur; created_at bir UTC
        // timestamp'tir (business date degil).
        ':created_at' => $createdAt,
        ':updated_at' => utc_now(),
    ]);
    $stats['trainer_notes']['created']++;
};

// Alex'nun kisisel notlari — Mert bunlari HICBIR ekranda goremez.
$demoNote($memberId, 'Antrenman hedefi', 'Bu ay squat formuna ve düzenli uykuya odaklan.', 1, $day(-6));
$demoNote($memberId, 'Alışveriş', 'Protein ağırlıklı kahvaltılıkları yenile.', 0, $day(-2));
$demoNote($memberId, 'Haftalık hedef', 'Bu hafta en az 3 antrenman tamamla.', 0, $day(0));

// Deniz'in kisisel notlari — Alex da Mert de goremez.
$demoNote($member2Id, 'Kardiyo planı', 'Hafta içi iki gün 30 dakika tempolu yürüyüş ekle.', 1, $day(-3));
$demoNote($member2Id, 'Su takibi', 'Günde 2.5 litre su hedefini not defterinde takip et.', 0, $day(-1));

// Mert'in Alex hakkindaki PT notlari — Alex bunlari goremez.
$demoTrainerNote($trainerId, $memberId, 'Squat formu geçen haftaya göre daha kontrollü. Diz takibini izlemeye devam et.', utc_now('-9 days'));
$demoTrainerNote($trainerId, $memberId, 'Üst vücut kuvveti artıyor. Bench press yükünü kontrollü artır.', utc_now('-5 days'));
$demoTrainerNote($trainerId, $memberId, 'Bir sonraki seansta mobilite çalışmasına 10 dakika ayır.', utc_now('-1 day'));

    $pdo->exec('COMMIT');
} catch (Throwable $e) {
    $pdo->exec('ROLLBACK');
    throw $e;
}

/* ====================================================================== */
/* Ozet                                                                   */
/* ====================================================================== */

$adminEmail = (string) ($pdo->query(
    "SELECT email FROM users WHERE role = 'admin' ORDER BY id LIMIT 1"
)->fetchColumn() ?: 'admin@example.com');

$countOf = static function (string $sql) use ($pdo): int {
    return (int) $pdo->query($sql)->fetchColumn();
};

echo PHP_EOL;
echo "Demo data ready." . PHP_EOL . PHP_EOL;

echo "ADMIN" . PHP_EOL;
echo "Email: " . $adminEmail . PHP_EOL;
echo "Password: (mevcut şifre korundu — bu script admin şifresine dokunmaz)" . PHP_EOL . PHP_EOL;

echo "TRAINER" . PHP_EOL;
echo "Email: trainer@gym.test" . PHP_EOL;
echo "Password: " . DEMO_PASSWORD . PHP_EOL . PHP_EOL;

echo "MEMBER" . PHP_EOL;
echo "Email: member@gym.test" . PHP_EOL;
echo "Password: " . DEMO_PASSWORD . PHP_EOL . PHP_EOL;

echo "SECOND MEMBER" . PHP_EOL;
echo "Email: member2@gym.test" . PHP_EOL;
echo "Password: " . DEMO_PASSWORD . PHP_EOL . PHP_EOL;

echo "Bu çalıştırmada" . PHP_EOL;
printf("  %-18s %s%s", 'tablo', 'oluşturulan / güncellenen', PHP_EOL);

foreach ($stats as $label => $counts) {
    printf("  %-18s %d / %d%s", $label, $counts['created'], $counts['updated'], PHP_EOL);
}

echo PHP_EOL . "Veritabanı toplamı" . PHP_EOL;

$totals = [
    'users' => 'SELECT COUNT(*) FROM users',
    'trainer_profiles' => 'SELECT COUNT(*) FROM trainer_profiles',
    'member_profiles' => 'SELECT COUNT(*) FROM member_profiles',
    'trainer_members' => 'SELECT COUNT(*) FROM trainer_members',
    'lessons' => 'SELECT COUNT(*) FROM lessons',
    'lesson_members' => 'SELECT COUNT(*) FROM lesson_members',
    'calendar_events' => 'SELECT COUNT(*) FROM calendar_events',
    'daily_nutrition' => 'SELECT COUNT(*) FROM daily_nutrition',
    'body_measurements' => 'SELECT COUNT(*) FROM body_measurements',
    'member_packages' => 'SELECT COUNT(*) FROM member_packages',
    'credit_transactions' => 'SELECT COUNT(*) FROM credit_transactions',
    'notes' => 'SELECT COUNT(*) FROM notes',
    'trainer_member_notes' => 'SELECT COUNT(*) FROM trainer_member_notes',
];

foreach ($totals as $label => $sql) {
    printf("  %-18s %d%s", $label, $countOf($sql), PHP_EOL);
}

echo PHP_EOL;
