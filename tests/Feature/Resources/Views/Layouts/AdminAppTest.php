<?php

namespace Tests\Feature\Resources\Views\Layouts;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAppTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者が画面を開くと、admin-app.blade.php が管理者のヘッダーのロゴのリンク、メニュー、ログアウトのフォームとタイトルを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_header_and_title_are_shown_to_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSee('<title>勤怠管理システム</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertSee('action="/admin/logout"', false);
        $response->assertSee('href="/admin/attendance/list"', false);
        $response->assertSee('href="/admin/staff/list"', false);
        $response->assertSee('href="/stamp_correction_request/list"', false);
        $response->assertSeeInOrder(['>勤怠一覧</a>', '>スタッフ一覧</a>', '>申請一覧</a>', 'ログアウト'], false);
    }
}
