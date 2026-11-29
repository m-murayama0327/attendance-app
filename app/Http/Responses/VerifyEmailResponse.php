<?php

namespace App\Http\Responses;

use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;

class VerifyEmailResponse implements VerifyEmailResponseContract
{
    /**
     * メール認証を済ませた人を勤怠登録画面へ移す。
     * 認証の後はいつも勤怠登録画面へ移すため、認証の前に開こうとしていた画面には戻さない。
     *
     * @param  Request  $request  認証のリンクを開いたリクエスト
     * @return RedirectResponse 勤怠登録画面への転送
     */
    public function toResponse($request): RedirectResponse
    {
        return redirect(RouteServiceProvider::HOME);
    }
}
