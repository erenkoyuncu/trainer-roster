<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\View;
use App\Services\AuthService;

class AuthController
{
    public function showLogin(Request $request): void
    {
        if (Auth::check()) {
            redirect(url('/dashboard'));
        }

        $error = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_error']);

        View::render('auth.login', [
            'csrf' => Csrf::token(),
            'error' => $error,
        ], 'auth');
    }

    public function login(Request $request): void
    {
        // Login bir HTML formudur: CSRF hatasinda kullanici forma geri gonderilir.
        if (!Csrf::validate(Csrf::tokenFromRequest($request))) {
            $this->failWith(t('Oturum doğrulaması başarısız. Lütfen tekrar deneyin.'));
        }

        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if ($email === '' || $password === '') {
            $this->failWith(t('E-posta ve şifre zorunludur.'));
        }

        $service = new AuthService();

        if (!$service->attempt($email, $password, ($_POST['remember'] ?? null) === '1', $request->ip())) {
            $this->failWith($service->errorMessage());
        }

        redirect(url('/dashboard'));
    }

    public function logout(Request $request): void
    {
        Csrf::requireValid($request);

        (new AuthService())->logout();

        redirect(url('/login'));
    }

    private function failWith(string $message): void
    {
        $_SESSION['flash_error'] = $message;

        redirect(url('/login'));
    }
}
