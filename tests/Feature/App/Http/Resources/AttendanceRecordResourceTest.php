<?php

namespace Tests\Feature\App\Http\Resources;

use App\Http\Resources\AttendanceRecordResource;
use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRecordResourceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 関連を読んであるときに API で勤怠の詳細を開くと、toArray() が勤怠と関連のキーを決めた順で返すことを確かめる。
     * 合計と休憩の合計が空でない値で返るように、休憩のある勤怠を作って計算し直す。
     *
     * @return void 返す値はない
     */
    public function test_record_keys_are_returned_in_order(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '在宅勤務のため',
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $attendanceRecord->recalculate();
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertOk();
        $this->assertSame(
            ['id', 'user_id', 'user', 'date', 'clock_in', 'clock_out', 'total_time', 'total_break_time', 'comment', 'breaks', 'applications'],
            array_keys($response->json('data')),
        );
        $response->assertJsonPath('data.date', '2026-06-01');
        $response->assertJsonPath('data.clock_in', '09:00:00');
        $response->assertJsonPath('data.clock_out', '18:00:00');
        $response->assertJsonPath('data.total_time', '08:00');
        $response->assertJsonPath('data.total_break_time', '01:00');
        $response->assertJsonPath('data.comment', '在宅勤務のため');
    }

    /**
     * 関連を読んでいない勤怠を渡すと、toArray() が返す配列に関連のキーを入れないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_relation_keys_are_omitted_when_not_loaded(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $resourceArray = (new AttendanceRecordResource($attendanceRecord->fresh()))->resolve();

        $this->assertSame(['id', 'user_id', 'date', 'clock_in', 'clock_out', 'total_time', 'total_break_time', 'comment'], array_keys($resourceArray));
    }

    /**
     * 休憩も申請もない勤怠を API で開くと、toArray() が休憩と申請を空の配列で返し、休憩の合計を空で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_relations_are_returned_as_empty_arrays(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $attendanceRecord->recalculate();

        $response = $this->getJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertJsonPath('data.breaks', []);
        $response->assertJsonPath('data.applications', []);
        $response->assertJsonPath('data.user', ['id' => $user->id, 'name' => $user->name]);
        $response->assertJsonPath('data.total_break_time', null);
    }
}
