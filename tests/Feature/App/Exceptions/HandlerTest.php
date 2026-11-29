<?php

namespace Tests\Feature\App\Exceptions;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HandlerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * API で勤怠が見つからないと、register() が足した renderable() が要件の文言の JSON を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_error_json(): void
    {
        $response = $this->getJson('/api/v1/attendance-records/99999');

        $response->assertNotFound();
        $response->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    /**
     * API で他の一般ユーザーが勤怠を書き換えようとすると、register() が足した renderable() が権限がないという要件の文言の JSON を返し、勤怠が変わらないことを確かめる。
     * 書き換わったら分かるように、送る出勤を勤怠の出勤と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_forbidden_returns_error_json(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        Sanctum::actingAs($otherUser);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, [
            'date' => '2026-06-01',
            'clock_in' => '08:30:00',
            'clock_out' => '18:00:00',
        ]);

        $response->assertForbidden();
        $response->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }

    /**
     * ルートのない API のパスを開くと、register() が足した renderable() が勤怠が見つからないという文言を返さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_route_has_no_record_message(): void
    {
        $response = $this->getJson('/api/foo');

        $response->assertNotFound();
        $response->assertJsonMissing(['error' => '勤怠情報が見つかりませんでした。']);
    }

    /**
     * API でないパスで勤怠が見つからないと、register() が足した renderable() が勤怠が見つからないという文言の JSON を返さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_web_missing_record_is_not_error_json(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/99999');

        $response->assertNotFound();
        $this->assertNotSame(['error' => '勤怠情報が見つかりませんでした。'], json_decode($response->getContent(), true));
    }

    /**
     * API でないパスで他の一般ユーザーが勤怠を開くと、register() が足した renderable() が権限がないという文言の JSON を返さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_web_forbidden_is_not_error_json(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($otherUser)->get('/attendance/'.$attendanceRecord->id);

        $response->assertForbidden();
        $this->assertNotSame(['error' => 'この操作を実行する権限がありません。'], json_decode($response->getContent(), true));
    }

    /**
     * ログインしていない人が Accept なしで API のパスに送ると、shouldReturnJson() がログインが要ることを JSON で返させ、勤怠ができないことを確かめる。
     * Accept で JSON を求めなくても API のパスだけで JSON になると分かるように、Accept を付けずに送る。
     *
     * @return void 返す値はない
     */
    public function test_api_guest_gets_unauthenticated_json_without_accept(): void
    {
        $response = $this->post('/api/v1/attendance-records', ['date' => '2026-06-01', 'clock_in' => '09:00:00']);

        $response->assertUnauthorized();
        $response->assertExactJson(['message' => 'Unauthenticated.']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * ログインしていない人が Accept なしで API でないパスを開くと、shouldReturnJson() が JSON を返させずにログインの画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_web_guest_redirects_to_login_without_accept(): void
    {
        $response = $this->get('/attendance');

        $response->assertRedirect('/login');
    }

    /**
     * ログインしていない人が JSON を求める Accept で API でないパスを開くと、shouldReturnJson() が Laravel の判定のとおりログインが要ることを JSON で返させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_web_guest_gets_json_with_accept(): void
    {
        $response = $this->get('/attendance', ['Accept' => 'application/json']);

        $response->assertUnauthorized();
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
