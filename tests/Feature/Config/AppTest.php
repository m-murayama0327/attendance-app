<?php

namespace Tests\Feature\Config;

use App\Models\AttendanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤怠を作ると、設定の timezone で created_at に日本の時刻が入ることを確かめる。
     * 日本の時刻にしない誤りが時刻のずれで分かるように、今の日時を UTC の時刻で固定する。
     *
     * @return void 返す値はない
     */
    public function test_timestamps_use_tokyo_time(): void
    {
        $this->travelTo(Carbon::parse('2026-06-01 00:30:00', 'UTC'));

        $attendanceRecord = AttendanceRecord::factory()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:30:00',
            'clock_out' => null,
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'created_at' => '2026-06-01 09:30:00',
        ]);
    }
}
