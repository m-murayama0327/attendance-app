<?php

namespace Tests\Feature\Resources\Views\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が会員登録画面を開くと、フォームの送り先、見出し、項目名、ボタン、リンクの文字、フォームと欄の属性が出て、欄が空でエラーの文言が出ないことを確かめる。
     * ログインしていない人が GET /register を送り、register.blade.php がフォームと文字を出して、200 で action="/register" が出て、フォームに novalidate が付き、見出し「会員登録」、項目名「名前」「メールアドレス」「パスワード」「パスワード確認」、ボタン「登録する」、リンクの文字「ログインはこちら」がこの順に出て、名前とメールアドレスの欄の値が空で、2つのパスワードの欄が type="password" で、エラーの文言が出ないかを見る。
     *
     * @return void 返す値はない
     */
    public function test_form_and_texts_are_shown(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('action="/register"', false);
        $response->assertSee('<form class="form" action="/register" method="post" novalidate>', false);
        $response->assertSeeInOrder(['会員登録', '名前', 'メールアドレス', 'パスワード', 'パスワード確認', '登録する', 'ログインはこちら']);
        $response->assertSee('name="name" value=""', false);
        $response->assertSee('name="email" value=""', false);
        $response->assertSee('id="password" type="password"', false);
        $response->assertSee('id="password_confirmation" type="password"', false);
        $this->assertSame(4, preg_match_all('#<div class="form__error">\s*</div>#', $response->getContent()));
    }

    /**
     * エラーで戻った会員登録画面では、送った値が欄に残り、エラーの文言がそれぞれの欄の後に出て、送ったパスワードが欄に出ないことを確かめる。
     * 名前に「あ」の256字、メールアドレスに yamada、パスワードに pass、パスワード確認に other を送ってエラーで戻ったときに、ログインしていない人が GET /register を送り、register.blade.php が old() の値と @error の4つの文言を出して、200 で名前の欄が送った256字、その後に「お名前は255文字以内で入力してください」、メールアドレスの欄が yamada、その後に「メールアドレスはメール形式で入力してください」、パスワードの欄の後に「パスワードは8文字以上で入力してください」、パスワード確認の欄の後に「パスワードと一致しません」がこの順に出て、value="pass" と value="other" が出ないかを見る。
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
