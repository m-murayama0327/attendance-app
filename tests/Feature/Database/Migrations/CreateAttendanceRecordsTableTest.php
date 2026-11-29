<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAttendanceRecordsTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 3つのフラグを渡さずに勤怠を作ると、up() が3つのフラグに既定の false を入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_flags_default_to_false(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $attendanceRecord = $attendanceRecord->fresh();

        $this->assertFalse($attendanceRecord->is_late_arrival);
        $this->assertFalse($attendanceRecord->is_early_departure);
        $this->assertFalse($attendanceRecord->is_long_work);
    }

    /**
     * 勤怠があるユーザーを消そうとすると、up() が付けた user_id の外部キーが消す処理を止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_with_record_cannot_be_deleted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $this->assertThrows(
            fn () => $user->delete(),
            QueryException::class,
            'Cannot delete or update a parent row'
        );
    }

    /**
     * ある人の勤怠がある日に別の人の勤怠を作ると、up() のユニーク制約が止めずに2人の勤怠を残すことを確かめる。
     * ユニーク制約を日付だけに付ける誤りが分かるように、2人の勤怠の日付を同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_other_user_can_have_same_date(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);

        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->assertDatabaseHas('attendance_records', ['user_id' => $otherUser->id, 'date' => '2026-06-01']);
    }

    /**
     * 同じ人の同じ日の勤怠を2行作ろうとすると、up() のユニーク制約が2行目を止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_is_unique_per_user_and_date(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $this->assertThrows(
            fn () => AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']),
            QueryException::class,
            'Duplicate entry'
        );
    }
}
