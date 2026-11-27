<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Translator;

final class LocaleController
{
    public function update(Request $request): void
    {
        Csrf::requireValid($request);
        $locale = $_POST['locale'] ?? null;
        $path = Translator::returnPath($_POST['return_to'] ?? '/');
        if (Translator::supports($locale)) {
            setcookie('gym_locale', $locale, [
                'expires' => time() + 31536000,
                'path' => base_url() ?: '/',
                'secure' => Auth::secureCookies(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        redirect(url($path));
    }
}
