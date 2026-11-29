<?php

namespace Tests\Feature\Resources\Views\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人がログイン画面を開くと、user-login.blade.php がフォームの送り先、見出し、項目名、ボタン、リンクと欄の属性を出し、空の欄でエラーの文言を出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_form_and_texts_are_shown(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('action="/login"', false);
        $response->assertSee('<form class="form" action="/login" method="post" novalidate>', false);
        $response->assertSeeInOrder(['ログイン', 'メールアドレス', 'パスワード', 'ログインする', '会員登録はこちら']);
        $response->assertSee('name="email" value=""', false);
        $response->assertSee('id="password" type="password"', false);
        $this->assertSame(2, preg_match_all('#<div class="form__error">\s*</div>#', $response->getContent()));
    }

    /**
     * エラーで戻ったログイン画面では、user-login.blade.php が送ったメールアドレスを欄に残し、エラーの文言をそれぞれの欄の後に出すことを確かめる。
     * 2つの欄の文言がどちらも出るように、メールアドレスをメール形式でない値にし、パスワードを空にして送る。
     *
     * @return void 返す値はない
     */
    public function test_errors_and_old_input_are_shown(): void
    {
        $this->from('/login')->post('/login', ['email' => 'yamada', 'password' => '']);

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSeeInOrder([
            'name="email" value="yamada"',
            'メールアドレスはメール形式で入力してください',
            'name="password"',
            'パスワードを入力してください',
        ], false);
    }
}
