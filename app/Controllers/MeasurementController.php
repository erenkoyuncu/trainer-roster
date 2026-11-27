<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\MeasurementService;

/**
 * Uyenin kendi vucut olcumleri.
 *
 * Yazma yetkisi YALNIZ verinin sahibi uyededir; trainer/admin bu
 * controller'a hic erisemez. Kullanici kimligi her zaman Auth::id()
 * uzerinden gelir, user_id request'ten kabul edilmez.
 *
 * Trainer/admin salt-okunur gorunumu MemberController'dadir
 * (/members/{id}/measurements) — boylece ownership siniri nettir.
 */
class MeasurementController
{
    /** @var MeasurementService */
    private $measurements;

    public function __construct()
    {
        $this->measurements = new MeasurementService();
    }

    /**
     * Son olcum + onceki olcume gore fark + kisa gecmis.
     */
    public function index(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        $userId = (int) Auth::id();

        View::render('measurements.index', [
            'title' => t('Ölçümler'),
            'back' => '/dashboard',
            'summary' => $this->measurements->summaryFor($userId),
            'records' => $this->measurements->history($userId),
            'limit' => MeasurementService::HISTORY_LIMIT,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function create(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();

        View::render('measurements.create', [
            'title' => t('Yeni Ölçüm'),
            'back' => '/measurements',
            'csrf' => Csrf::token(),
            'today' => business_today(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::memberOrAdmin();
        Csrf::requireValid($request);

        $input = $request->all();
        $id = $this->measurements->create($input, (int) Auth::id());

        if ($id === null) {
            Flash::withInput($this->measurements->errors(), $input);
            redirect(url('/measurements/create'));
        }

        Flash::success(t('Ölçüm kaydedildi.'));
        redirect(url('/measurements/' . $id));
    }

    public function show(Request $request, array $params): void
    {
        RoleMiddleware::memberOrAdmin();

        $record = $this->requireOwned((int) ($params['id'] ?? 0));

        View::render('measurements.show', [
            'title' => t('Ölçüm Detayı'),
            'back' => '/measurements',
            'record' => $record,
            'previous' => $this->measurements->previousBefore(
                (int) $record['user_id'],
                (string) $record['measurement_date']
            ),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function edit(Request $request, array $params): void
    {
        RoleMiddleware::memberOrAdmin();

        $record = $this->requireOwned((int) ($params['id'] ?? 0));

        View::render('measurements.edit', [
            'title' => t('Ölçümü Düzenle'),
            'back' => '/measurements/' . (int) $record['id'],
            'csrf' => Csrf::token(),
            'record' => $record,
            'today' => business_today(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        RoleMiddleware::memberOrAdmin();
        Csrf::requireValid($request);

        $record = $this->requireOwned((int) ($params['id'] ?? 0));
        $input = $request->all();

        if (!$this->measurements->update((int) $record['id'], $input)) {
            Flash::withInput($this->measurements->errors(), $input);
            redirect(url('/measurements/' . (int) $record['id'] . '/edit'));
        }

        Flash::success(t('Ölçüm güncellendi.'));
        redirect(url('/measurements/' . (int) $record['id']));
    }

    /* ================================================================== */

    /**
     * Kaydi bulur ve sahiplik dogrular.
     *
     * Baskasinin kaydinda 403 doner; kaydin degerleri veya notu hata
     * ekranina hicbir sekilde sizmaz.
     */
    private function requireOwned(int $id): array
    {
        $record = $this->measurements->find($id);

        if ($record === null) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        if (!$this->measurements->isOwner($record, (int) Auth::id())) {
            Auth::forbidden();
        }

        return $record;
    }
}
