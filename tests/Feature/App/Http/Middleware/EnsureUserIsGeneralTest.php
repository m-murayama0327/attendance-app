<?php

namespace Tests\Feature\App\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureUserIsGeneralTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者が一般ユーザーの画面を開くと、handle() が止めて禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_attendance_page(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance');

        $response->assertForbidden();
    }

    /**
     * 一般ユーザーが一般ユーザーの画面を開くと、handle() が止めずに次の処理へ進めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_passes_to_next(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertViewIs('user.attendance-register');
    }
}
