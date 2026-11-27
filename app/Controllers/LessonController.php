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
 * Ders yonetimi ve uye ders gorunumu.
 *
 * Route ayrimi karari:
 *   /lessons  role'e gore DISPATCH edilir — trainer/admin yonetim ekrani,
 *             member salt-okunur "Derslerim" ekrani gorur.
 *   Yonetim islemleri (create/edit/store/update/participants) AYRI route'lardir
 *   ve hepsi RoleMiddleware::trainerOrAdmin() ile korunur; member bu
 *   route'lara hicbir kosulda ulasamaz.
 *
 * Ders sahipligi: trainer yalniz kendi dersini yonetebilir. Bu kontrol
 * LessonService::canManage() uzerinden tek noktadan yapilir.
 */
class LessonController
{
    /** @var LessonService */
    private $lessons;

    public function __construct()
    {
        $this->lessons = new LessonService();
    }

    /* ================================================================== */
    /* Listeler                                                            */
    /* ================================================================== */

    public function index(Request $request): void
    {
        RoleMiddleware::authenticated();

        $user = Auth::user();

        if ($user['role'] === 'member') {
            $this->memberIndex($user);

            return;
        }

        if ($user['role'] === 'admin') {
            $this->adminIndex($request);

            return;
        }

        View::render('lessons.index', [
            'title' => t('Derslerim'),
            'segments' => $this->lessons->segmentsForTrainer((int) $user['id']),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    /**
     * Member yalniz KENDI lesson_members kayitlarini gorur.
     * Uye kimligi session'dan alinir; client'tan gelen id kullanilmaz.
     */
    private function memberIndex(array $user): void
    {
        View::render('lessons.member', [
            'title' => t('Derslerim'),
            'back' => '/dashboard',
            'segments' => $this->lessons->segmentsForMember((int) $user['id']),
        ]);
    }

    private function adminIndex(Request $request): void
    {
        $filters = [
            'trainer_id' => (string) $request->input('trainer_id', ''),
            'lesson_type' => (string) $request->input('lesson_type', ''),
            'status' => (string) $request->input('status', ''),
            'date' => (string) $request->input('date', ''),
        ];

        View::render('lessons.admin', [
            'title' => t('Dersler'),
            'back' => '/dashboard',
            'lessons' => $this->lessons->search($filters),
            'filters' => $filters,
            'trainers' => (new UserService())->listByRole('trainer'),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    /* ================================================================== */
    /* Detay                                                               */
    /* ================================================================== */

    public function show(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();

        $user = Auth::user();
        $lesson = $this->lessons->find((int) ($params['id'] ?? 0));

        if (!$lesson) {
            $this->notFound();
        }

        // Member yalniz kayitli oldugu dersi gorebilir; yoneticiler icin
        // canManage kurali gecerlidir.
        if (!$this->lessons->canView($lesson, $user)) {
            Auth::forbidden();
        }

        $canManage = $this->lessons->canManage($lesson, $user);

        View::render('lessons.show', [
            'title' => $lesson['title'],
            'back' => '/lessons',
            'csrf' => Csrf::token(),
            'lesson' => $lesson,
            'canManage' => $canManage,
            'participants' => $canManage ? $this->lessons->participants((int) $lesson['id']) : [],
            'attendance' => $canManage ? $this->lessons->attendanceSummary((int) $lesson['id']) : [],
            'assignable' => $canManage ? $this->assignableMembers($lesson, $user) : [],
            'participantStatus' => $user['role'] === 'member'
                ? $this->participantStatusFor((int) $lesson['id'], (int) $user['id'])
                : null,
            'errors' => Flash::pull('errors', []),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    /* ================================================================== */
    /* Ders CRUD (trainer/admin)                                           */
    /* ================================================================== */

    public function create(Request $request): void
    {
        RoleMiddleware::trainerOrAdmin();

        $user = Auth::user();

        View::render('lessons.create', [
            'title' => t('Yeni Ders'),
            'back' => '/lessons',
            'csrf' => Csrf::token(),
            'currentUser' => $user,
            'trainers' => $user['role'] === 'admin' ? (new UserService())->listByRole('trainer') : [],
            'privateMembers' => $this->privateMemberOptions($user),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::trainerOrAdmin();
        Csrf::requireValid($request);

        $input = $request->all();
        $lessonId = $this->lessons->create($input, Auth::user());

        if ($lessonId === null) {
            Flash::withInput($this->lessons->errors(), $input);
            redirect(url('/lessons/create'));
        }

        Flash::success(t('Ders oluşturuldu.'));
        redirect(url('/lessons/' . $lessonId));
    }

    public function edit(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();

        $lesson = $this->requireManageable((int) ($params['id'] ?? 0));
        $user = Auth::user();

        View::render('lessons.edit', [
            'title' => t('Dersi Düzenle'),
            'back' => '/lessons/' . (int) $lesson['id'],
            'csrf' => Csrf::token(),
            'currentUser' => $user,
            'lesson' => $lesson,
            'trainers' => $user['role'] === 'admin' ? (new UserService())->listByRole('trainer') : [],
            'privateMembers' => [],
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();
        Csrf::requireValid($request);

        $lesson = $this->requireManageable((int) ($params['id'] ?? 0));
        $input = $request->all();

        if (!$this->lessons->update((int) $lesson['id'], $input, Auth::user())) {
            Flash::withInput($this->lessons->errors(), $input);
            redirect(url('/lessons/' . (int) $lesson['id'] . '/edit'));
        }

        Flash::success(t('Ders güncellendi.'));
        redirect(url('/lessons/' . (int) $lesson['id']));
    }

    /**
     * Ders durumu (active / cancelled / completed). Hard delete yoktur.
     */
    public function updateStatus(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();
        Csrf::requireValid($request);

        $lesson = $this->requireManageable((int) ($params['id'] ?? 0));

        if (!$this->lessons->setStatus((int) $lesson['id'], (string) $request->input('status', ''), Auth::user())) {
            Flash::error($this->lessons->firstError() ?? t('Ders durumu güncellenemedi.'));
        } else {
            Flash::success(t('Ders durumu güncellendi.'));
        }

        redirect(url('/lessons/' . (int) $lesson['id']));
    }

    /* ================================================================== */
    /* Katilimcilar (trainer/admin)                                        */
    /* ================================================================== */

    public function addParticipant(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();
        Csrf::requireValid($request);

        $lesson = $this->requireManageable((int) ($params['id'] ?? 0));
        $memberId = (int) $request->input('member_id', 0);

        if (!$this->lessons->addParticipant((int) $lesson['id'], $memberId, Auth::user())) {
            Flash::set('errors', $this->lessons->errors());
            Flash::error($this->lessons->firstError() ?? t('Katılımcı eklenemedi.'));
        } else {
            Flash::success(t('Katılımcı eklendi.'));
        }

        redirect(url('/lessons/' . (int) $lesson['id']));
    }

    /**
     * Katilimci durumunu yalniz dersin egitmeni veya admin degistirebilir.
     * Member kendi yoklama durumunu degistiremez.
     */
    public function updateParticipantStatus(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();
        Csrf::requireValid($request);

        $lesson = $this->requireManageable((int) ($params['id'] ?? 0));
        $memberId = (int) ($params['memberId'] ?? 0);
        $status = (string) $request->input('status', '');

        if (!$this->lessons->setParticipantStatus((int) $lesson['id'], $memberId, $status, Auth::user())) {
            Flash::error($this->lessons->firstError() ?? t('Katılımcı durumu güncellenemedi.'));
        } else {
            Flash::success($this->attendanceFeedback($status, $this->lessons->lastCreditMovement()));
        }

        redirect(url('/lessons/' . (int) $lesson['id']));
    }

    /**
     * Katilim degisiminin kredi sonucunu kullaniciya acik sekilde bildirir.
     */
    private function attendanceFeedback(string $status, ?array $movement): string
    {
        $labels = [
            'attended' => t('Geldi'),
            'absent' => t('Gelmedi'),
            'reserved' => t('Rezerve'),
            'cancelled' => t('İptal'),
        ];

        $label = $labels[$status] ?? $status;

        if ($movement === null) {
            return $label . t(' olarak işaretlendi. Kredi düşülmedi.');
        }

        if ((int) $movement['delta'] < 0) {
            return sprintf(t('%s olarak işaretlendi. 1 kredi düşüldü. Kalan: %d'), $label, (int) $movement['remaining']);
        }

        return sprintf(
            t('Katılım %s olarak değiştirildi. 1 kredi iade edildi. Kalan: %d'),
            $label,
            (int) $movement['remaining']
        );
    }

    /* ================================================================== */
    /* Yardimcilar                                                         */
    /* ================================================================== */

    /**
     * Dersi bulur ve yonetme yetkisini dogrular.
     * Yetkisiz erisimde 403 dondurup akisi keser (trainer A -> trainer B dersi).
     */
    private function requireManageable(int $lessonId): array
    {
        $lesson = $this->lessons->find($lessonId);

        if (!$lesson) {
            $this->notFound();
        }

        if (!$this->lessons->canManage($lesson, Auth::user())) {
            Auth::forbidden();
        }

        return $lesson;
    }

    /**
     * Derse eklenebilecek uye listesi.
     *
     * Ozel derste trainer yalniz kendisine atanmis uyeleri secebilir.
     * Bu YALNIZ form kolayligidir; asil kural LessonService icinde tekrar uygulanir.
     */
    private function assignableMembers(array $lesson, array $user): array
    {
        $members = new MemberService();

        if ($lesson['lesson_type'] === 'private' && $user['role'] !== 'admin') {
            return $members->listForTrainer((int) $user['id']);
        }

        return $members->listAllForAdmin();
    }

    private function privateMemberOptions(array $user): array
    {
        $members = new MemberService();

        return $user['role'] === 'admin'
            ? $members->listAllForAdmin()
            : $members->listForTrainer((int) $user['id']);
    }

    private function participantStatusFor(int $lessonId, int $memberId): ?string
    {
        foreach ($this->lessons->participants($lessonId) as $participant) {
            if ((int) $participant['member_id'] === $memberId) {
                return $participant['status'];
            }
        }

        return null;
    }

    private function notFound(): void
    {
        http_response_code(404);
        View::render('errors.404', [], 'app');
        exit;
    }
}
