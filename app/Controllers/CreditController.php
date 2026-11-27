<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\OwnershipMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\CreditService;
use App\Services\LessonService;
use App\Services\MemberService;

/**
 * Ders paketleri, kredi defteri ve katilim gecmisi.
 *
 * Yetki modeli:
 *   - YAZMA (paket tanimlama, manuel +1/-1): trainer (yalniz ATANMIS uyesi)
 *     ve admin. Uye kendi kredisini degistiremez.
 *   - OKUMA: trainer/admin uye baglaminda (/members/{id}/...), uye ise kendi
 *     salt-okunur ekranlarinda (/packages, /credit-history, /lesson-history).
 *
 * Kredi SQL'i bu sinifta YOKTUR; her sey CreditService uzerindendir.
 */
class CreditController
{
    /** @var CreditService */
    private $credits;

    /** @var MemberService */
    private $members;

    public function __construct()
    {
        $this->credits = new CreditService();
        $this->members = new MemberService();
    }

    /* ================================================================== */
    /* Trainer / admin — uye baglami                                       */
    /* ================================================================== */

    public function packages(Request $request, array $params): void
    {
        $member = $this->requireManagedMember($params);

        View::render('members.packages', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members/' . (int) $member['id'],
            'csrf' => Csrf::token(),
            'member' => $member,
            'summary' => $this->credits->summaryFor((int) $member['id']),
            'packages' => $this->credits->packageHistory((int) $member['id']),
            'canManage' => true,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function credits(Request $request, array $params): void
    {
        $member = $this->requireManagedMember($params);

        View::render('members.credits', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members/' . (int) $member['id'],
            'member' => $member,
            'summary' => $this->credits->summaryFor((int) $member['id']),
            'transactions' => $this->credits->transactionHistory((int) $member['id']),
        ]);
    }

    public function lessonHistory(Request $request, array $params): void
    {
        $member = $this->requireManagedMember($params);

        $lessons = new LessonService();

        View::render('members.lesson-history', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members/' . (int) $member['id'],
            'member' => $member,
            'records' => $lessons->participationHistory((int) $member['id']),
            'stats' => $lessons->participationStats((int) $member['id']),
            'summary' => $this->credits->summaryFor((int) $member['id']),
        ]);
    }

    /**
     * Paket tanimlama (hizli 8 / 12 / 16 veya ozel pozitif tam sayi).
     */
    public function storePackage(Request $request, array $params): void
    {
        $member = $this->requireManagedMember($params, true);
        Csrf::requireValid($request);

        if ($this->credits->createPackage((int) $member['id'], $request->all()) === null) {
            Flash::error($this->credits->firstError() ?? t('Paket oluşturulamadı.'));
        } else {
            $movement = $this->credits->lastMovement();
            Flash::success(sprintf(
                t('%d kredilik paket tanımlandı. Toplam kalan: %d'),
                (int) $movement['delta'],
                (int) $movement['remaining']
            ));
        }

        redirect(url('/members/' . (int) $member['id'] . '/packages'));
    }

    /**
     * Manuel +1 / -1 kredi duzeltmesi.
     */
    public function adjust(Request $request, array $params): void
    {
        $member = $this->requireManagedMember($params, true);
        Csrf::requireValid($request);

        $delta = (int) $request->input('delta', 0);

        if (!$this->credits->manualAdjust((int) $member['id'], $delta)) {
            Flash::error($this->credits->firstError() ?? t('Kredi güncellenemedi.'));
        } else {
            $movement = $this->credits->lastMovement();
            Flash::success(sprintf(
                t('%s kredi uygulandı. Toplam kalan: %d'),
                ($movement['delta'] > 0 ? '+' : '') . $movement['delta'],
                (int) $movement['remaining']
            ));
        }

        redirect(url('/members/' . (int) $member['id'] . '/packages'));
    }

    /**
     * Paket iptali. Geri alma YOKTUR; kullanilmayan kredi defterde kapatilir.
     */
    public function cancelPackage(Request $request, array $params): void
    {
        $member = $this->requireManagedMember($params, true);
        Csrf::requireValid($request);

        $packageId = (int) ($params['packageId'] ?? 0);

        if (!$this->credits->cancelPackage((int) $member['id'], $packageId)) {
            Flash::error($this->credits->firstError() ?? t('Paket iptal edilemedi.'));
        } else {
            $movement = $this->credits->lastMovement();
            Flash::success(sprintf(
                t('Paket iptal edildi. Kullanılmayan %d kredi kapatıldı. Toplam kalan: %d'),
                abs((int) $movement['delta']),
                (int) $movement['remaining']
            ));
        }

        redirect(url('/members/' . (int) $member['id'] . '/packages'));
    }

    /* ================================================================== */
    /* Uye — kendi salt okunur ekranlari                                   */
    /* ================================================================== */

    public function myPackages(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        $userId = (int) Auth::id();

        View::render('members.packages', [
            'title' => t('Ders Paketlerim'),
            'back' => '/dashboard',
            'csrf' => Csrf::token(),
            'member' => Auth::user(),
            'summary' => $this->credits->summaryFor($userId),
            'packages' => $this->credits->packageHistory($userId),
            // Uye kendi kredisini DEGISTIREMEZ; aksiyonlar render edilmez.
            'canManage' => false,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function myCredits(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        $userId = (int) Auth::id();

        View::render('members.credits', [
            'title' => t('Kredi Geçmişim'),
            'back' => '/packages',
            'member' => Auth::user(),
            'summary' => $this->credits->summaryFor($userId),
            'transactions' => $this->credits->transactionHistory($userId),
        ]);
    }

    public function myLessonHistory(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        $userId = (int) Auth::id();
        $lessons = new LessonService();

        View::render('members.lesson-history', [
            'title' => t('Ders Geçmişim'),
            'back' => '/dashboard',
            'member' => Auth::user(),
            'records' => $lessons->participationHistory($userId),
            'stats' => $lessons->participationStats($userId),
            'summary' => $this->credits->summaryFor($userId),
        ]);
    }

    /* ================================================================== */

    /**
     * Uyeyi bulur ve yonetim/goruntuleme yetkisini dogrular.
     *
     * Trainer yalniz KENDISINE ATANMIS uyeye erisebilir; admin bypass eder;
     * uye bu route'lara hicbir kosulda giremez.
     */
    private function requireManagedMember(array $params, bool $write = false): array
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

        if ($write && $member['status'] !== 'active') {
            Flash::error(t('Pasif üye için kredi işlemi yapılamaz.'));
            redirect(url('/members/' . $memberId . '/packages'));
        }

        return $member;
    }
}
