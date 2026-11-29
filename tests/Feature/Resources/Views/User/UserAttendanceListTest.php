<?php

namespace Tests\Feature\Resources\Views\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 行の日付が昨日のときに一般ユーザーが勤怠一覧を開くと、user-attendance-list.blade.php が勤怠がない日の行に詳細のリンクと空の欄を出すことを確かめる。
     * 昨日と今日の境目でリンクの出し分けを誤ると分かるように、行の日付を開く日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_day_without_record_has_detail_link_until_yesterday(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '#<p class="table__description--item">06/02\(火\)</p>\s*</td>(\s*<td class="table__description">\s*<p class="table__description--item">\s*</p>\s*</td>){4}#',
            $response->getContent()
        );
        $response->assertSee('href="'.url('/attendance/date/2026-06-02').'"', false);
    }

    /**
     * 行の日付が今日のときに一般ユーザーが勤怠一覧を開くと、user-attendance-list.blade.php が勤怠がない日の行に詳細のリンクを出さないことを確かめる。
     * 昨日と今日の境目でリンクの出し分けを誤ると分かるように、行の日付を開く日と同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_today_has_no_detail_link(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertOk();
        $response->assertDontSee(url('/attendance/date/2026-06-03'), false);
    }
}
