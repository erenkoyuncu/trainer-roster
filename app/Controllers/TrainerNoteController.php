<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\OwnershipMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\MemberService;
use App\Services\TrainerNoteService;

/**
 * PT notlari — trainer'in uye HAKKINDA tuttugu profesyonel notlar.
 *
 * Yetki modeli:
 *   - Trainer: yalniz kendisine ATANMIS uyenin baglamina girer
 *     (OwnershipMiddleware::requireTrainerMember) ve orada yalniz KENDI
 *     yazdigi notlari gorur/duzenler. Assignment tek basina not erisimi
 *     saglamaz; ikinci bir egitmen digerinin notlarini goremez.
 *   - Admin: tum PT notlarini SALT OKUNUR gorur. Yazma/duzenleme yapamaz —
 *     boylece not yazarinin kimligi bozulmaz.
 *   - Uye: bu route'lara hicbir kosulda giremez, kendi id'sini yazsa bile.
 *
 * Uyenin KENDI kisisel notlari bu controller'da DEGIL, NoteController
 * icindedir ve trainer/admin tarafindan goruntulenemez.
 */
class TrainerNoteController
{
    /** @var TrainerNoteService */
    private $notes;

    /** @var MemberService */
    private $members;

    public function __construct()
    {
        $this->notes = new TrainerNoteService();
        $this->members = new MemberService();
    }

    /**
     * Uyeye ait PT not gecmisi.
     *
     * Trainer kendi notlarini, admin tum egitmenlerin notlarini gorur.
     */
    public function index(Request $request, array $params): void
    {
        [$member, $user, $isAdmin] = $this->requireMemberContext($params);

        $memberId = (int) $member['id'];

        View::render('members.trainer-notes', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'back' => '/members/' . $memberId,
            'csrf' => Csrf::token(),
            'member' => $member,
            'isAdmin' => $isAdmin,
            'notes' => $isAdmin
                ? $this->notes->forMember($memberId)
                : $this->notes->forTrainerMember((int) $user['id'], $memberId),
            'currentTrainerId' => $isAdmin ? 0 : (int) $user['id'],
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    /**
     * Yeni PT notu. Admin bu akisi KULLANAMAZ.
     */
    public function store(Request $request, array $params): void
    {
        [$member, $user, $isAdmin] = $this->requireMemberContext($params);
        Csrf::requireValid($request);

        $memberId = (int) $member['id'];

        if ($isAdmin) {
            // Admin, egitmenin kimligiyle not uretemez.
            Auth::forbidden();
        }

        $input = $request->all();

        if ($this->notes->create((int) $user['id'], $memberId, $input) === null) {
            // Hata alan bazinda formda gosterilir; ayrica alert basilmaz.
            Flash::withInput($this->notes->errors(), $input);
        } else {
            Flash::success(t('PT notu eklendi.'));
        }

        redirect(url($this->backTo($request, $memberId)));
    }

    public function edit(Request $request, array $params): void
    {
        [$member, $user, $isAdmin] = $this->requireMemberContext($params);

        if ($isAdmin) {
            Auth::forbidden();
        }

        $memberId = (int) $member['id'];
        $note = $this->requireAuthored((int) ($params['noteId'] ?? 0), (int) $user['id'], $memberId);

        View::render('members.trainer-note-edit', [
            'title' => t('PT Notunu Düzenle'),
            'back' => '/members/' . $memberId . '/trainer-notes',
            'csrf' => Csrf::token(),
            'member' => $member,
            'note' => $note,
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        [$member, $user, $isAdmin] = $this->requireMemberContext($params);
        Csrf::requireValid($request);

        if ($isAdmin) {
            Auth::forbidden();
        }

        $memberId = (int) $member['id'];
        $note = $this->requireAuthored((int) ($params['noteId'] ?? 0), (int) $user['id'], $memberId);
        $input = $request->all();

        if (!$this->notes->update((int) $note['id'], (int) $user['id'], $input)) {
            Flash::withInput($this->notes->errors(), $input);
            redirect(url('/members/' . $memberId . '/trainer-notes/' . (int) $note['id'] . '/edit'));
        }

        Flash::success(t('PT notu güncellendi.'));
        redirect(url('/members/' . $memberId . '/trainer-notes'));
    }

    /* ================================================================== */

    /**
     * Uye baglamini dogrular: rol + assignment + uyenin varligi.
     *
     * @return array{0: array, 1: array, 2: bool} [member, currentUser, isAdmin]
     */
    private function requireMemberContext(array $params): array
    {
        RoleMiddleware::trainerOrAdmin();

        $memberId = (int) ($params['id'] ?? 0);

        // Gercek ownership guard: trainer yalniz kendi atanmis uyesine
        // erisebilir; atama pasiflestiginde eski notlarina da eremez.
        OwnershipMiddleware::requireTrainerMember($memberId);

        $member = $this->members->detail($memberId);

        if (!$member) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        $user = Auth::user();

        return [$member, $user, ($user['role'] ?? '') === 'admin'];
    }

    /**
     * Notu bulur ve YAZARLIGI dogrular.
     *
     * Baska egitmenin notu veya baska uyenin baglamindan gonderilen gecerli
     * bir not id'si 403 doner; notun icerigi hata ekranina sizmaz.
     */
    private function requireAuthored(int $noteId, int $trainerId, int $memberId): array
    {
        $note = $this->notes->find($noteId);

        if ($note === null) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        if (!$this->notes->isAuthor($note, $trainerId, $memberId)) {
            Auth::forbidden();
        }

        return $note;
    }

    /**
     * Hizli not formu uye detayindan da gonderilebilir; kullanici geldigi
     * ekrana doner. Hedef SABIT listeden secilir, request'ten alinmaz.
     */
    private function backTo(Request $request, int $memberId): string
    {
        return (string) $request->input('from') === 'member'
            ? '/members/' . $memberId
            : '/members/' . $memberId . '/trainer-notes';
    }
}
