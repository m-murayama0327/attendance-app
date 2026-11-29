<?php

namespace Tests\Feature\Resources\Views\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が管理者ログイン画面を開くと、ロゴのリンク、タイトル、ロゴの画像、見出し、項目名、ボタン、フォームと欄の属性が出て、欄が空でエラーの文言が出ないことを確かめる。
     * ログインしていない人が GET /admin/login を送り、admin-login.blade.php がロゴのリンクとフォームと文字を出して、200 でロゴの href="/" が出て、<title>勤怠管理システム</title> とロゴの画像（logo.svg、alt="logo"）が出て、フォームに novalidate が付き、見出し「管理者ログイン」、項目名「メールアドレス」「パスワード」、ボタン「管理者ログインする」がこの順に出て、メールアドレスの欄の値が空で、パスワードの欄が type="password" で、エラーの文言が出ないかを見る。
     *
     * @return void 返す値はない
     */
    public function test_page_texts_and_logo_link_are_shown(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertSee('<title>勤怠管理システム</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSee('<form class="form" action="/admin/login" method="post" novalidate>', false);
        $response->assertSeeInOrder(['管理者ログイン', 'メールアドレス', 'パスワード', '管理者ログインする']);
        $response->assertSee('name="email" value=""', false);
        $response->assertSee('id="password" type="password"', false);
        $this->assertSame(2, preg_match_all('#<div class="form__error">\s*</div>#', $response->getContent()));
    }

    /**
     * エラーで戻った管理者ログイン画面では、送ったメールアドレスが欄に残り、エラーの文言がそれぞれの欄の後に出ることを確かめる。
     * メールアドレスに yamada、パスワードに空を送ってエラーで戻ったときに、ログインしていない人が GET /admin/login を送り、admin-login.blade.php が old() の値と @error の2つの文言を出して、200 でメールアドレスの欄が yamada、その後に「メールアドレスはメール形式で入力してください」、パスワードの欄の後に「パスワードを入力してください」がこの順に出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_errors_and_old_input_are_shown(): void
    {
        $this->from('/admin/login')->post('/admin/login', ['email' => 'yamada', 'password' => '']);

        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSeeInOrder([
            'name="email" value="yamada"',
            'メールアドレスはメール形式で入力してください',
            'name="password"',
            'パスワードを入力してください',
        ], false);
    }
}
