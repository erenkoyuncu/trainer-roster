<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\LessonService;
use App\Services\MemberService;
use App\Services\UserService;

/**
 * Hizli randevu (ozel ders) olusturma ve trainer haftalik programi.
 *
 * RANDEVU = private lesson. Ayri bir appointments tablosu YOKTUR;
 * kayit lessons(lesson_type = 'private') olarak olusur ve uye ayni
 * transaction icinde 'reserved' katilimci olarak eklenir.
 *
 * Kredi randevu olustururken DUSMEZ; yalniz reserved -> attended
 * gecisinde CreditService uzerinden dusulur.
 */
class AppointmentController
{
    /** Hizli sure secenekleri (dakika). */
    public const DURATIONS = [30, 45, 60, 90];

    public const DEFAULT_DURATION = 60;

    /** @var LessonService */
    private $lessons;

    /** @var MemberService */
    private $members;

    public function __construct()
    {
        $this->lessons = new LessonService();
        $this->members = new MemberService();
    }

    /* ================================================================== */
    /* Hizli randevu                                                       */
    /* ================================================================== */

    public function create(Request $request): void
    {
        RoleMiddleware::trainerOrAdmin();

        $user = Auth::user();

        View::render('appointments.create', [
            'title' => t('Yeni Randevu'),
            'back' => '/schedule',
            'csrf' => Csrf::token(),
            'currentUser' => $user,
            // Trainer yalniz KENDISINE ATANMIS uyeleri secebilir.
            'members' => $this->selectableMembers($user),
            'trainers' => $user['role'] === 'admin' ? (new UserService())->listByRole('trainer') : [],
            'durations' => self::DURATIONS,
            'defaultDuration' => self::DEFAULT_DURATION,
            'today' => business_today(),
            // Onceden secili uye YALNIZ form kolayligidir; yetki backend'de dogrulanir.
            'preselectedMember' => (int) $request->input('member_id', 0),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::trainerOrAdmin();
        Csrf::requireValid($request);

        $user = Auth::user();
        $input = $request->all();

        $memberId = (int) ($input['member_id'] ?? 0);
        $payload = $this->buildLessonPayload($input, $user, $memberId);

        if ($payload === null) {
            Flash::withInput($this->errors, $input);
            redirect(url('/appointments/create'));
        }

        // LessonService::create() ozel derste ilk katilimciyi ayni
        // transaction icinde ekler; burada is mantigi tekrar edilmez.
        $lessonId = $this->lessons->create($payload, $user);

        if ($lessonId === null) {
            Flash::withInput($this->lessons->errors(), $input);
            redirect(url('/appointments/create'));
        }

        Flash::success(t('Randevu oluşturuldu. Kredi, üye "Geldi" olarak işaretlendiğinde düşülecek.'));
        redirect(url('/lessons/' . $lessonId));
    }

    /* ================================================================== */
    /* Haftalik program                                                    */
    /* ================================================================== */

    /**
     * Trainer yalniz KENDI programini gorur. Admin icin trainer secilebilir.
     */
    public function schedule(Request $request): void
    {
        RoleMiddleware::trainerOrAdmin();

        $user = Auth::user();
        $trainerId = (int) $user['id'];
        $trainers = [];

        if ($user['role'] === 'admin') {
            $trainers = (new UserService())->listByRole('trainer');
            $requested = (int) $request->input('trainer_id', 0);
            $trainerId = $this->resolveAdminTrainer($requested, $trainers);
        }

        $monday = $this->resolveMonday((string) $request->input('week', ''));
        $selected = $this->resolveSelectedDay((string) $request->input('day', ''), $monday);

        View::render('schedule.index', [
            'title' => t('Haftalık Program'),
            'back' => '/dashboard',
            'week' => $trainerId > 0 ? $this->lessons->weekForTrainer($trainerId, $monday) : [],
            'monday' => $monday,
            'selected' => $selected,
            'today' => business_today(),
            'prevWeek' => $this->shiftWeek($monday, -1),
            'nextWeek' => $this->shiftWeek($monday, 1),
            'thisWeek' => $this->mondayOf(business_today()),
            'trainers' => $trainers,
            'trainerId' => $trainerId,
            'isAdmin' => $user['role'] === 'admin',
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    /* ================================================================== */
    /* Yardimcilar                                                         */
    /* ================================================================== */

    /** @var array<string,string> */
    private $errors = [];

    /**
     * Form girdisini LessonService::create() payload'ina cevirir.
     *
     * trainer_id client'tan KABUL EDILMEZ: trainer icin her zaman Auth::id(),
     * admin icin secilen egitmen serviste ayrica dogrulanir.
     */
    private function buildLessonPayload(array $input, array $user, int $memberId): ?array
    {
        $this->errors = [];

        if (!$this->canBookFor($user, $memberId)) {
            $this->errors['member_id'] = t('Yalnızca size atanmış aktif üyeler için randevu oluşturabilirsiniz.');

            return null;
        }

        $date = trim((string) ($input['date'] ?? ''));
        $time = trim((string) ($input['time'] ?? ''));
        $duration = (int) ($input['duration'] ?? self::DEFAULT_DURATION);

        if (!in_array($duration, self::DURATIONS, true)) {
            $this->errors['duration'] = t('Geçersiz süre seçimi.');

            return null;
        }

        $startUtc = local_to_utc($date . 'T' . $time);

        if ($startUtc === null) {
            $this->errors['date'] = t('Randevu tarihi ve saati geçerli olmalıdır.');

            return null;
        }

        // Gecmis zamana randevu olusturulamaz.
        if ($startUtc < utc_now()) {
            $this->errors['date'] = t('Geçmiş bir zamana randevu oluşturulamaz.');

            return null;
        }

        $endUtc = (new \DateTimeImmutable($startUtc, new \DateTimeZone('UTC')))
            ->modify('+' . $duration . ' minutes')
            ->format('Y-m-d H:i:s');

        $title = trim((string) ($input['title'] ?? ''));

        if ($title === '') {
            $member = $this->members->detail($memberId);
            $title = 'PT - ' . trim((string) ($member['first_name'] ?? '') . ' ' . (string) ($member['last_name'] ?? ''));
        }

        return [
            'title' => $title,
            'lesson_type' => 'private',
            'capacity' => 1,
            'status' => 'active',
            'description' => trim((string) ($input['description'] ?? '')),
            'member_id' => $memberId,
            // LessonService local_to_utc() bekler; UTC degeri local forma cevrilir.
            'start_at' => utc_to_input($startUtc),
            'end_at' => utc_to_input($endUtc),
            'trainer_id' => $user['role'] === 'admin' ? (int) ($input['trainer_id'] ?? 0) : (int) $user['id'],
        ];
    }

    /**
     * Trainer yalniz aktif atanmis uyesine randevu acabilir; admin bypass eder
     * ama secilen kisi yine aktif bir uye olmalidir.
     */
    private function canBookFor(array $user, int $memberId): bool
    {
        if ($memberId <= 0) {
            return false;
        }

        $member = $this->members->detail($memberId);

        if (!$member || $member['status'] !== 'active') {
            return false;
        }

        if ($user['role'] === 'admin') {
            return true;
        }

        return $this->members->isAssignedTo((int) $user['id'], $memberId);
    }

    private function selectableMembers(array $user): array
    {
        return $user['role'] === 'admin'
            ? $this->members->listAllForAdmin()
            : $this->members->listForTrainer((int) $user['id']);
    }

    private function resolveAdminTrainer(int $requested, array $trainers): int
    {
        foreach ($trainers as $trainer) {
            if ((int) $trainer['id'] === $requested) {
                return $requested;
            }
        }

        return isset($trainers[0]) ? (int) $trainers[0]['id'] : 0;
    }

    /** Hafta PAZARTESI baslar. */
    private function mondayOf(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('monday this week')->format('Y-m-d');
    }

    private function resolveMonday(string $week): string
    {
        if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $week)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $week);

            if ($date && $date->format('Y-m-d') === $week) {
                return $this->mondayOf($week);
            }
        }

        return $this->mondayOf(business_today());
    }

    private function resolveSelectedDay(string $day, string $monday): string
    {
        if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $day)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

            if ($date && $date->format('Y-m-d') === $day && $this->mondayOf($day) === $monday) {
                return $day;
            }
        }

        $today = business_today();

        return $this->mondayOf($today) === $monday ? $today : $monday;
    }

    private function shiftWeek(string $monday, int $delta): string
    {
        $sign = $delta >= 0 ? '+' : '-';

        return (new \DateTimeImmutable($monday))
            ->modify($sign . abs($delta) . ' week')
            ->format('Y-m-d');
    }
}
