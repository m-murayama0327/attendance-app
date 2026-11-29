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
     * その人の勤怠があるなら、マイ勤怠レポートの見出し、文、3つの節の項目名と、分を時間と分の形にした値が出ることを確かめる。
     * 2026-11-02 の勤怠（09:30〜19:00、休憩 12:00〜13:00、work_minutes 510、overtime_minutes 30、遅刻）があるときに、一般ユーザーが 2026-11-16 に GET /attendance/report を送り、index.blade.php が渡された値を各項目に出して、200 で見出し「マイ勤怠レポート」、文「過去 6 ヶ月の勤怠データから集計しています。」、「基本サマリー」の「総労働時間」8h 30m、「総残業時間」0h 30m、「平均労働時間 / 日」8h 30m、「月次推移（過去 6 ヶ月）」の見出し「月」「労働時間」「残業時間」と 2026-06〜2026-11 の6行（2026-11 だけ 8h 30m と 0h 30m、他は 0h 0m）、「今月の異常検知」の基準の文と「遅刻回数」1 回、「早退回数」0 回、「長時間労働日数」0 日がこの順に出るかを見る。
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
