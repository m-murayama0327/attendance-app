<?php

namespace Tests\Feature\App\Http;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KernelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーが管理者の勤怠詳細の URL をない番号で開くと、$middlewarePriority が EnsureUserIsAdmin を勤怠を探す処理より先に動かして禁止の応答を返すことを確かめる。
     * 勤怠を探す処理が先に動くと勤怠が見つからない応答になって誤りが分かるように、開く勤怠の番号を勤怠のない番号にする。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_for_missing_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/attendance/999');

        $response->assertForbidden();
    }

    /**
     * 管理者が一般ユーザーの勤怠詳細の URL をない番号で開くと、$middlewarePriority が EnsureUserIsGeneral を勤怠を探す処理より先に動かして禁止の応答を返すことを確かめる。
     * 勤怠を探す処理が先に動くと勤怠が見つからない応答になって誤りが分かるように、開く勤怠の番号を勤怠のない番号にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_for_missing_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance/detail/999');

        $response->assertForbidden();
    }
}
