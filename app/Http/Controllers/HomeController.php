<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    /**
     * トップページに来た人を、ログインの状態と役割に合った画面へ移す。
     *
     * @return RedirectResponse ログインの状態と役割に合った画面への転送
     */
    public function __invoke(): RedirectResponse
    {
        $user = Auth::user();

        if ($user === null) {
            return redirect('/login');
        }

        return redirect($user->homePath());
    }
}
