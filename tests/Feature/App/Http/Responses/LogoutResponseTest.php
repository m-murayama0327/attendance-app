<?php

namespace Tests\Feature\App\Http\Responses;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutResponseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーのログアウトの URL に送ると、toResponse() が一般ユーザーのログイン画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_redirects_to_login(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    /**
     * 管理者のログアウトの URL に送ると、toResponse() が管理者のログイン画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_redirects_to_admin_login(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->post('/admin/logout');

        $response->assertRedirect('/admin/login');
        $this->assertGuest();
    }
}
