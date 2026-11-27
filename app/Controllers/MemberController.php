<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\View;
use App\Middleware\OwnershipMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\CreditService;
use App\Services\LessonService;
use App\Services\MeasurementService;
use App\Services\MemberService;
use App\Services\NutritionService;
use App\Services\TrainerNoteService;
use App\Services\UserService;

/**
 * Trainer "Üyelerim" ekrani ve uye detayi.
 *
 * Detay erisiminde OwnershipMiddleware::requireTrainerMember() zorunludur:
 * URL'deki id'ye guvenilmez, trainer yalniz kendisine atanmis uyeyi gorebilir.
 */
class MemberController
{
    /** @var MemberService */
    private $members;

    public function __construct()
    {
        $this->members = new MemberService();
    }

    public function index(Request $request): void
    {
        RoleMiddleware::trainerOrAdmin();

        $user = Auth::user();
        $isAdmin = $user['role'] === 'admin';

        View::render('members.index', [
            'title' => $isAdmin ? t('Üyeler') : t('Üyelerim'),
            'members' => $isAdmin
                ? $this->members->listAllForAdmin()
                : $this->members->listForTrainer((int) $user['id']),
            'isAdmin' => $isAdmin,
        ]);
    }

    public function show(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();

        $memberId = (int) ($params['id'] ?? 0);

        // Gercek ownership guard: admin bypass eder, trainer yalniz kendi
        // atanmis uyesine erisebilir, aksi halde 403 doner ve akis kesilir.
        OwnershipMiddleware::requireTrainerMember($memberId);

        $member = $this->members->detail($memberId);

        if (!$member) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        $currentUser = Auth::user();
        $trainerNotes = new TrainerNoteService();

        View::render('members.show', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members',
            'member' => $member,
            'assignment' => $currentUser['role'] === 'trainer'
                ? $this->members->assignmentFor((int) $currentUser['id'], $memberId)
                : null,
            // Detay ozetinde tek kayit gosterilir; 30 kayitlik gecmis cekilmez.
            'lastNutrition' => (new NutritionService())->latestFor($memberId),
            'lastMeasurement' => (new MeasurementService())->latestFor($memberId),
            'creditSummary' => (new CreditService())->summaryFor($memberId),
            // Detayda kisa gecmis gosterilir; tam liste ayri route uzerindedir.
            'lessonHistory' => (new LessonService())->participationHistory($memberId, 5),
            'lessonStats' => (new LessonService())->participationStats($memberId),
            'csrf' => Csrf::token(),
            // PT notlari: trainer yalniz KENDI notlarini, admin tum
            // egitmenlerin notlarini SALT OKUNUR gorur. Uyenin kisisel
            // notlari (notes) buraya HICBIR SEKILDE dahil edilmez.
            'trainerNotes' => $currentUser['role'] === 'admin'
                ? $trainerNotes->forMember($memberId, TrainerNoteService::RECENT_LIMIT)
                : $trainerNotes->forTrainerMember((int) $currentUser['id'], $memberId, TrainerNoteService::RECENT_LIMIT),
            'trainerNoteCount' => $currentUser['role'] === 'admin'
                ? $trainerNotes->countForMember($memberId)
                : $trainerNotes->countForTrainerMember((int) $currentUser['id'], $memberId),
        ]);
    }

    /**
     * Uyenin olcum gecmisi — trainer/admin icin SALT OKUNUR.
     *
     * Trainer, /measurements/{id} uzerinden baska uyeye ERISEMEZ; uye
     * baglami yalniz bu route uzerindendir ve gercek ownership guard tasir.
     */
    public function measurements(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();

        $memberId = (int) ($params['id'] ?? 0);

        OwnershipMiddleware::requireTrainerMember($memberId);

        $member = $this->members->detail($memberId);

        if (!$member) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        $measurements = new MeasurementService();

        View::render('members.measurements', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members/' . $memberId,
            'member' => $member,
            'summary' => $measurements->summaryFor($memberId),
            'records' => $measurements->history($memberId),
            'limit' => MeasurementService::HISTORY_LIMIT,
        ]);
    }

    /**
     * Uyenin beslenme gecmisi — trainer/admin icin SALT OKUNUR.
     *
     * Yazma yetkisi yalnizca verinin sahibi uyededir; bu ekranda hicbir
     * form veya mutation route'u bulunmaz.
     */
    public function nutrition(Request $request, array $params): void
    {
        RoleMiddleware::trainerOrAdmin();

        $memberId = (int) ($params['id'] ?? 0);

        // Gercek ownership guard: trainer yalniz kendisine atanmis uyeyi
        // gorebilir, admin bypass eder, member hicbir kosulda giremez.
        OwnershipMiddleware::requireTrainerMember($memberId);

        $member = $this->members->detail($memberId);

        if (!$member) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        $nutrition = new NutritionService();

        View::render('members.nutrition', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members/' . $memberId,
            'member' => $member,
            'records' => $nutrition->history($memberId),
            'days' => NutritionService::HISTORY_DAYS,
        ]);
    }
}
