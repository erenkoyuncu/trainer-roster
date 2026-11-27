<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\NutritionService;

/**
 * Uyenin kendi gunluk kalori/makro takibi.
 *
 * Yazma yetkisi YALNIZ verinin sahibi uyededir. Kullanici kimligi her zaman
 * Auth::id() uzerinden gelir; user_id hicbir sekilde request'ten kabul edilmez.
 * URL/query'deki date yalnizca hangi GUNUN gosterilecegini belirler.
 *
 * Trainer/admin salt-okunur gorunumu MemberController'dadir.
 */
class NutritionController
{
    /** @var NutritionService */
    private $nutrition;

    public function __construct()
    {
        $this->nutrition = new NutritionService();
    }

    /**
     * Secili gunun ozeti. Kayit yoksa DB'ye hicbir sey yazilmaz.
     */
    public function index(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        $userId = (int) Auth::id();
        $date = $this->nutrition->normalizeViewDate((string) $request->input('date', ''));

        View::render('nutrition.index', [
            'title' => t('Kalori'),
            'day' => $this->nutrition->dayView($userId, $date),
            'date' => $date,
            'today' => business_today(),
            'prevDate' => $this->nutrition->shiftDate($date, -1),
            'nextDate' => $this->nutrition->shiftDate($date, 1),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function edit(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        $userId = (int) Auth::id();
        $date = $this->nutrition->normalizeViewDate((string) $request->input('date', ''));

        View::render('nutrition.edit', [
            'title' => t('Günü Düzenle'),
            'back' => '/nutrition?date=' . $date,
            'csrf' => Csrf::token(),
            'day' => $this->nutrition->dayView($userId, $date),
            'date' => $date,
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    /**
     * Kontrollu UPSERT: ayni gun icin ikinci satir olusmaz.
     */
    public function store(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();
        Csrf::requireValid($request);

        $input = $request->all();

        if (!$this->nutrition->save($input, (int) Auth::id())) {
            Flash::withInput($this->nutrition->errors(), $input);

            $date = trim((string) ($input['date'] ?? ''));
            redirect(url('/nutrition/edit' . ($date !== '' ? '?date=' . rawurlencode($date) : '')));
        }

        Flash::success(t('Beslenme kaydı güncellendi.'));
        redirect(url('/nutrition?date=' . rawurlencode((string) $input['date'])));
    }

    /**
     * Son 30 gunluk gecmis. Sinirsiz gecmis cekilmez.
     */
    public function history(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        View::render('nutrition.history', [
            'title' => t('Beslenme Geçmişi'),
            'back' => '/nutrition',
            'records' => $this->nutrition->history((int) Auth::id()),
            'days' => NutritionService::HISTORY_DAYS,
        ]);
    }
}
