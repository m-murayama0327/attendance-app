<?php

namespace Tests\Feature\Resources\Views\Reports;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤怠がある一般ユーザーがマイ勤怠レポートを開くと、index.blade.php が見出し、文、3つの節の項目名、分を時間と分の形にした値を出すことを確かめる。
     * 分を落とす誤りが分かるように、勤怠の労働時間を時間で割り切れない510分にする。
     * 今月の異常検知に入るように、勤怠の日をレポートを開く日と同じ月にする。
     *
     * @return void 返す値はない
     */
    public function test_report_texts_and_values_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-11-02',
            'clock_in' => '09:30:00',
            'clock_out' => '19:00:00',
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $attendanceRecord->recalculate();

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $response->assertSeeInOrder([
            'マイ勤怠レポート',
            '過去 6 ヶ月の勤怠データから集計しています。',
            '基本サマリー',
            '総労働時間',
            '8h 30m',
            '総残業時間',
            '0h 30m',
            '平均労働時間 / 日',
            '8h 30m',
            '月次推移（過去 6 ヶ月）',
            '<th>月</th>',
            '<th>労働時間</th>',
            '<th>残業時間</th>',
            '<td>2026-06</td>',
            '<td>0h 0m</td>',
            '<td>0h 0m</td>',
            '<td>2026-07</td>',
            '<td>0h 0m</td>',
            '<td>0h 0m</td>',
            '<td>2026-08</td>',
            '<td>0h 0m</td>',
            '<td>0h 0m</td>',
            '<td>2026-09</td>',
            '<td>0h 0m</td>',
            '<td>0h 0m</td>',
            '<td>2026-10</td>',
            '<td>0h 0m</td>',
            '<td>0h 0m</td>',
            '<td>2026-11</td>',
            '<td>8h 30m</td>',
            '<td>0h 30m</td>',
            '今月の異常検知',
            '基準: 始業 09:00 / 終業 18:00 / 長時間労働は 1 日 10 時間超',
            '遅刻回数',
            '1 回',
            '早退回数',
            '0 回',
            '長時間労働日数',
            '0 日',
        ], false);
    }
}
