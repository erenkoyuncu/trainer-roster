<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Services\CalendarService;
use App\Services\CreditService;
use App\Services\LessonService;
use App\Services\MeasurementService;
use App\Services\NoteService;
use App\Services\NutritionService;
use App\Services\MemberService;
use App\Services\UserService;

/**
 * Role'e gore mobil dashboard ekranini secer.
 *
 * Controller icinde role-specific business logic veya HTML uretilmez;
 * her rol icin ayri bir view kullanilir. Gercek veri baglantilari
 * ilgili domain fazlarinda Service katmanindan gelecektir.
 */
class DashboardController
{
    private const VIEWS = [
        'member' => 'dashboard.member',
        'trainer' => 'dashboard.trainer',
        'admin' => 'dashboard.admin',
    ];

    public function index(Request $request): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $view = self::VIEWS[$user['role']] ?? self::VIEWS['admin'];

        $data = [
            'user' => $user,
            'today' => business_today(),
            'headerVariant' => 'home',
        ];

        // Admin dashboard'u gercek kullanici sayilarini gosterir.
        if ($user['role'] === 'admin') {
            $data['counts'] = (new UserService())->counts();
        }

        // Trainer dashboard'undaki "Üyelerim" onizlemesi /members ile ayni veriyi kullanir.
        // Ders bolumleri LessonService'ten gelir; dummy veri kalmadi.
        if ($user['role'] === 'trainer') {
            $lessons = new LessonService();

            $data['myMembers'] = (new MemberService())->listForTrainer((int) $user['id']);
            $data['todayLessons'] = $lessons->todayForTrainer((int) $user['id']);
            $data['upcomingGroupLessons'] = $lessons->upcomingGroupForTrainer((int) $user['id']);

            // Kredisi azalan ATANMIS uyeler. Atanmamis uye bu listeye giremez.
            $data['lowCredit'] = (new CreditService())->lowCreditMembersForTrainer((int) $user['id']);
            $data['pendingAttendance'] = $lessons->pendingAttendanceForTrainer((int) $user['id']);
        }

        if ($user['role'] === 'member') {
            $data['todayLesson'] = (new LessonService())->todayForMember((int) $user['id']);

            // "Yaklaşan" alani ders + kisisel etkinlik birlesimidir (CalendarService).
            $data['upcoming'] = (new CalendarService())->upcomingForUser($user, 3);

            // Bugunku kalori/makro. Kayit yoksa profil hedefi gosterilir,
            // DB'ye satir YAZILMAZ (okuma side-effect uretmez).
            $data['nutrition'] = (new NutritionService())->dayView((int) $user['id'], business_today());

            // Son olcum + onceki olcume gore fark. Yalniz iki kayit okunur.
            $data['measurement'] = (new MeasurementService())->summaryFor((int) $user['id']);
            $data['credit'] = (new CreditService())->summaryFor((int) $user['id']);

            // Sabitlenmis KISISEL not (en fazla 1). Bu veri owner-private'dir;
            // yalniz kullanicinin kendi dashboard'unda gosterilir.
            $data['pinnedNote'] = (new NoteService())->pinnedFor((int) $user['id']);
        }

        View::render($view, $data);
    }
}
