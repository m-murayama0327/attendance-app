<?php

namespace Tests\Feature\Resources\Views\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が会員登録画面を開くと、register.blade.php がフォームの送り先、見出し、項目名、ボタン、リンクと欄の属性を出し、空の欄でエラーの文言を出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_form_and_texts_are_shown(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSeeInOrder(['会員登録', '名前', 'メールアドレス', 'パスワード', 'パスワード確認', '登録する', 'ログインはこちら']);
        $response->assertSee('action="/register"', false);
        $response->assertSee('<form class="form" action="/register" method="post" novalidate>', false);
        $response->assertSee('name="name" value=""', false);
        $response->assertSee('name="email" value=""', false);
        $response->assertSee('id="password" type="password"', false);
        $response->assertSee('id="password_confirmation" type="password"', false);
        $this->assertSame(4, preg_match_all('#<div class="form__error">\s*</div>#', $response->getContent()));
    }

    /**
     * エラーで戻った会員登録画面では、register.blade.php が送った名前とメールアドレスを欄に残し、エラーの文言をそれぞれの欄の後に出し、送ったパスワードを欄に出さないことを確かめる。
     * 4つの欄の文言がどれも出るように、名前を上限より1字長く、メールアドレスをメール形式でない値に、パスワードを8文字より短く、パスワード確認をパスワードと違う値にして送る。
     *
     * @return void 返す値はない
     */
    public function test_errors_and_old_input_are_shown(): void
    {
        $name = str_repeat('あ', 256);
        $this->from('/register')->post('/register', [
            'name' => $name,
            'email' => 'yamada',
            'password' => 'pass',
            'password_confirmation' => 'other',
        ]);

        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSeeInOrder([
            'name="name" value="'.$name.'"',
            'お名前は255文字以内で入力してください',
            'name="email" value="yamada"',
            'メールアドレスはメール形式で入力してください',
            'name="password"',
            'パスワードは8文字以上で入力してください',
            'name="password_confirmation"',
            'パスワードと一致しません',
        ], false);
        $response->assertDontSee('value="pass"', false);
        $response->assertDontSee('value="other"', false);
    }
}
