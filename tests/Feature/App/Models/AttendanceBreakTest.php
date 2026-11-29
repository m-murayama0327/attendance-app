<?php

namespace Tests\Feature\App\Models;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceBreakTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 今日の休憩に戻りがあるときに打刻画面を開くと、scopeOpen() が戻りのある休憩を除き、出勤中の状態と退勤と休憩入のボタンだけが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_status_after_break(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 14:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('出勤中');
        $response->assertSee('value="clock_out"', false);
        $response->assertSee('value="break_in"', false);
        $response->assertDontSee('value="break_out"', false);
        $response->assertDontSee('value="clock_in"', false);
    }

    /**
     * 今日の休憩に戻りがないときに打刻画面を開くと、scopeOpen() が戻りのない休憩を残し、休憩中の状態と休憩戻のボタンだけが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_status_on_break(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 12:30:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => null]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('休憩中');
        $response->assertSee('value="break_out"', false);
        $response->assertDontSee('value="clock_out"', false);
        $response->assertDontSee('value="break_in"', false);
        $response->assertDontSee('value="clock_in"', false);
        $response->assertSee('value="break_out">休憩戻</button>', false);
    }
}
