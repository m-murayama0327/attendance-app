<?php

namespace Tests\Feature\Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceRecordFactoryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 同じ user_id だけを渡して勤怠を何行も作ると、definition() が重ならない日付を入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_factory_creates_rows_for_same_user(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $attendanceRecords = AttendanceRecord::factory()->count(100)->make(['user_id' => $user->id]);

        $this->assertSame(100, $attendanceRecords->pluck('date')->unique()->count());
    }

    /**
     * user_id だけを渡して勤怠を作ると、definition() が今日より前の決まった範囲の日付を入れ、範囲の両端の日も入れることを確かめる。
     * 範囲を1日ずらす誤りが分かるように、1〜365日前の日が全部入る365行を作り、日付の一番前と一番後も確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_factory_dates_are_before_today(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        $user = User::factory()->create(['admin_status' => false]);

        $attendanceRecords = AttendanceRecord::factory()->count(365)->make(['user_id' => $user->id]);

        $this->assertTrue($attendanceRecords->every(fn (AttendanceRecord $attendanceRecord): bool => $attendanceRecord->date >= '2025-06-15' && $attendanceRecord->date <= '2026-06-14'));
        $this->assertSame('2025-06-15', $attendanceRecords->min('date'));
        $this->assertSame('2026-06-14', $attendanceRecords->max('date'));
    }
}
