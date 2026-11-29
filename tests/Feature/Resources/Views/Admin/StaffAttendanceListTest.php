<?php

namespace Tests\Feature\Resources\Views\Admin;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StaffAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 行の日付が昨日のときに管理者がスタッフ別勤怠一覧を開くと、staff-attendance-list.blade.php が勤怠がない日の行に詳細のリンクを出すことを確かめる。
     * 昨日と今日の境目でリンクの出し分けを誤ると分かるように、行の日付を開く日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_detail_link_is_shown_until_yesterday(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id);

        $response->assertOk();
        $response->assertSee('href="'.url('/admin/attendance/staff/'.$user->id.'/date/2026-06-02').'"', false);
    }

    /**
     * 行の日付が今日のときに管理者がスタッフ別勤怠一覧を開くと、staff-attendance-list.blade.php が勤怠がない日の行に詳細のリンクを出さないことを確かめる。
     * 昨日と今日の境目でリンクの出し分けを誤ると分かるように、行の日付を開く日と同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_detail_link_is_not_shown_today(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id);

        $response->assertOk();
        $response->assertDontSee(url('/admin/attendance/staff/'.$user->id.'/date/2026-06-03'), false);
    }

    /**
     * 退勤の打刻漏れの日があるときに管理者がスタッフ別勤怠一覧を開くと、staff-attendance-list.blade.php がその日の退勤、休憩、合計の欄を空で出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_columns_are_empty_without_clock_out(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => null]);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id);

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '#<p class="table__description--item">06/01\(月\)</p>\s*</td>\s*<td class="table__description">\s*<p class="table__description--item">09:00</p>\s*</td>(\s*<td class="table__description">\s*<p class="table__description--item"></p>\s*</td>){3}#',
            $response->getContent()
        );
    }
}
