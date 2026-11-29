<?php

namespace Tests\Feature\App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreAttendanceRecordRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 他の人に同じ日の勤怠があっても、rules() が date の重なりを送る人の勤怠だけで確かめ、勤怠を登録させることを確かめる。
     * 送る人で絞らずに重なりを確かめる誤りが分かるように、他の一般ユーザーの勤怠を送る日と同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_other_users_same_date_is_accepted(): void
    {
        $otherAttendanceRecord = AttendanceRecord::factory()->create([
            'date' => '2026-05-01',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, []);

        $response->assertCreated();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseCount('attendance_records', 2);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-05-01',
        ]);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $otherAttendanceRecord->id,
            'user_id' => $otherAttendanceRecord->user_id,
            'date' => '2026-05-01',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);
    }

    /**
     * 送る人に同じ日の勤怠がすでにあるなら、rules() が date の重なりで止め、勤怠日のエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_must_be_unique_per_user(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-01',
        ]);

        $response = $this->postAs($user, []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => 'この日付の勤怠は既に登録されています。']);
        $this->assertDatabaseCount('attendance_records', 1);
    }

    /**
     * 退勤時刻が空なら、rules() が clock_out の nullable で通し、退勤が空の勤怠を登録させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_clock_out_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_out' => '']);

        $response->assertCreated();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'clock_out' => null,
        ]);
    }

    /**
     * 退勤時刻が出勤時刻のすぐ後なら、rules() が clock_out の after で止めずに勤怠を登録させることを確かめる。
     * 前後の境目の誤りが分かるように、退勤時刻を出勤時刻の1秒後にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_one_second_after_clock_in_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_in' => '09:00:00', 'clock_out' => '09:00:01']);

        $response->assertCreated();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseCount('attendance_records', 1);
    }

    /**
     * 備考が空なら、rules() が comment の nullable で通し、備考が空の勤怠を登録させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_comment_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['comment' => '']);

        $response->assertCreated();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'comment' => null,
        ]);
    }

    /**
     * 備考が上限の長さちょうどなら、rules() が comment の max で止めずに勤怠を登録させることを確かめる。
     * 上限の境目の誤りが分かるように、備考を上限ちょうどの255文字にする。
     *
     * @return void 返す値はない
     */
    public function test_comment_of_max_length_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $comment = str_repeat('あ', 255);

        $response = $this->postAs($user, ['comment' => $comment]);

        $response->assertCreated();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'comment' => $comment,
        ]);
    }

    /**
     * 勤怠日が空なら、rules() が date の required で止め、勤怠日が必須のエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_is_required(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['date' => '']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => '勤怠日は必須です。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 勤怠日の形が違うなら、rules() が date の date_format で止め、勤怠日の形のエラーを返すことを確かめる。
     * 日付として読めても形の決まりで止まるかが分かるように、勤怠日を区切りだけが違う 2026/05/01 にする。
     *
     * @return void 返す値はない
     */
    public function test_date_format(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['date' => '2026/05/01']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => '勤怠日は YYYY-MM-DD 形式で指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 出勤時刻が空なら、rules() が clock_in の required で止め、出勤時刻が必須のエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_is_required(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_in' => ''], ['clock_out']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は必須です。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 出勤時刻の形が違うなら、rules() が clock_in の date_format で止め、出勤時刻の形のエラーを返すことを確かめる。
     * 秒のない時刻を通す誤りが分かるように、出勤時刻を時と分だけの 09:00 にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_format(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_in' => '09:00'], ['clock_out']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 退勤時刻の形が違うなら、rules() が clock_out の形のエラーだけを返し、前後のエラーを返さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_invalid_clock_out_has_only_format_error(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_out' => '6時']);

        $response->assertUnprocessable();
        $response->assertJsonPath('errors.clock_out', ['退勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 退勤時刻が出勤時刻と同じなら、rules() が clock_out の after で止め、退勤時刻の前後のエラーを返すことを確かめる。
     * 前後の境目の誤りが分かるように、退勤時刻を出勤時刻と同じ時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_same_clock_in_and_out_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_in' => '09:00:00', 'clock_out' => '09:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 備考が上限の長さを1つ超えるなら、rules() が comment の max で止め、備考の長さのエラーを返すことを確かめる。
     * 上限の境目の誤りが分かるように、備考を上限より1文字多い256文字にする。
     *
     * @return void 返す値はない
     */
    public function test_comment_max_length(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['comment' => str_repeat('あ', 256)]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['comment' => '備考は 255 文字以内で入力してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 備考が文字でないなら、rules() が comment の string で止め、備考の型のエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_must_be_string(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['comment' => ['a']]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['comment' => '備考は文字で指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 送る人に別の日の勤怠があっても、rules() が date の重なりを送った日だけで確かめ、勤怠を登録させることを確かめる。
     * 日付で絞らずに重なりを確かめる誤りが分かるように、送る人の勤怠を送る日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_other_date_of_same_user_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-01',
        ]);

        $response = $this->postAs($user, ['date' => '2026-05-02']);

        $response->assertCreated();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseCount('attendance_records', 2);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-05-02',
        ]);
    }

    /**
     * 出勤時刻の形が違うなら、退勤時刻が正しくても、withValidator() が退勤時刻の前後のエラーを消すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_order_error_is_removed_when_clock_in_is_invalid(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_in' => '09:00', 'clock_out' => '18:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonMissingValidationErrors('clock_out');
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 出勤時刻と退勤時刻の両方の形が違うなら、withValidator() が退勤時刻の形のエラーを消さずに残すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_format_error_is_kept_when_clock_in_is_invalid(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->postAs($user, ['clock_in' => '09:00', 'clock_out' => '6時']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '退勤時刻は HH:MM:SS 形式で指定してください。']);
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * ユーザーを Sanctum で認証し、勤怠の登録に JSON を送る。
     * 各テストが確かめる項目のほかでエラーにならないように、変えない項目には正しい値を送る。
     *
     * @param  User  $user  送る人
     * @param  array<string, mixed>  $overrides  既定の値から変える項目と値
     * @param  array<int, string>  $omittedKeys  送らない項目
     * @return TestResponse 送った後の応答
     */
    private function postAs(User $user, array $overrides, array $omittedKeys = []): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/attendance-records', Arr::except(array_merge([
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '打刻漏れのため',
        ], $overrides), $omittedKeys));
    }
}
