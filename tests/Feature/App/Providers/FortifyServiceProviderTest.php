<?php

namespace Tests\Feature\App\Providers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FortifyServiceProviderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 同じ IP から誤ったパスワードで送り続けると、boot() の login の回数の制限が5回目まで通して6回目で止めることを確かめる。
     * 回数の制限が1分に5回までのため、誤ったパスワードの送りを6回送る。
     *
     * @return void 返す値はない
     */
    public function test_login_is_rate_limited(): void
    {
        $this->createUsers();
        Collection::times(4, fn (): TestResponse => $this->from('/login')->post('/login', [
            'email' => 'test@example.com',
            'password' => 'wrongpass',
        ]));

        $fifthResponse = $this->from('/login')->post('/login', ['email' => 'test@example.com', 'password' => 'wrongpass']);
        $sixthResponse = $this->from('/login')->post('/login', ['email' => 'test@example.com', 'password' => 'wrongpass']);

        $fifthResponse->assertRedirect('/login');
        $sixthResponse->assertStatus(429);
    }

    /**
     * 一般ユーザーのログインと管理者のログインに送り続けると、boot() の login の回数の制限が2つを合わせて数えて止めることを確かめる。
     * 2つのログインの回数を合わせて数えると分かるように、5回の送りを一般ユーザーのログインと管理者のログインに分ける。
     *
     * @return void 返す値はない
     */
    public function test_rate_limit_is_shared_with_login(): void
    {
        $this->createUsers();
        Collection::times(3, fn (): TestResponse => $this->from('/login')->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'wrongpass',
        ]));
        Collection::times(2, fn (): TestResponse => $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'wrongpass',
        ]));

        $response = $this->from('/admin/login')->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrongpass']);

        $response->assertStatus(429);
    }

    /**
     * 一般ユーザーが一般ユーザーのログインに送ると、boot() の照合がその一般ユーザーを返してログインした状態にすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_can_login(): void
    {
        $this->createUsers();

        $response = $this->from('/login')->post('/login', ['email' => 'test@example.com', 'password' => 'password']);

        $response->assertRedirect('/attendance');
        $this->assertAuthenticatedAs(User::where('email', 'test@example.com')->sole());
    }

    /**
     * 管理者が管理者のログインに送ると、boot() の照合がその管理者を返してログインした状態にすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_can_login(): void
    {
        $this->createUsers();

        $response = $this->from('/admin/login')->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'password']);

        $response->assertRedirect('/admin/attendance/list');
        $this->assertAuthenticatedAs(User::where('email', 'admin@example.com')->sole());
    }

    /**
     * 一般ユーザーが管理者のログインに送ると、boot() の照合がだれも返さずにログイン情報のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_cannot_login_from_admin_login(): void
    {
        $this->createUsers();

        $response = $this->from('/admin/login')->post('/admin/login', ['email' => 'test@example.com', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest();
    }

    /**
     * 管理者が一般ユーザーのログインに送ると、boot() の照合がだれも返さずにログイン情報のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_cannot_login_from_login(): void
    {
        $this->createUsers();

        $response = $this->from('/login')->post('/login', ['email' => 'admin@example.com', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest();
    }

    /**
     * 会員登録の画面を開くと、boot() が決めた画面に入力4項目とログインの画面へのリンクが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_register_page_is_shown(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('name="name"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('name="password_confirmation"', false);
        $response->assertSee('href="/login"', false);
        $response->assertViewIs('user.register');
    }

    /**
     * 一般ユーザーのログインの画面を開くと、boot() が決めた画面に入力2項目と会員登録の画面へのリンクが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_login_page_is_shown(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('name="email"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('href="/register"', false);
        $response->assertViewIs('user.user-login');
    }

    /**
     * 管理者のログインの画面を開くと、boot() が決めた画面に入力2項目と管理者のログインに送るフォームが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_login_page_is_shown(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSee('action="/admin/login"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('name="password"', false);
        $response->assertViewIs('admin.admin-login');
    }

    /**
     * 未認証の一般ユーザーがメール認証誘導画面を開くと、boot() の verifyEmailView() が決めた画面にメール認証サイトへのリンクと再送のフォームが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_verify_email_page_is_shown(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertOk();
        $response->assertSee('href="http://localhost:8025"', false);
        $response->assertViewIs('auth.verify-email');
        $response->assertSee('action="'.url('/email/verification-notification').'"', false);
    }

    /**
     * 登録していないメールアドレスで一般ユーザーのログインに送ると、boot() の照合がだれも返さずにログイン情報のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_wrong_email_shows_error_login(): void
    {
        $this->createUsers();

        $response = $this->from('/login')->post('/login', ['email' => 'wrong@example.com', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest();
    }

    /**
     * 登録していないメールアドレスで管理者のログインに送ると、boot() の照合がだれも返さずにログイン情報のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_wrong_email_shows_error_admin_login(): void
    {
        $this->createUsers();

        $response = $this->from('/admin/login')->post('/admin/login', ['email' => 'wrong@example.com', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest();
    }

    /**
     * メールアドレスを配列にして一般ユーザーのログインに送ると、boot() の login の回数の制限が止まらずに入力の確かめへ進め、メール形式のエラーを出すことを確かめる。
     * 配列を Str::lower() に渡すと止まるため、送るメールアドレスを配列にする。
     *
     * @return void 返す値はない
     */
    public function test_email_array_is_rejected(): void
    {
        $this->createUsers();

        $response = $this->from('/login')->post('/login', ['email' => ['test@example.com'], 'password' => 'password']);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors(['email' => 'メールアドレスはメール形式で入力してください']);
        $this->assertGuest();
    }

    /**
     * 誤ったパスワードで一般ユーザーのログインに送ると、boot() の照合がだれも返さずにログイン情報のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_wrong_password_shows_error(): void
    {
        $this->createUsers();

        $response = $this->from('/login')->post('/login', ['email' => 'test@example.com', 'password' => 'wrongpass']);

        $response->assertSessionHasErrors(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest();
    }

    /**
     * ログインのテストで使う一般ユーザーと管理者を1人ずつ作る。
     * 一般ユーザーと管理者を取り違えずに照合すると分かるように、どのテストでも一般ユーザーと管理者を両方作る。
     *
     * @return void 返す値はない
     */
    private function createUsers(): void
    {
        User::factory()->create(['email' => 'test@example.com', 'admin_status' => false]);
        User::factory()->create(['email' => 'admin@example.com', 'admin_status' => true]);
    }
}
