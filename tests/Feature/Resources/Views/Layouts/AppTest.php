<?php

namespace Tests\Feature\Resources\Views\Layouts;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしている一般ユーザーには、ヘッダーのロゴのリンク、メニュー、ログアウトのフォームとタイトルが出ることを確かめる。
     * 一般ユーザーが GET /attendance を送り、app.blade.php が @if(Auth::check()) の中のメニューとログアウトのフォームを出して、200 でロゴの href="/"、href="/attendance"、href="/attendance/list"、href="/stamp_correction_request/list"、href="/attendance/report"、action="/logout" が出て、<title>勤怠管理システム</title> とロゴの画像（logo.svg、alt="logo"）が出て、メニューの文字「勤怠」「勤怠一覧」「申請」「レポート」とボタン「ログアウト」がこの順に出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_header_and_title_are_shown_to_user(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 08:00:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertSee('href="/attendance"', false);
        $response->assertSee('href="/attendance/list"', false);
        $response->assertSee('href="/stamp_correction_request/list"', false);
        $response->assertSee('href="/attendance/report"', false);
        $response->assertSee('action="/logout"', false);
        $response->assertSee('<title>勤怠管理システム</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSeeInOrder(['>勤怠</a>', '>勤怠一覧</a>', '>申請</a>', '>レポート</a>', 'ログアウト'], false);
    }

    /**
     * ログインしていない人には、ヘッダーのロゴのリンクだけが出て、メニューとログアウトのフォームが出ないことを確かめる。
     * ログインしていない人が GET /login を送り、app.blade.php が @if(Auth::check()) の中を出さずに、200 でロゴの href="/" が出て、action="/logout" と href="/attendance/list" が出ないかを見る。
     *
     * @return void 返す値はない
     */
    public function test_header_menu_is_not_shown_to_guest(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertDontSee('action="/logout"', false);
        $response->assertDontSee('href="/attendance/list"', false);
    }
}
