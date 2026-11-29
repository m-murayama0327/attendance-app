<?php

namespace Tests\Feature\Routes;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が公開API の勤怠の一覧を開くと、api.php のルートの行が auth:sanctum を付けずに通すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_can_read_index(): void
    {
        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $response->assertJsonStructure(['data']);
    }

    /**
     * 公開API の勤怠の詳細で勤怠がないと、api.php のルートの行がルートモデルバインディングで見つからないと返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_show(): void
    {
        $response = $this->getJson('/api/v1/attendance-records/99999');

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が公開API の勤怠の詳細を開くと、api.php のルートの行が auth:sanctum を付けずに通すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_can_read_show(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $attendanceRecord->id);
    }

    /**
     * ログインしていない人が公開API の勤怠の登録を送ると、api.php のルートの行が auth:sanctum で止め、勤怠ができないことを確かめる。
     * ログインしていない人が Accept なしで送っても JSON で返ると分かるように、Accept を付けずに送る。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_store(): void
    {
        $response = $this->post('/api/v1/attendance-records', ['date' => '2026-06-01', 'clock_in' => '09:00:00']);

        $response->assertUnauthorized();
        $this->assertDatabaseCount('attendance_records', 0);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * 公開API の PUT の勤怠の更新で勤怠がないと、api.php のルートの行がルートモデルバインディングで見つからないと返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_put(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/99999', ['date' => '2026-06-01', 'clock_in' => '09:00:00']);

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が公開API の PUT の勤怠の更新を送ると、api.php のルートの行が auth:sanctum で止め、勤怠が変わらないことを確かめる。
     * 書き換わったら分かるように、送る出勤を勤怠の出勤と違う時刻にする。
     * ログインしていない人が Accept なしで送っても JSON で返ると分かるように、Accept を付けずに送る。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_put(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->put('/api/v1/attendance-records/'.$attendanceRecord->id, ['date' => '2026-06-01', 'clock_in' => '08:30:00']);

        $response->assertUnauthorized();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * 公開API の PATCH の勤怠の更新で勤怠がないと、api.php のルートの行がルートモデルバインディングで見つからないと返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_patch(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        Sanctum::actingAs($user);

        $response = $this->patchJson('/api/v1/attendance-records/99999', ['comment' => '在宅勤務のため']);

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が公開API の PATCH の勤怠の更新を送ると、api.php のルートの行が auth:sanctum で止め、勤怠が変わらないことを確かめる。
     * 書き換わったら分かるように、送る備考を勤怠の備考と違う文字にする。
     * ログインしていない人が Accept なしで送っても JSON で返ると分かるように、Accept を付けずに送る。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_patch(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'comment' => '元の備考']);

        $response = $this->patch('/api/v1/attendance-records/'.$attendanceRecord->id, ['comment' => '在宅勤務のため']);

        $response->assertUnauthorized();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'comment' => '元の備考']);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * 公開API の勤怠の削除で勤怠がないと、api.php のルートの行がルートモデルバインディングで見つからないと返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_delete(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/v1/attendance-records/99999');

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が公開API の勤怠の削除を送ると、api.php のルートの行が auth:sanctum で止め、勤怠の行が残ることを確かめる。
     * ログインしていない人が Accept なしで送っても JSON で返ると分かるように、Accept を付けずに送る。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_delete(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->delete('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertUnauthorized();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id]);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
