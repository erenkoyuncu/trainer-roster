<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\CreditService;
use App\Services\LessonService;
use App\Services\ReportService;
use App\Services\UserService;

/**
 * Operasyonel raporlar — role gore dispatch edilir (/lessons ile ayni yaklasim).
 *
 * Yetki modeli:
 *   - Uye:     YALNIZ kendi verisi (Auth::id()).
 *   - Egitmen: YALNIZ kendi dersleri (lessons.trainer_id = Auth::id()) ve
 *              hali hazirda AKTIF atanmis uyeleri.
 *   - Admin:   salon geneli.
 *
 * Kapsam request'ten DEGISTIRILEMEZ: user_id / trainer_id / member_id gibi
 * parametreler okunmaz bile. Kullanicinin kontrol edebildigi tek girdi
 * TARIH ARALIGIDIR. Bu yuzden rapor route'unda IDOR yuzeyi yoktur.
 *
 * Rapor salt-okunurdur (GET); veri yazmadigi icin CSRF gerekmez.
 */
class ReportController
{
    /** @var ReportService */
    private $reports;

    public function __construct()
    {
        $this->reports = new ReportService();
    }

    public function index(Request $request): void
    {
        RoleMiddleware::authenticated();

        $user = Auth::user();
        $range = $this->reports->resolveRange($request->all());

        $shared = [
            'back' => '/profile',
            'range' => $range,
            'rangeErrors' => $this->reports->errors(),
            'maxRangeDays' => ReportService::MAX_RANGE_DAYS,
            'lessonLimit' => ReportService::LESSON_LIMIT,
            'today' => business_today(),
        ];

        if ($user['role'] === 'trainer') {
            $this->trainerReport((int) $user['id'], $range, $shared);

            return;
        }

        if ($user['role'] === 'admin') {
            $this->adminReport($range, $shared);

            return;
        }

        $this->memberReport((int) $user['id'], $range, $shared);
    }

    /* ================================================================== */

    private function trainerReport(int $trainerId, array $range, array $shared): void
    {
        View::render('reports.trainer', $shared + [
            'title' => t('Raporlar'),
            'summary' => $this->reports->trainerSummary($trainerId, $range),
            'members' => $this->reports->trainerMemberBreakdown($trainerId, $range),
            'lessons' => $this->reports->trainerLessons($trainerId, $range),
        ]);
    }

    private function memberReport(int $memberId, array $range, array $shared): void
    {
        $credits = new CreditService();
        $lessons = new LessonService();

        View::render('reports.member', $shared + [
            'title' => t('Raporlarım'),
            'back' => '/profile',
            'summary' => $this->reports->memberSummary($memberId, $range),
            // "Su an" goruntusu — donemsel DEGILDIR, UI'da ayrica belirtilir.
            'creditSnapshot' => $credits->summaryFor($memberId),
            'expiringSoon' => $credits->expiringSoon($memberId),
            // Donemsel ders gecmisi: LessonService'teki mevcut sorgu araliga
            // gore filtrelenerek yeniden kullanilir, kopyalanmaz.
            'history' => $lessons->participationHistory(
                $memberId,
                ReportService::LESSON_LIMIT,
                $range['start_utc'],
                $range['end_utc']
            ),
            'ledger' => $this->reports->memberLedger($memberId, $range),
        ]);
    }

    private function adminReport(array $range, array $shared): void
    {
        View::render('reports.admin', $shared + [
            'title' => t('Raporlar'),
            'back' => '/dashboard',
            'summary' => $this->reports->adminSummary($range),
            'trainers' => $this->reports->adminTrainerBreakdown($range),
        ]);
    }
}
