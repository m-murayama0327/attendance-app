<?php

namespace Tests\Feature\App\Http\Controllers;

use App\Http\Controllers\AttendanceController;
use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーが打刻の画面を開くと、index() が今の日付と時刻を表示用の文字にして出すことを確かめる。
     * 先頭に0を付けて「06月01日」と出す誤りが分かるように、開く日を月と日が1桁の6月1日にする。
     * 時の先頭の0を落として「8:05」と出す誤りが分かるように、開く時刻を時が1桁の8時台にする。
     *
     * @return void 返す値はない
     */
    public function test_date_and_time_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 08:05:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('value="2026年6月1日(月)"', false);
        $response->assertSee('value="08:05"', false);
        $response->assertViewIs('user.attendance-register');
    }

    /**
     * 打刻の画面を作る途中で日付が変わっても、index() が日付と時刻を1回だけ取った今の日時から作ることを確かめる。
     * 今の日時を2回取ると日付だけが翌日になる誤りが分かるように、最初に読む日時を日付が変わる1秒前にする。
     *
     * @return void 返す値はない
     */
    public function test_date_and_time_are_taken_once(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $request = Request::create('/attendance');
        $request->setUserResolver(fn (): User => $user);
        $isFirstRead = true;
        $this->travelTo(function () use (&$isFirstRead): Carbon {
            $now = Carbon::parse($isFirstRead ? '2026-11-30 23:59:59' : '2026-12-01 00:00:00');
            $isFirstRead = false;

            return $now;
        });

        $view = app(AttendanceController::class)->index($request);

        $this->assertSame('2026年11月30日(月)', $view->getData()['formattedDate']);
        $this->assertSame('23:59', $view->getData()['formattedTime']);
    }

    /**
     * 勤務外の一般ユーザーが出勤を打刻すると、store() が今日の勤怠を1行作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_is_written_when_off_duty(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 09:00:00'));

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_IN]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
        ]);
    }

    /**
     * 勤務外の一般ユーザーが退勤を打刻しても、store() が勤怠と休憩の行を作らないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_is_ignored_when_off_duty(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 18:00:00'));

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_OUT]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 0);
        $this->assertDatabaseCount('breaks', 0);
    }

    /**
     * 勤務外の一般ユーザーが休憩入を打刻しても、store() が勤怠と休憩の行を作らないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_is_ignored_when_off_duty(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 12:00:00'));

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_BREAK_IN]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 0);
        $this->assertDatabaseCount('breaks', 0);
    }

    /**
     * 勤務外の一般ユーザーが休憩戻を打刻しても、store() が勤怠と休憩の行を作らないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_is_ignored_when_off_duty(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 13:00:00'));

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_BREAK_OUT]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 0);
        $this->assertDatabaseCount('breaks', 0);
    }

    /**
     * 出勤中の一般ユーザーが退勤を打刻すると、store() が今日の勤怠に退勤の時刻を書くことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_is_written_when_working(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 18:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_OUT]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_out' => '18:00:00',
        ]);
    }

    /**
     * 出勤中の一般ユーザーが休憩入を打刻すると、store() が戻りの空の休憩を1行作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_is_written_when_working(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 12:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_BREAK_IN]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('breaks', 1);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => null,
        ]);
    }

    /**
     * 休憩中の一般ユーザーが休憩戻を打刻すると、store() がその休憩に戻りの時刻を書くことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_is_written_when_on_break(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 13:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);
        $attendanceBreak = AttendanceBreak::factory()->create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => null,
        ]);

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_BREAK_OUT]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('breaks', [
            'id' => $attendanceBreak->id,
            'break_out' => '13:00:00',
        ]);
    }

    /**
     * その日の自分の勤怠がある日を日付で開くと、showDate() がその勤怠の勤怠詳細画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_day_with_record_redirects_to_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-02',
        ]);

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-02');

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
    }

    /**
     * 承認待ちの申請がない勤怠を修正すると、update() が申請を1行作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_is_created_without_pending(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseHas('applications', [
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);
    }

    /**
     * 承認待ちの申請がある勤怠を修正しても、update() が申請を増やさないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_pending_record_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * その日の自分の勤怠がある日を日付で修正しても、updateDate() が申請を作らずにその勤怠の勤怠詳細画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_day_with_record_does_not_create_application(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-02',
        ]);

        $response = $this->actingAs($user)->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 勤怠がない日に承認待ちの申請があるときに日付で修正しても、updateDate() が申請を増やさないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_second_application_is_rejected(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-02',
        ]);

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
     * エラーで戻った後に承認待ちの申請ができたときに勤怠詳細画面を開くと、renderDetail() が送った値を使わずに勤怠の値を読み取り専用で出すことを確かめる。
     * 送った値と勤怠の値を見分けられるように、送る出勤を勤怠の出勤と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_old_input_is_ignored_when_pending(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $this->actingAs($user)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '10:00',
                'new_clock_out' => '18:00',
                'comment' => '',
            ]);
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertDontSee('value="10:00"', false);
        $response->assertSee('value="09:00"', false);
        $response->assertSee('承認待ちのため修正はできません。');
        $response->assertViewIs('user.user-detail');
    }

    /**
     * その日に他の人の勤怠だけがある日を開くと、findOrNewForDate() が他の人の勤怠を使わずに空の入力欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_users_record_is_not_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2026-06-02',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-02');

        $response->assertOk();
        $response->assertSee('id="new_clock_in" type="text" name="new_clock_in" value=""', false);
        $response->assertSee('name="new_clock_out" value=""', false);
        $response->assertSee('name="new_break_in[0]" value=""', false);
        $response->assertSee('name="new_break_out[0]" value=""', false);
        $response->assertSee('id="comment" name="comment"></textarea>', false);
        $response->assertDontSee('value="09:00"', false);
    }

    /**
     * その日に自分の他の日の勤怠だけがある日を開くと、findOrNewForDate() が他の日の勤怠を使わずに空の入力欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_day_record_is_not_used(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-02');

        $response->assertOk();
        $response->assertSee('id="new_clock_in" type="text" name="new_clock_in" value=""', false);
        $response->assertSee('name="new_clock_out" value=""', false);
        $response->assertSee('name="new_break_in[0]" value=""', false);
        $response->assertSee('name="new_break_out[0]" value=""', false);
        $response->assertSee('id="comment" name="comment"></textarea>', false);
    }

    /**
     * 勤怠がない昨日の日付を開くと、findOrNewForDate() が日付を通して空の勤怠詳細画面を出すことを確かめる。
     * 開ける日の境目が分かるように、URL の日付を開く日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_detail_of_day_without_record_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-02');

        $response->assertOk();
        $response->assertViewIs('user.user-detail');
        $response->assertSee('action="'.url('/attendance/date/2026-06-02').'"', false);
        $response->assertSee('name="name" value="山田太郎"', false);
        $response->assertSee('2026年');
        $response->assertSee('6月2日');
        $response->assertSee('name="new_clock_in" value=""', false);
        $response->assertSee('name="new_clock_out" value=""', false);
        $response->assertSee('id="comment" name="comment"></textarea>', false);
    }

    /**
     * URL の日付が今日なら、findOrNewForDate() が見つからない応答を返すことを確かめる。
     * 開ける日の境目が分かるように、URL の日付を開く日と同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_today_and_future_return_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-03');

        $response->assertNotFound();
    }
}
