<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\UserService;

/**
 * Kullanicinin KENDI hesabi ve profili.
 *
 * Ownership modeli: bu controller'daki hicbir route URL'de kullanici id'si
 * TASIMAZ. Kimlik her zaman Auth::id()'den gelir, request'ten okunmaz.
 * Boylece self-profile tarafinda IDOR yuzeyi yoktur.
 *
 * Admin'in BASKA kullaniciyi duzenlemesi ayri bir akistir
 * (/admin/users/{id}/edit, AdminUserController) ve burayla karismaz.
 *
 * Rol ve durum (status) bu akista DEGISTIRILEMEZ; UserService::updateOwnProfile()
 * bu alanlari input'tan hic okumaz.
 */
class ProfileController
{
    /** @var UserService */
    private $users;

    public function __construct()
    {
        $this->users = new UserService();
    }

    public function index(Request $request): void
    {
        RoleMiddleware::authenticated();

        View::render('profile.index', [
            'title' => t('Profil'),
            'back' => null,
            'profileUser' => $this->users->findWithProfile((int) Auth::id()),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function edit(Request $request): void
    {
        RoleMiddleware::authenticated();

        $user = $this->requireSelf();

        View::render('profile.edit', [
            'title' => t('Profili Düzenle'),
            'back' => '/profile',
            'csrf' => Csrf::token(),
            'profileUser' => $user,
            'today' => business_today(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $userId = (int) Auth::id();
        $input = $request->all();

        if (!$this->users->updateOwnProfile($userId, $input)) {
            Flash::withInput($this->users->errors(), $input);
            redirect(url('/profile/edit'));
        }

        // Auth::user() request boyunca cache'lenir; guncelleme sonrasi
        // header ve profil ekrani eski adi/e-postayi gostermesin diye
        // cache dusurulur. Oturum ve yetkiler etkilenmez.
        Auth::forgetUserCache();

        Flash::success(t('Profil güncellendi.'));
        redirect(url('/profile'));
    }

    public function passwordForm(Request $request): void
    {
        RoleMiddleware::authenticated();

        $this->requireSelf();

        View::render('profile.password', [
            'title' => t('Şifre Değiştir'),
            'back' => '/profile',
            'csrf' => Csrf::token(),
            'minLength' => UserService::MIN_PASSWORD_LENGTH,
            'errors' => Flash::pull('errors', []),
        ]);
    }

    public function updatePassword(Request $request): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $userId = (int) Auth::id();

        if (!$this->users->changePassword($userId, $request->all())) {
            // Girilen sifreler Flash'a TASINMAZ (Flash::withInput password
            // alanlarini temizler); yalniz hata mesajlari geri gonderilir.
            Flash::set('errors', $this->users->errors());
            redirect(url('/profile/password'));
        }

        Auth::keepCurrentSessionAfterPasswordChange($userId, (int) $this->users->passwordVersion());
        Flash::success(t('Şifreniz güncellendi. Diğer cihazlardaki oturumlar kapatıldı.'));
        redirect(url('/profile'));
    }

    /* ================================================================== */

    /**
     * Oturum sahibinin kaydini doner.
     *
     * Auth::requireAuth() zaten akisi kesmis olur; bu kontrol yalniz kayit
     * arada silinmis/pasife alinmis gibi uc durumlar icindir.
     */
    private function requireSelf(): array
    {
        $user = $this->users->findWithProfile((int) Auth::id());

        if (!$user) {
            Auth::forbidden();
        }

        return $user;
    }
}
