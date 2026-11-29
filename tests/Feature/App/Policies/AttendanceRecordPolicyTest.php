<?php

namespace Tests\Feature\App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceRecordPolicyTest extends TestCase
{
    use RefreshDatabase;

    // 3つのテストが勤怠詳細から送る値
    // どんな場面の直しかを読む人が取り違えないように、休憩のない勤怠に休憩1行を足す値の備考を「休憩の打刻漏れのため」にする。
    private const DETAIL_VALUES = [
        'new_clock_in' => '09:00',
        'new_clock_out' => '18:00',
        'new_break_in' => ['12:00'],
        'new_break_out' => ['13:00'],
        'comment' => '休憩の打刻漏れのため',
    ];

    // 2つのテストが公開API の更新で送る値
    // 書き換わったら分かるように、出勤を勤怠の出勤と違う時刻にする。
    // どんな場面の直しかを読む人が取り違えないように、時刻を変える値の備考を「打刻の時刻を誤ったため」にする。
    private const API_VALUES = [
        'date' => '2026-06-01',
        'clock_in' => '09:30:00',
        'clock_out' => '18:00:00',
        'comment' => '打刻の時刻を誤ったため',
    ];

    /**
     * 管理者が一般ユーザーの勤怠を直すと、before() が許し、申請を作らずに勤怠に備考と休憩を書くことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_is_updated_directly(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($user);

        $response = $this->actingAs($admin)->post('/attendance/'.$attendanceRecord->id, self::DETAIL_VALUES);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'comment' => '休憩の打刻漏れのため',
        ]);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 管理者が公開API で一般ユーザーの勤怠を消すと、before() が delete() を調べずに許して勤怠が消えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_can_delete_via_api(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($user);
        Sanctum::actingAs($admin);

        $response = $this->deleteJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertNoContent();
        $this->assertModelMissing($attendanceRecord);
    }

    /**
     * 勤怠の持ち主が勤怠詳細画面を開くと、view() が許して画面を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_owner_can_view(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($user);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertViewIs('user.user-detail');
    }

    /**
     * 他の一般ユーザーが勤怠詳細画面を開くと、view() が許さずに止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_user_gets_forbidden(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($otherUser);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertForbidden();
    }

    /**
     * 勤怠の持ち主が勤怠詳細から直しを送ると、update() が許して申請ができることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_owner_can_update(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($user);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, self::DETAIL_VALUES);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseHas('applications', [
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'comment' => '休憩の打刻漏れのため',
        ]);
    }

    /**
     * 他の一般ユーザーが勤怠詳細から直しを送ると、update() が許さずに止め、申請ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_user_gets_forbidden_on_request(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($otherUser);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, self::DETAIL_VALUES);

        $response->assertForbidden();
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 勤怠の持ち主が公開API で勤怠を更新すると、update() が許して勤怠が書き換わることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_owner_can_update_via_api(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($user);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, self::API_VALUES);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '09:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);
    }

    /**
     * 他の一般ユーザーが公開API で勤怠を更新すると、update() が許さずに権限がないという文言を返し、勤怠が変わらないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_user_gets_forbidden_on_api_update(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($otherUser);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, self::API_VALUES);

        $response->assertForbidden();
        $response->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '09:00:00',
            'comment' => null,
        ]);
    }

    /**
     * 勤怠の持ち主が公開API で勤怠を消すと、delete() が許して勤怠が消えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_owner_can_delete_via_api(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($user);
        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertNoContent();
        $this->assertModelMissing($attendanceRecord);
    }

    /**
     * 他の一般ユーザーが公開API で勤怠を消すと、delete() が許さずに権限がないという文言を返し、勤怠が残ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_user_gets_forbidden_on_api_delete(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = $this->createAttendanceRecord($otherUser);
        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertForbidden();
        $response->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
        $this->assertModelExists($attendanceRecord);
    }

    /**
     * 渡した一般ユーザーの 2026-06-01 の休憩のない勤怠（09:00〜18:00）を作る。
     *
     * @param  User  $user  勤怠の持ち主の一般ユーザー
     * @return AttendanceRecord 作った勤怠
     */
    private function createAttendanceRecord(User $user): AttendanceRecord
    {
        return AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }
}
