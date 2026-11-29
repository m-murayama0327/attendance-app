<?php

namespace Tests\Feature\Resources\Views\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceRegisterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーが勤怠登録画面を開くと、打刻のフォームの送り先と見出しが出て、日付と時刻の欄が読み取りだけになることを確かめる。
     * 一般ユーザーが GET /attendance を送り、attendance-register.blade.php がフォームと見出しを出して、200 で action="/attendance" が出て、見出し「勤怠登録」が出て、日付と時刻の欄に readonly が付くかを見る。
     *
     * @return void 返す値はない
     */
    public function test_form_and_heading_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 08:00:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('<h1 class="attendance__heading">勤怠登録</h1>', false);
        $response->assertSee('action="/attendance"', false);
        $this->assertMatchesRegularExpression('#class="current-date__item" type="text" value="[^"]*" readonly>#', $response->getContent());
        $this->assertMatchesRegularExpression('#id="currentTime" value="[^"]*" readonly>#', $response->getContent());
    }
}
