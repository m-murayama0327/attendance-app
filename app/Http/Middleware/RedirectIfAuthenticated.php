<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     * 管理者と一般ユーザーで最初に使う画面が違うため、ログイン済みの人がログイン画面などを開いたときは役割に合った画面へ移す。
     *
     * @param  Request  $request  届いたリクエスト
     * @param  Closure(Request): (Response)  $next  次の処理
     * @param  string  ...$guards  確かめる認証の種類
     * @return Response 次の処理の応答か、役割に合った画面への転送
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $guards = empty($guards) ? [null] : $guards;

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return redirect(Auth::guard($guard)->user()->homePath());
            }
        }

        return $next($request);
    }
}
