<?php

namespace Tests\Feature\App\Http\Requests\Api\V1;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UpdateAttendanceRecordRequestTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceRecord $attendanceRecord;

    /**
     * 他の一般ユーザーが形の違う出勤時刻を送ると、authorize() が送る人を確かめずに通し、出勤時刻の形のエラーで止まることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_user_gets_validation_error_before_authorization(): void
    {
        $owner = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($owner, '18:00:00', '13:00:00');
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->putAs($user, ['clock_in' => '09:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 直す勤怠そのものと同じ勤怠日を送ると、rules() が直す勤怠そのものを除いて重なりを確かめ、エラーにせずに通すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_same_date_as_own_record_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '2026-05-01']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-01',
        ]);
    }

    /**
     * 他の人に同じ日の勤怠があるときに勤怠日を送ると、rules() が持ち主の勤怠だけで重なりを確かめ、勤怠日を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_users_same_date_is_accepted(): void
    {
        AttendanceRecord::factory()->create(['date' => '2026-05-02']);
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '2026-05-02']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-02',
        ]);
    }

    /**
     * 持ち主に同じ日の別の勤怠があるときに勤怠日を送ると、rules() が勤怠日の重なりのエラーで止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_must_be_unique_per_owner(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-02',
        ]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '2026-05-02']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => 'この日付の勤怠は既に登録されています。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 勤怠日を送らずに他の項目を送ると、rules() が勤怠日を確かめずに通し、他の項目を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_can_be_omitted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '08:00:00']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_in' => '08:00:00',
        ]);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-01',
        ]);
    }

    /**
     * 出勤時刻を送らずに他の項目を送ると、rules() が出勤時刻を確かめずに通し、他の項目を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_can_be_omitted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '2026-05-02']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-02',
        ]);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_in' => '09:00:00',
        ]);
    }

    /**
     * 退勤時刻を空にして送ると、rules() がエラーにせずに通し、退勤時刻を空に直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_clock_out_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_out' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_out' => null,
        ]);
    }

    /**
     * 備考を空にして送ると、rules() がエラーにせずに通し、備考を空に直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_comment_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['comment' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'comment' => null,
        ]);
    }

    /**
     * 備考が上限ちょうどの文字数なら、rules() がエラーにせずに通し、備考を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_of_max_length_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');
        $comment = str_repeat('あ', 255);

        $response = $this->putAs($user, ['comment' => $comment]);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'comment' => $comment,
        ]);
    }

    /**
     * 勤怠日を空にして送ると、rules() が勤怠日が必須のエラーで止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_is_required_when_sent(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => '勤怠日は必須です。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 勤怠日の形が違うと、rules() が勤怠日の形のエラーで止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_format(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '2026/05/02']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => '勤怠日は YYYY-MM-DD 形式で指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 出勤時刻を空にして送ると、rules() が出勤時刻が必須のエラーで止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_is_required_when_sent(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は必須です。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 出勤時刻の形が違うと、rules() が出勤時刻の形のエラーで止めることを確かめる。
     * 勤怠詳細の画面と同じ秒のない形を通す誤りが分かるように、出勤時刻の秒を省く。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_format(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '09:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 退勤時刻の形が違うと、rules() が退勤時刻の形のエラーで止めることを確かめる。
     * 勤怠詳細の画面と同じ秒のない形を通す誤りが分かるように、退勤時刻の秒を省く。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_format(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_out' => '18:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '退勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 備考が上限の文字数を超えると、rules() が備考の文字数のエラーで止めることを確かめる。
     * 上限ちょうどの文字数との境目で止めるかが分かるように、備考を上限より1文字多くする。
     *
     * @return void 返す値はない
     */
    public function test_comment_max_length(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['comment' => str_repeat('あ', 256)]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['comment' => '備考は 255 文字以内で入力してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 備考が文字でないと、rules() が備考の型のエラーで止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_must_be_string(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['comment' => ['a']]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['comment' => '備考は文字で指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 管理者が直すときも、持ち主に同じ日の別の勤怠があれば、rules() が送る人ではなく持ち主の勤怠で重なりを確かめて勤怠日のエラーで止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_update_checks_owner_dates(): void
    {
        $owner = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $owner->id,
            'date' => '2026-05-02',
        ]);
        $this->createAttendanceRecord($owner, '18:00:00', '13:00:00');
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->putAs($admin, ['date' => '2026-05-02']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => 'この日付の勤怠は既に登録されています。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 持ち主に別の日の勤怠があるときに勤怠日を送ると、rules() が送った日と同じ日の勤怠だけで重なりを確かめ、勤怠日を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_date_of_owner_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-02',
        ]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['date' => '2026-05-03']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-03',
        ]);
    }

    /**
     * 今の退勤がない勤怠に出勤時刻だけを送ると、withValidator() が退勤との前後と休憩の戻りを比べずに通し、出勤時刻を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_times_are_not_compared_without_clock_out(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, null, '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '08:00:00']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_in' => '08:00:00',
        ]);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_out' => null,
        ]);
    }

    /**
     * 戻りのない休憩がある勤怠に退勤時刻を送ると、withValidator() が退勤時刻に休憩のエラーを付けて止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_open_break_rejects_clock_out(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, null, null);

        $response = $this->putAs($user, ['clock_out' => '18:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '休憩時間が出勤時刻と退勤時刻の間に収まっていません。']);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
            'comment' => null,
        ]);
    }

    /**
     * 出勤時刻が休憩の入りと同じなら、withValidator() が休憩を勤務の中にあるとして通し、出勤時刻を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_on_break_in_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '12:00:00']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_in' => '12:00:00',
        ]);
    }

    /**
     * 退勤時刻が休憩の戻りと同じなら、withValidator() が休憩を勤務の中にあるとして通し、退勤時刻を直せることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_on_break_out_is_accepted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_out' => '13:00:00']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_out' => '13:00:00',
        ]);
    }

    /**
     * 出勤時刻の形が違うと、withValidator() が退勤時刻との前後を比べず、退勤時刻にエラーを付けないことを確かめる。
     * 前後を比べていれば退勤時刻にもエラーが付いて誤りが分かるように、退勤時刻を出勤時刻より前の時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_times_are_not_compared_with_format_errors(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '09:00', 'clock_out' => '08:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonMissingValidationErrors('clock_out');
        $response->assertJsonValidationErrors(['clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 出勤時刻だけを今の退勤時刻と同じにして送ると、withValidator() が今の退勤時刻と比べ、送った出勤時刻に前後のエラーを付けて止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_equal_to_current_clock_out_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '18:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '退勤時刻は出勤時刻より後の時刻を指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 出勤時刻が休憩の入りより後だと、withValidator() が出勤時刻に休憩のエラーを付けて止めることを確かめる。
     * 休憩の入りと同じ時刻の出勤との境目で止めるかが分かるように、出勤時刻を休憩の入りの1秒後にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_after_break_in_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '12:00:01']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_in' => '休憩時間が出勤時刻と退勤時刻の間に収まっていません。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 退勤時刻だけを今の出勤時刻と同じにして送ると、withValidator() が今の出勤時刻と比べ、送った退勤時刻に前後のエラーを付けて止めることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_equal_to_current_clock_in_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_out' => '09:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 退勤時刻が休憩の戻りより前だと、withValidator() が退勤時刻に休憩のエラーを付けて止めることを確かめる。
     * 休憩の戻りと同じ時刻の退勤との境目で止めるかが分かるように、退勤時刻を休憩の戻りの1秒前にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_before_break_out_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_out' => '12:59:59']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '休憩時間が出勤時刻と退勤時刻の間に収まっていません。']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 出勤時刻と退勤時刻の両方を前後が逆の値で送ると、withValidator() が前後のエラーを退勤時刻だけに付けることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_order_error_goes_to_clock_out_when_both_are_sent(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '19:00:00', 'clock_out' => '18:00:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。']);
        $response->assertJsonMissingValidationErrors('clock_in');
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 休憩が出勤時刻の前と退勤時刻の後の両方にはみ出ると、withValidator() が出勤時刻と退勤時刻の両方に休憩のエラーを付けることを確かめる。
     * 片方だけにエラーを付ける誤りが分かるように、出勤時刻と退勤時刻を両方とも休憩の中の時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_break_outside_both_times_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '18:00:00', '13:00:00');

        $response = $this->putAs($user, ['clock_in' => '12:30:00', 'clock_out' => '12:45:00']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'clock_in' => '休憩時間が出勤時刻と退勤時刻の間に収まっていません。',
            'clock_out' => '休憩時間が出勤時刻と退勤時刻の間に収まっていません。',
        ]);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 渡したユーザーの 2026-05-01 の勤怠（出勤 09:00:00）と休憩1行（入り 12:00:00）を作り、退勤と休憩の戻りを引数の値にしてプロパティの attendanceRecord に入れる。
     *
     * @param  User  $user  勤怠の持ち主
     * @param  string|null  $clockOut  勤怠の退勤（退勤がないときは null）
     * @param  string|null  $breakOut  休憩の戻り（戻りがないときは null）
     * @return void 返す値はない
     */
    private function createAttendanceRecord(User $user, ?string $clockOut, ?string $breakOut): void
    {
        $this->attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => $clockOut,
        ]);
        AttendanceBreak::factory()->create([
            'attendance_record_id' => $this->attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => $breakOut,
        ]);
    }

    /**
     * 渡したユーザーを Sanctum で認証し、作った勤怠の更新に渡した項目だけを JSON で送った応答を返す。
     *
     * @param  User  $user  送る人
     * @param  array<string, mixed>  $values  送る項目と値
     * @return TestResponse 送った後の応答
     */
    private function putAs(User $user, array $values): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->putJson('/api/v1/attendance-records/'.$this->attendanceRecord->id, $values);
    }

    /**
     * 送った値が止められたときに、勤怠が 2026-05-01、出勤 09:00:00、退勤 18:00:00、備考なしのまま変わっていないかを確かめる。
     *
     * @return void 返す値はない
     */
    private function assertAttendanceRecordIsUnchanged(): void
    {
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => null,
        ]);
    }
}
