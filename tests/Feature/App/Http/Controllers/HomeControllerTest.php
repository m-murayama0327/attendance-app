<?php

namespace Tests\Feature\App\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーがトップの URL を開くと、__invoke() が打刻画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_general_user_redirects_to_stamp_page(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/');

        $response->assertRedirect('/attendance');
    }

    /**
     * 管理者がトップの URL を開くと、__invoke() が管理者の勤怠一覧画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_redirects_to_admin_attendance_list(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/');

        $response->assertRedirect('/admin/attendance/list');
    }

    /**
     * ログインしていない人がトップの URL を開くと、__invoke() がログイン画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }
}
