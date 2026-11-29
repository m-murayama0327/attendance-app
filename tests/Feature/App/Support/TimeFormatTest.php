<?php

namespace Tests\Feature\App\Support;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TimeFormatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤怠詳細画面を開くと、toDetailDate() が日付を年と月日に分けて出すことを確かめる。
     * 先頭に0を付けて「06月01日」と出す誤りが分かるように、開く勤怠の日付を月と日が1桁の6月1日にする。
     *
     * @return void 返す値はない
     */
    public function test_detail_values_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '在宅勤務のため',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('value="2026年"', false);
        $response->assertSee('value="6月1日"', false);
        $response->assertViewIs('user.user-detail');
        $response->assertSee('value="山田太郎"', false);
        $response->assertSee('name="new_clock_in" value="09:00"', false);
        $response->assertSee('name="new_clock_out" value="18:00"', false);
        $response->assertSee('在宅勤務のため');
        $response->assertSee('action="'.url('/attendance/'.$attendanceRecord->id).'"', false);
    }

    /**
     * 今日の勤怠に退勤がないときに勤怠一覧を開くと、toHourMinute() が空の退勤を空のまま返し、退勤、休憩、合計の欄が空で出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_without_clock_out_shows_empty_columns(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-15',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-15')['clock_out'] === null);
        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-15')['total_time'] === null);
        $this->assertMatchesRegularExpression(
            '#<p class="table__description--item">06/15\(月\)</p>\s*</td>\s*<td class="table__description">\s*<p class="table__description--item">09:00\s*</p>\s*</td>(\s*<td class="table__description">\s*<p class="table__description--item"></p>\s*</td>){3}#',
            $response->getContent()
        );
    }

    /**
     * 勤怠詳細画面を開くと、toHourMinute() が時刻の秒を落として出し、空の時刻を空の欄で出すことを確かめる。
     * 秒を落とさずに出す誤りが分かるように、出勤と休憩の入りの時刻に0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_empty_and_seconds_are_formatted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 12:30:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:23',
            'clock_out' => null,
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:10', 'break_out' => null]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertSee('name="new_clock_in" value="09:00"', false);
        $response->assertSee('name="new_break_in[0]" value="12:00"', false);
        $response->assertSee('name="new_clock_out" value=""', false);
        $response->assertSee('name="new_break_out[0]" value=""', false);
    }
}
