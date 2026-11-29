<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * ログインした人を、管理者は勤怠一覧画面（管理者）へ、一般ユーザーは打刻画面へ移す。
     * ログインの後はいつも役割に合った画面へ移すため、ログイン前に開いていたページには戻さない。
     *
     * @param  Request  $request  ログインのリクエスト
     * @return RedirectResponse 役割に合った画面への転送
     */
    public function toResponse($request): RedirectResponse
    {
        return redirect($request->user()->homePath());
    }
}
