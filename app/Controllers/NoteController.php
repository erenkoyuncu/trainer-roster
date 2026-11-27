<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\NoteService;

/**
 * Kullanicinin KENDI kisisel notlari.
 *
 * Privacy kurali: bu domain tamamen owner-private'dir.
 *   - Rol farketmez (member / trainer / admin), herkes yalniz KENDI notunu
 *     gorur ve duzenler.
 *   - Trainer, atanmis uyesinin kisisel notlarini goremez.
 *   - Admin de baska kullanicinin kisisel notunu sessiz bypass ile goremez;
 *     OwnershipMiddleware::requireSelf() admin bypass'i tasidigi icin burada
 *     KULLANILMAZ, sahiplik dogrudan Auth::id() ile karsilastirilir.
 *
 * Kullanici kimligi her zaman session'dan gelir; request'ten user_id kabul
 * edilmez. Baskasinin not id'si gonderildiginde 403 doner ve notun basligi
 * veya icerigi hata ekranina sizmaz.
 *
 * Trainer'in uye hakkinda tuttugu PT notlari bu controller'da DEGIL,
 * TrainerNoteController icindedir.
 */
class NoteController
{
    /** @var NoteService */
    private $notes;

    public function __construct()
    {
        $this->notes = new NoteService();
    }

    public function index(Request $request): void
    {
        RoleMiddleware::authenticated();

        $userId = (int) Auth::id();
        $query = trim((string) $request->input('q', ''));

        View::render('notes.index', [
            'title' => t('Notlarım'),
            'back' => '/dashboard',
            'notes' => $this->notes->forUser($userId, $query),
            'query' => $query,
            'total' => $this->notes->countFor($userId),
            'csrf' => Csrf::token(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function create(Request $request): void
    {
        RoleMiddleware::authenticated();

        View::render('notes.create', [
            'title' => t('Yeni Not'),
            'back' => '/notes',
            'csrf' => Csrf::token(),
            'note' => null,
            'today' => business_today(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $input = $request->all();
        $id = $this->notes->create($input, (int) Auth::id());

        if ($id === null) {
            Flash::withInput($this->notes->errors(), $input);
            redirect(url('/notes/create'));
        }

        Flash::success(t('Not kaydedildi.'));
        redirect(url('/notes/' . $id));
    }

    public function show(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();

        $note = $this->requireOwned((int) ($params['id'] ?? 0));

        View::render('notes.show', [
            'title' => t('Not'),
            'back' => '/notes',
            'csrf' => Csrf::token(),
            'note' => $note,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function edit(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();

        $note = $this->requireOwned((int) ($params['id'] ?? 0));

        View::render('notes.edit', [
            'title' => t('Notu Düzenle'),
            'back' => '/notes/' . (int) $note['id'],
            'csrf' => Csrf::token(),
            'note' => $note,
            'today' => business_today(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $note = $this->requireOwned((int) ($params['id'] ?? 0));
        $input = $request->all();

        if (!$this->notes->update((int) $note['id'], $input, (int) Auth::id())) {
            Flash::withInput($this->notes->errors(), $input);
            redirect(url('/notes/' . (int) $note['id'] . '/edit'));
        }

        Flash::success(t('Not güncellendi.'));
        redirect(url('/notes/' . (int) $note['id']));
    }

    /**
     * Sabitle / sabiti kaldir. Mevcut duruma gore toggle eder.
     */
    public function pin(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $note = $this->requireOwned((int) ($params['id'] ?? 0));
        $pinned = (int) $note['is_pinned'] !== 1;

        if (!$this->notes->setPinned((int) $note['id'], (int) Auth::id(), $pinned)) {
            Flash::error($this->notes->firstError() ?? t('Not güncellenemedi.'));
        } else {
            Flash::success($pinned ? t('Not sabitlendi.') : t('Not sabitten çıkarıldı.'));
        }

        redirect(url('/notes'));
    }

    /* ================================================================== */

    /**
     * Notu bulur ve sahipligi dogrular.
     *
     * Baskasinin notunda 403 doner; notun basligi/icerigi hicbir sekilde
     * hata ekranina tasinmaz.
     */
    private function requireOwned(int $id): array
    {
        $note = $this->notes->find($id);

        if ($note === null) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        if (!$this->notes->isOwner($note, (int) Auth::id())) {
            Auth::forbidden();
        }

        return $note;
    }
}
