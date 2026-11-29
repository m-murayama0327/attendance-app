<?php

namespace Tests\Feature\App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーのログインで email を空にして送ると、rules() が email を必須の文言で止め、ログインさせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_email_is_required_login(): void
    {
        $this->createGeneralUser();

        $response = $this->from('/login')->post('/login', ['email' => '', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'メールアドレスを入力してください']);
        $this->assertGuest();
    }

    /**
     * 管理者のログインで email を空にして送っても、rules() が email を必須の文言で止め、ログインさせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_email_is_required_admin_login(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'admin_status' => true]);

        $response = $this->from('/admin/login')->post('/admin/login', ['email' => '', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'メールアドレスを入力してください']);
        $this->assertGuest();
    }

    /**
     * ログインで email をメールの形でない文字にして送ると、rules() が email をメール形式の文言で止め、ログインさせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_email_format(): void
    {
        $this->createGeneralUser();

        $response = $this->from('/login')->post('/login', ['email' => 'abc', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'メールアドレスはメール形式で入力してください']);
        $this->assertGuest();
    }

    /**
     * 一般ユーザーのログインで password を空にして送ると、rules() が password を必須の文言で止め、ログインさせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_password_is_required_login(): void
    {
        $this->createGeneralUser();

        $response = $this->from('/login')->post('/login', ['email' => 'test@example.com', 'password' => '']);

        $response->assertSessionHasErrors(['password' => 'パスワードを入力してください']);
        $this->assertGuest();
    }

    /**
     * 管理者のログインで password を空にして送っても、rules() が password を必須の文言で止め、ログインさせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_password_is_required_admin_login(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'admin_status' => true]);

        $response = $this->from('/admin/login')->post('/admin/login', ['email' => 'admin@example.com', 'password' => '']);

        $response->assertSessionHasErrors(['password' => 'パスワードを入力してください']);
        $this->assertGuest();
    }

    /**
     * ログインで password を配列にして送ると、rules() が password を文字で入力する文言で止め、ログインさせないことを確かめる。
     * 中身が登録どおりのパスワードでも止まることが分かるように、password を登録したパスワードを1つだけ入れた配列にする。
     *
     * @return void 返す値はない
     */
    public function test_password_must_be_string(): void
    {
        $this->createGeneralUser();

        $response = $this->from('/login')->post('/login', ['email' => 'test@example.com', 'password' => ['password']]);

        $response->assertSessionHasErrors(['password' => 'パスワードは文字で入力してください']);
        $this->assertGuest();
    }

    /**
     * ログインに使う一般ユーザー（test@example.com、パスワード password）を登録する。
     *
     * @return void 返す値はない
     */
    private function createGeneralUser(): void
    {
        User::factory()->create(['email' => 'test@example.com', 'admin_status' => false]);
    }
}
