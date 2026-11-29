<?php

namespace Tests\Feature\Resources\Views\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人がログイン画面を開くと、フォームの送り先、見出し、項目名、ボタン、リンクの文字、フォームと欄の属性が出て、欄が空でエラーの文言が出ないことを確かめる。
     * ログインしていない人が GET /login を送り、user-login.blade.php がフォームと文字を出して、200 で action="/login" が出て、フォームに novalidate が付き、見出し「ログイン」、項目名「メールアドレス」「パスワード」、ボタン「ログインする」、リンクの文字「会員登録はこちら」がこの順に出て、メールアドレスの欄の値が空で、パスワードの欄が type="password" で、エラーの文言が出ないかを見る。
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
     * エラーで戻ったログイン画面では、送ったメールアドレスが欄に残り、エラーの文言がそれぞれの欄の後に出ることを確かめる。
     * メールアドレスに yamada、パスワードに空を送ってエラーで戻ったときに、ログインしていない人が GET /login を送り、user-login.blade.php が old() の値と @error の2つの文言を出して、200 でメールアドレスの欄が yamada、その後に「メールアドレスはメール形式で入力してください」、パスワードの欄の後に「パスワードを入力してください」がこの順に出るかを見る。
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
