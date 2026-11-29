<?php

namespace Tests\Feature\Resources\Views\Admin;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 表示する日に勤怠がない人がいるときに管理者が勤怠一覧を開くと、admin-attendance-list.blade.php がその人の名前の後に空の欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_without_record_is_shown_by_name_only(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-06-02']));

        $response->assertOk();
        $emptyCell = '<p class="table__description--item"></p>';
        $response->assertSeeInOrder(['山田太郎', $emptyCell, $emptyCell, $emptyCell, $emptyCell], false);
    }

    /**
     * 表示する日が昨日のときに管理者が勤怠一覧を開くと、admin-attendance-list.blade.php が勤怠がない人の行に詳細のリンクを出すことを確かめる。
     * 昨日と今日の境目でリンクの出し分けを誤ると分かるように、表示する日を開く日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_detail_link_is_shown_until_yesterday(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-06-02']));

        $response->assertOk();
        $response->assertSee('href="'.url('/admin/attendance/staff/'.$user->id.'/date/2026-06-02').'"', false);
    }

    /**
     * 表示する日が今日のときに管理者が勤怠一覧を開くと、admin-attendance-list.blade.php が勤怠がない人の行に詳細のリンクを出さないことを確かめる。
     * 昨日と今日の境目でリンクの出し分けを誤ると分かるように、表示する日を開く日と同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_detail_link_is_not_shown_today(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-06-03']));

        $response->assertOk();
        $response->assertDontSee(url('/admin/attendance/staff/'.$user->id.'/date/2026-06-03'), false);
    }

    /**
     * 表示する日に退勤前の人がいるときに管理者が勤怠一覧を開くと、admin-attendance-list.blade.php がその人の退勤、休憩、合計の欄を空で出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_columns_are_empty_before_clock_out(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-03', 'clock_in' => '09:00:00', 'clock_out' => null]);

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '#<p class="table__description--item">山田太郎</p>\s*</td>\s*<td class="table__description">\s*<p class="table__description--item">09:00</p>\s*</td>(\s*<td class="table__description">\s*<p class="table__description--item"></p>\s*</td>){3}#',
            $response->getContent()
        );
    }
}
