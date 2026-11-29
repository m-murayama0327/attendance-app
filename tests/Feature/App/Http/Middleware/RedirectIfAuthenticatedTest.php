<?php

namespace Tests\Feature\App\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedirectIfAuthenticatedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしている管理者がログイン画面を開くと、handle() が管理者の勤怠一覧画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_redirects_from_login(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/login');

        $response->assertRedirect('/admin/attendance/list');
    }

    /**
     * ログインしている一般ユーザーが会員登録を送ると、handle() が打刻画面に移し、ユーザーを増やさないことを確かめる。
     * 止めずに登録まで進む誤りがユーザーの数で分かるように、会員登録の値を登録の確かめを通る正しい値にする。
     *
     * @return void 返す値はない
     */
    public function test_logged_in_user_cannot_register(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/register', [
            'name' => '山田花子',
            'email' => 'hanako@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', ['email' => 'hanako@example.com']);
    }

    /**
     * ログインしていない人がログイン画面を開くと、handle() が止めずに次の処理へ進めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_passes_to_next(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertViewIs('user.user-login');
    }
}
