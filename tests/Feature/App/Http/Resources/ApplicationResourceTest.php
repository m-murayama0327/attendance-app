<?php

namespace Tests\Feature\App\Http\Resources;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationResourceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * API で勤怠の詳細を開くと、toArray() が申請の出勤と退勤を秒まで付いた時刻で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_times_are_returned_with_seconds(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '17:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response = $this->getJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertJsonPath('data.applications.0.new_clock_in', '08:30:00');
        $response->assertJsonPath('data.applications.0.new_clock_out', '17:30:00');
    }
}
