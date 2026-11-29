<?php

namespace Tests\Feature\Resources\Views\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が管理者ログイン画面を開くと、admin-login.blade.php がロゴのリンク、タイトル、見出し、項目名、ボタンと欄の属性を出し、空の欄でエラーの文言を出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_page_texts_and_logo_link_are_shown(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSee('<title>勤怠管理システム</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertSee('<form class="form" action="/admin/login" method="post" novalidate>', false);
        $response->assertSeeInOrder(['管理者ログイン', 'メールアドレス', 'パスワード', '管理者ログインする']);
        $response->assertSee('name="email" value=""', false);
        $response->assertSee('id="password" type="password"', false);
        $this->assertSame(2, preg_match_all('#<div class="form__error">\s*</div>#', $response->getContent()));
    }

    /**
     * エラーで戻った管理者ログイン画面では、admin-login.blade.php が送ったメールアドレスを欄に残し、エラーの文言をそれぞれの欄の後に出すことを確かめる。
     * 2つの欄の文言がどちらも出るように、メールアドレスをメール形式でない値にし、パスワードを空にして送る。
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
