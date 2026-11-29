<?php

namespace Tests\Feature\Resources\Views\Layouts;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAppTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者には、管理者のヘッダーのロゴのリンク、メニュー、ログアウトのフォームとタイトルが出ることを確かめる。
     * 管理者が GET /admin/attendance/list を送り、admin-app.blade.php が @if(Auth::check() && Auth::user()->admin_status) の中のメニューとログアウトのフォームを出して、200 でロゴの href="/"、href="/admin/attendance/list"、href="/admin/staff/list"、href="/stamp_correction_request/list"、action="/admin/logout" が出て、<title>勤怠管理システム</title> とロゴの画像（logo.svg、alt="logo"）が出て、メニューの文字「勤怠一覧」「スタッフ一覧」「申請一覧」とボタン「ログアウト」がこの順に出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_header_and_title_are_shown_to_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertSee('href="/admin/attendance/list"', false);
        $response->assertSee('href="/admin/staff/list"', false);
        $response->assertSee('href="/stamp_correction_request/list"', false);
        $response->assertSee('action="/admin/logout"', false);
        $response->assertSee('<title>勤怠管理システム</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSeeInOrder(['>勤怠一覧</a>', '>スタッフ一覧</a>', '>申請一覧</a>', 'ログアウト'], false);
    }
}
