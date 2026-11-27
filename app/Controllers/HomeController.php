<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;

class HomeController
{
    public function index(Request $request): void
    {
        if (Auth::check()) {
            redirect(url('/dashboard'));
        }

        redirect(url('/login'));
    }
}
