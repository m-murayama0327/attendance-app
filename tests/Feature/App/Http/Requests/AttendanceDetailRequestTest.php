<?php

namespace Tests\Feature\App\Http\Requests;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AttendanceDetailRequestTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceRecord $attendanceRecord;

    /**
     * 勤怠がない日の修正申請を送ると、authorize() が確かめずに通し、申請ができることを確かめる。
     * 勤怠がない日は昨日までの日だけを開けるため、今の日時を申請する日の翌日にする。
     *
     * @return void 返す値はない
     */
    public function test_day_without_record_is_authorized(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertRedirect('/attendance/date/2026-06-02');
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 他の一般ユーザーが他の人の勤怠に誤った値を送ると、authorize() が入力を確かめる前に断ることを確かめる。
     * 入力の確かめより先に断ることが分かるように、出勤と備考を空にして送る。
     *
     * @return void 返す値はない
     */
    public function test_other_user_gets_forbidden_for_invalid_values(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherAttendanceRecord = AttendanceRecord::factory()->create(['date' => '2026-06-01']);

        $response = $this->actingAs($user)->post('/attendance/'.$otherAttendanceRecord->id, [
            'new_clock_in' => '',
            'new_clock_out' => '18:00',
            'comment' => '',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 読み取り専用の名前と日付を書き換えて送っても、rules() がその2つを確かめた値に入れず、ユーザーの名前と勤怠の日付が変わらないことを確かめる。
     * 勤怠詳細のフォームは読み取り専用の名前と日付の欄も送るため、name と new_date を書き換えて送る。
     *
     * @return void 返す値はない
     */
    public function test_read_only_fields_are_ignored(): void
    {
        $response = $this->postAsUser(['name' => '別の名前', 'new_date' => '2026-06-05']);

        $response->assertRedirect('/attendance/'.$this->attendanceRecord->id);
        $this->assertDatabaseMissing('users', ['name' => '別の名前']);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'date' => '2026-06-01',
        ]);
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 退勤が出勤より少しでも後なら、rules() が退勤を通し、申請ができることを確かめる。
     * 出勤と同じ時刻の退勤との境目で通すかが分かるように、退勤を出勤の1分後にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_one_minute_after_clock_in_is_accepted(): void
    {
        $response = $this->postAsUser([
            'new_clock_in' => '09:00',
            'new_clock_out' => '09:01',
            'new_break_in' => [''],
            'new_break_out' => [''],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 休憩の戻りが入りより少しでも後なら、rules() が戻りを通し、申請ができることを確かめる。
     * 入りと同じ時刻の戻りとの境目で通すかが分かるように、休憩の戻りを入りの1分後にする。
     *
     * @return void 返す値はない
     */
    public function test_break_out_one_minute_after_break_in_is_accepted(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', ''], 'new_break_out' => ['12:01', '']]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 休憩の入りが出勤と同じ時刻なら、rules() が入りを通し、申請ができることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_on_boundary_is_accepted(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['09:00', ''], 'new_break_out' => ['13:00', '']]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 休憩の戻りが退勤と同じ時刻なら、rules() が戻りを通し、申請ができることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_on_boundary_is_accepted(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', ''], 'new_break_out' => ['18:00', '']]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 備考が上限ちょうどの文字数なら、rules() が備考を通し、申請ができることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_of_max_length_is_accepted(): void
    {
        $response = $this->postAsUser(['comment' => str_repeat('あ', 255)]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 出勤が空なら、rules() が出勤の入力を求める文言を出し、申請ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_is_required(): void
    {
        $response = $this->postAsUser(['new_clock_in' => '']);

        $response->assertSessionHasErrors(['new_clock_in' => '出勤時間を入力してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 出勤が時と分を2桁ずつ書いた形でないなら、rules() が出勤に時刻の誤りの文言を出すことを確かめる。
     * 時が1桁の形を通す誤りが分かるように、出勤を時が1桁の時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_format(): void
    {
        $response = $this->postAsUser(['new_clock_in' => '9:00']);

        $response->assertSessionHasErrors(['new_clock_in' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーが送る出勤が退勤より後なら、rules() が退勤に時刻の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_after_clock_out_application_request(): void
    {
        $response = $this->postAsUser(['new_clock_in' => '19:00', 'new_clock_out' => '18:00']);

        $response->assertSessionHasErrors(['new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 管理者が送る出勤が退勤より後でも、rules() が退勤に時刻の誤りの文言を出し、勤怠が変わらないことを確かめる。
     * 管理者が勤怠を直すときも同じ決まりで止めることを要件が求めるため、管理者として送る。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_after_clock_out_admin_attendance_update(): void
    {
        $response = $this->postAsAdmin(['new_clock_in' => '19:00', 'new_clock_out' => '18:00']);

        $response->assertSessionHasErrors(['new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 退勤が空なら、rules() が退勤の入力を求める文言を出し、申請ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_is_required(): void
    {
        $response = $this->postAsUser(['new_clock_out' => '']);

        $response->assertSessionHasErrors(['new_clock_out' => '退勤時間を入力してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 退勤が時と分だけの形でないなら、rules() が退勤に時刻の誤りの文言を出すことを確かめる。
     * 秒まで付けた形を通す誤りが分かるように、退勤に秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_format(): void
    {
        $response = $this->postAsUser(['new_clock_out' => '18:00:00']);

        $response->assertSessionHasErrors(['new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 出勤と退勤が同じ時刻なら、rules() が退勤に時刻の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_same_clock_in_and_out_is_rejected(): void
    {
        $response = $this->postAsUser(['new_clock_in' => '09:00', 'new_clock_out' => '09:00']);

        $response->assertSessionHasErrors(['new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の入りが出勤より前なら、rules() が入りに休憩の誤りの文言を出すことを確かめる。
     * 出勤と同じ時刻の入りとの境目で止めるかが分かるように、休憩の入りを出勤の1分前にする。
     *
     * @return void 返す値はない
     */
    public function test_break_in_before_clock_in(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['08:59', ''], 'new_break_out' => ['13:00', '']]);

        $response->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーが送る休憩の入りが退勤より後なら、rules() が入りに休憩の誤りの文言を出すことを確かめる。
     * 退勤と同じ時刻の入りとの境目で止めるかが分かるように、休憩の入りを退勤の1分後にする。
     *
     * @return void 返す値はない
     */
    public function test_break_in_after_clock_out_application_request(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['18:01', ''], 'new_break_out' => ['13:00', '']]);

        $response->assertSessionHasErrors([
            'new_break_in.0' => '休憩時間が不適切な値です',
            'new_break_out.0' => '休憩時間が不適切な値です',
        ]);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 管理者が送る休憩の入りが退勤より後でも、rules() が入りに休憩の誤りの文言を出し、勤怠が変わらないことを確かめる。
     * 管理者が勤怠を直すときも同じ決まりで止めることを要件が求めるため、管理者として送る。
     * 退勤と同じ時刻の入りとの境目で止めるかが分かるように、休憩の入りを退勤の1分後にする。
     *
     * @return void 返す値はない
     */
    public function test_break_in_after_clock_out_admin_attendance_update(): void
    {
        $response = $this->postAsAdmin(['new_break_in' => ['18:01', ''], 'new_break_out' => ['13:00', '']]);

        $response->assertSessionHasErrors([
            'new_break_in.0' => '休憩時間が不適切な値です',
            'new_break_out.0' => '休憩時間が不適切な値です',
        ]);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 休憩の入りが退勤と同じ時刻で戻りが空なら、rules() が入りを通し、戻りにだけ休憩の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_on_clock_out_without_break_out_is_rejected(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['18:00', ''], 'new_break_out' => ['', '']]);

        $response->assertSessionDoesntHaveErrors('new_break_in.0');
        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の戻りだけがあって入りが空なら、rules() が入りに休憩の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_only_is_rejected(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['', ''], 'new_break_out' => ['13:00', '']]);

        $response->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の入りが時と分だけの形でないなら、rules() が入りに休憩の誤りの文言を出すことを確かめる。
     * 秒まで付けた形を通す誤りが分かるように、休憩の入りに秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_break_in_format(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00:00', ''], 'new_break_out' => ['13:00', '']]);

        $response->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の入りを配列でなく文字で送ると、rules() が止めて勤怠詳細に移し、休憩の入りにエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_string_is_rejected(): void
    {
        $response = $this->postAsUser(['new_break_in' => 'abc']);

        $response->assertRedirect('/attendance/'.$this->attendanceRecord->id);
        $response->assertSessionHasErrors('new_break_in');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の戻りを配列でなく文字で送ると、rules() が止めて勤怠詳細に移し、休憩の戻りにエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_string_is_rejected(): void
    {
        $response = $this->postAsUser(['new_break_out' => 'abc']);

        $response->assertRedirect('/attendance/'.$this->attendanceRecord->id);
        $response->assertSessionHasErrors('new_break_out');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 備考を文字でなく配列で送ると、rules() が止めて勤怠詳細に移し、備考に誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_array_is_rejected(): void
    {
        $response = $this->postAsUser(['comment' => ['a']]);

        $response->assertRedirect('/attendance/'.$this->attendanceRecord->id);
        $response->assertSessionHasErrors(['comment' => '備考が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の入りだけがあって戻りが空なら、rules() が戻りに休憩の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_only_is_rejected(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', ''], 'new_break_out' => ['', '']]);

        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の戻りが時と分だけの形でないなら、rules() が戻りに休憩の誤りの文言を出すことを確かめる。
     * 秒まで付けた形を通す誤りが分かるように、休憩の戻りに秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_break_out_format(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', ''], 'new_break_out' => ['13:00:00', '']]);

        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーが送る休憩の戻りが退勤より後なら、rules() が戻りに休憩か退勤の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_after_clock_out_application_request(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', ''], 'new_break_out' => ['18:30', '']]);

        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 管理者が送る休憩の戻りが退勤より後でも、rules() が戻りに休憩か退勤の誤りの文言を出し、勤怠が変わらないことを確かめる。
     * 管理者が勤怠を直すときも同じ決まりで止めることを要件が求めるため、管理者として送る。
     *
     * @return void 返す値はない
     */
    public function test_break_out_after_clock_out_admin_attendance_update(): void
    {
        $response = $this->postAsAdmin(['new_break_in' => ['12:00', ''], 'new_break_out' => ['18:30', '']]);

        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 休憩が2行あるとき、rules() が戻りを同じ行の入りと比べ、2行目の戻りにだけエラーを出すことを確かめる。
     * 他の行の入りと比べる誤りが分かるように、2行目の戻りを1行目の入りより後で2行目の入りより前にする。
     *
     * @return void 返す値はない
     */
    public function test_break_rules_compare_same_row(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', '15:00'], 'new_break_out' => ['13:00', '12:30']]);

        $response->assertSessionHasErrors('new_break_out.1');
        $response->assertSessionDoesntHaveErrors(['new_break_in.0', 'new_break_out.0']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の入りと戻りが同じ時刻なら、rules() が戻りに休憩の誤りの文言を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_equal_to_break_in_is_rejected(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', ''], 'new_break_out' => ['12:00', '']]);

        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーが送る備考が空なら、rules() が備考の記入を求める文言を出し、申請ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_is_required_application_request(): void
    {
        $response = $this->postAsUser(['comment' => '']);

        $response->assertSessionHasErrors(['comment' => '備考を記入してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 管理者が送る備考が空でも、rules() が備考の記入を求める文言を出し、勤怠が変わらないことを確かめる。
     * 管理者が勤怠を直すときも同じ決まりで止めることを要件が求めるため、管理者として送る。
     *
     * @return void 返す値はない
     */
    public function test_comment_is_required_admin_attendance_update(): void
    {
        $response = $this->postAsAdmin(['comment' => '']);

        $response->assertSessionHasErrors(['comment' => '備考を記入してください']);
        $this->assertAttendanceRecordIsUnchanged();
    }

    /**
     * 備考が上限の文字数を超えると、rules() が文字数の上限を伝える文言を出すことを確かめる。
     * 上限ちょうどの文字数との境目で止めるかが分かるように、備考を上限より1文字多くする。
     *
     * @return void 返す値はない
     */
    public function test_comment_max_length(): void
    {
        $response = $this->postAsUser(['comment' => str_repeat('あ', 256)]);

        $response->assertSessionHasErrors(['comment' => '備考は255文字以内で入力してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 前の休憩の戻りと同じ時刻に次の休憩が入るなら、withValidator() が重なっていないとして通し、申請ができることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_adjacent_breaks_are_accepted(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', '13:00'], 'new_break_out' => ['13:00', '13:30']]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * 次の休憩が前の休憩の戻りより前に入るなら、withValidator() が2行目の入りに休憩の誤りの文言を出すことを確かめる。
     * 戻りと同じ時刻の入りとの境目で止めるかが分かるように、2行目の入りを1行目の戻りの1分前にする。
     *
     * @return void 返す値はない
     */
    public function test_overlapping_breaks_are_rejected(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', '12:59'], 'new_break_out' => ['13:00', '13:30']]);

        $response->assertSessionHasErrors(['new_break_in.1' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩の時刻の形に誤りがあるとき、withValidator() が休憩どうしの重なりを比べないことを確かめる。
     * 重なりを比べていれば2行目の入りにもエラーが出て誤りが分かるように、2行目の入りを1行目の休憩の中の時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_breaks_are_not_compared_with_other_errors(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:00', '12:30'], 'new_break_out' => ['13:00', 'abc']]);

        $response->assertSessionDoesntHaveErrors('new_break_in.1');
        $response->assertSessionHasErrors('new_break_out.1');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 休憩が入りの早い順に並んでいなくても、withValidator() が入りの順に並べ替えて比べ、重なった休憩の入りにエラーを出すことを確かめる。
     * 並べ替えずに比べるとエラーが2行目の入りに出て誤りが分かるように、入りの遅い休憩を1行目にして送る。
     *
     * @return void 返す値はない
     */
    public function test_breaks_are_compared_in_time_order(): void
    {
        $response = $this->postAsUser(['new_break_in' => ['12:30', '12:00'], 'new_break_out' => ['13:30', '13:00']]);

        $response->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 長い休憩の中に短い休憩が2つあるとき、withValidator() がそれまでで一番遅い戻りと比べ、2つの短い休憩の入りにエラーを出すことを確かめる。
     * 直前の休憩の戻りと比べると3行目の重なりを見逃して誤りが分かるように、3行目の休憩を2行目の戻りより後で1行目の戻りより前にする。
     *
     * @return void 返す値はない
     */
    public function test_breaks_inside_long_break_are_rejected(): void
    {
        $response = $this->postAsUser([
            'new_break_in' => ['12:00', '13:00', '14:00'],
            'new_break_out' => ['15:00', '13:30', '14:30'],
        ]);

        $response->assertSessionHasErrors([
            'new_break_in.1' => '休憩時間が不適切な値です',
            'new_break_in.2' => '休憩時間が不適切な値です',
        ]);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーとその人の勤怠を作り、正しい値の一部を変えて勤怠詳細から送った応答を返す。
     * 入力の誤りで勤怠詳細に移るかを確かめられるように、送る前の画面を勤怠詳細にする。
     *
     * @param  array<string, mixed>  $overrides  正しい値から変える項目と値
     * @return TestResponse 送った後の応答
     */
    private function postAsUser(array $overrides): TestResponse
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user);

        return $this->actingAs($user)
            ->from('/attendance/'.$this->attendanceRecord->id)
            ->post('/attendance/'.$this->attendanceRecord->id, array_merge($this->validValues('在宅勤務のため'), $overrides));
    }

    /**
     * 管理者と一般ユーザーの勤怠を作り、管理者として正しい値の一部を変えて勤怠詳細から送った応答を返す。
     * 入力の誤りで勤怠詳細に移るかを確かめられるように、送る前の画面を勤怠詳細にする。
     *
     * @param  array<string, mixed>  $overrides  正しい値から変える項目と値
     * @return TestResponse 送った後の応答
     */
    private function postAsAdmin(array $overrides): TestResponse
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user);

        return $this->actingAs($admin)
            ->from('/attendance/'.$this->attendanceRecord->id)
            ->post('/attendance/'.$this->attendanceRecord->id, array_merge($this->validValues('打刻の時刻を誤ったため'), $overrides));
    }

    /**
     * 今の日時を 2026-06-02 10:00 に固定し、渡したユーザーの 2026-06-01 の勤怠（09:00〜18:00、休憩 12:00〜13:00）を作ってプロパティの attendanceRecord に入れる。
     *
     * @param  User  $user  勤怠の持ち主
     * @return void 返す値はない
     */
    private function createAttendanceRecord(User $user): void
    {
        $this->travelTo(Carbon::parse('2026-06-02 10:00:00'));
        $this->attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceBreak::factory()->create([
            'attendance_record_id' => $this->attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
    }

    /**
     * 勤怠詳細の画面から送る正しい値（出勤 09:00、退勤 18:00、休憩1行 12:00〜13:00、追加用の両方空の行）を返す。
     * 勤怠詳細のフォームは休憩を足すための空の行も送るため、休憩の入りと戻りの最後に両方空の行を入れる。
     *
     * @param  string  $comment  備考
     * @return array<string, mixed> 送る値
     */
    private function validValues(string $comment): array
    {
        return [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => $comment,
        ];
    }

    /**
     * 管理者の直しが止められたときに、勤怠の出勤と退勤が作ったときの 09:00〜18:00 のままかを確かめる。
     *
     * @return void 返す値はない
     */
    private function assertAttendanceRecordIsUnchanged(): void
    {
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }
}
