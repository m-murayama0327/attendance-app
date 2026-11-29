<?php

namespace Tests\Feature\App\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureUserIsAdminTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーが管理者の URL に送ると、handle() が止めてアクセスを拒み、ログインしたままにすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_admin_logout(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/admin/logout');

        $response->assertForbidden();
        $this->assertAuthenticatedAs($user);
    }

    /**
     * ログインしていない人が管理者の URL に送ると、handle() が管理者のログイン画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_admin_login_admin_logout(): void
    {
        $response = $this->post('/admin/logout');

        $response->assertRedirect('/admin/login');
    }

    /**
     * 管理者が管理者の画面を開くと、handle() が止めずに次の処理へ進めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_passes_to_next(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/staff/list');

        $response->assertOk();
        $response->assertViewIs('admin.staff-list');
    }
}
