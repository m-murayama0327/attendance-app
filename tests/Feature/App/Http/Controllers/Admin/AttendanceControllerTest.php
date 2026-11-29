<?php

namespace Tests\Feature\App\Http\Controllers\Admin;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * その日に管理者の勤怠があるときに管理者が勤怠一覧を開くと、index() が管理者の勤怠の行も出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_record_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true, 'name' => '管理 太郎']);
        $this->travelTo(Carbon::parse('2026-06-01 20:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $admin->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSeeInOrder(['管理 太郎', '09:00', '18:00']);
    }

    /**
     * その日に一般ユーザーの勤怠があるときに管理者が勤怠一覧を開くと、index() がその人の名前、時刻、休憩、合計と勤怠詳細画面へのリンクを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_row_values_are_shown_admin_attendance_list(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田 太郎']);
        $this->travelTo(Carbon::parse('2026-06-01 20:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceBreak::factory()->create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
        $attendanceRecord->recalculate();

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSeeInOrder(['山田 太郎', '>09:00<', '>18:00<', '>1:00<'], false);
        $response->assertSee('href="'.url('/attendance/'.$attendanceRecord->id).'"', false);
        $response->assertViewHas('attendanceRecords', fn ($attendanceRecords): bool => $attendanceRecords->first()->total_time === '08:00');
        $response->assertSeeInOrder([
            '<h1 class="content__header--item">2026年06月01日の勤怠</h1>',
            '<p class="table__header--item">名前</p>',
            '<p class="table__header--item">出勤</p>',
            '<p class="table__header--item">退勤</p>',
            '<p class="table__header--item">休憩</p>',
            '<p class="table__header--item">合計</p>',
            '<p class="table__header--item">詳細</p>',
        ], false);
        $response->assertSee('<p class="table__description--item">8:00</p>', false);
        $response->assertSee('href="'.url('/attendance/'.$attendanceRecord->id).'">詳細</a>', false);
    }

    /**
     * 他の一般ユーザーに他の日の勤怠だけがあるときに管理者が勤怠一覧を開くと、index() が表示する日の勤怠だけを出すことを確かめる。
     * 他の日の勤怠が出たことを時刻で見分けられるように、他の日の勤怠の時刻を表示する日の勤怠と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_only_records_of_the_day_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $firstUser = User::factory()->create(['admin_status' => false, 'name' => '山田 太郎']);
        $secondUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 20:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $firstUser->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceRecord::factory()->create([
            'user_id' => $secondUser->id,
            'date' => '2026-05-29',
            'clock_in' => '07:15:00',
            'clock_out' => '16:45:00',
        ]);

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSeeInOrder(['山田 太郎', '09:00', '18:00']);
        $response->assertDontSee('07:15');
        $response->assertDontSee('16:45');
        $response->assertViewIs('admin.admin-attendance-list');
    }

    /**
     * いない人の id でスタッフ別勤怠一覧を開くと、staff() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_id_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/999');

        $response->assertNotFound();
    }

    /**
     * 管理者が CSV を出力すると、export() が csvRows() の返した勤怠の行を見出しの次に書くことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_writes_rows_from_csv_rows(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceBreak::factory()->create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
        $attendanceRecord->recalculate();

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => '2026-06']);

        $response->assertOk();
        $lines = explode("\n", $response->streamedContent());
        $this->assertSame($user->id.',山田太郎,06/01(月),09:00,18:00,1:00,8:00', $lines[1]);
    }

    /**
     * 管理者が CSV を出力すると、export() が一般ユーザーの1か月分の勤怠を BOM 付きの UTF-8 の CSV でダウンロードさせることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_downloads_csv(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => '2026-06']);

        $response->assertOk();
        $response->assertDownload('attendance_'.$user->id.'_2026-06.csv');
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = explode("\n", rtrim(substr($content, 3), "\n"));
        $this->assertSame('ID,名前,日付,出勤,退勤,休憩,合計', $lines[0]);
        $this->assertStringContainsString(',06/01(月),', $lines[1]);
        $this->assertCount(30, array_slice($lines, 1));
    }

    /**
     * CSV の出力で user_id の人がいないと、export() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_missing_user_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => '999', 'year_month' => '2026-06']);

        $response->assertNotFound();
    }

    /**
     * CSV の出力で user_id が管理者の id だと、export() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_admin_user_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $admin->id, 'year_month' => '2026-06']);

        $response->assertNotFound();
    }

    /**
     * CSV の出力で user_id が数字だけでできていないと、export() が見つからない応答を返すことを確かめる。
     * 先頭が数字の値を数として読んで通す誤りが分かるように、送る user_id を一般ユーザーの id の後ろに英字を付けた値にする。
     *
     * @return void 返す値はない
     */
    public function test_export_non_numeric_user_id_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => $user->id.'abc', 'year_month' => '2026-06']);

        $response->assertNotFound();
    }

    /**
     * CSV の出力で year_month が年月として読めないと、export() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_malformed_month_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => 'abc']);

        $response->assertNotFound();
    }

    /**
     * CSV の出力で year_month が存在しない月だと、export() が見つからない応答を返すことを確かめる。
     * 読めた月を翌年の1月に繰り上げて通す誤りが分かるように、送る月を13月にする。
     *
     * @return void 返す値はない
     */
    public function test_export_nonexistent_month_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => '2026-13']);

        $response->assertNotFound();
    }

    /**
     * CSV の出力で year_month が配列だと、export() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_array_month_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => ['2026-06']]);

        $response->assertNotFound();
    }

    /**
     * 他の一般ユーザーにだけ勤怠があるときに CSV を出力すると、export() が送った人の勤怠だけを書くことを確かめる。
     * 人で絞らずに書く誤りが分かるように、他の人の勤怠を出力する月の中の日に作る。
     *
     * @return void 返す値はない
     */
    public function test_export_excludes_other_users_records(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $otherUser = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2026-06-01',
            'clock_in' => '07:15:00',
            'clock_out' => '16:45:00',
        ]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => '2026-06']);

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringNotContainsString('07:15', $content);
        $this->assertStringNotContainsString('16:45', $content);
        $lines = explode("\n", $content);
        $this->assertSame($user->id.',山田太郎,06/01(月),,,,', $lines[1]);
    }

    /**
     * 同じ人に他の月の勤怠だけがあるときに CSV を出力すると、export() が送った月の勤怠だけを書くことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_export_excludes_other_months_records(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-29',
            'clock_in' => '07:15:00',
            'clock_out' => '16:45:00',
        ]);

        $response = $this->actingAs($admin)->post('/export', ['user_id' => (string) $user->id, 'year_month' => '2026-06']);

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('06/01(月)', $content);
        $this->assertStringNotContainsString('05/29', $content);
        $this->assertStringNotContainsString('07:15', $content);
    }

    /**
     * その日のその人の勤怠がある日を管理者が日付で開くと、showDate() がその勤怠の勤怠詳細画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_day_with_record_redirects_to_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-02',
        ]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-02');

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
    }

    /**
     * 承認待ちの申請がある勤怠を管理者が修正すると、update() が勤怠を書き換えて申請を承認待ちのまま残すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_pending_record_can_be_updated(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($admin)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '08:30:00',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'is_approved' => false,
        ]);
    }

    /**
     * その日のその人の勤怠がある日を管理者が日付で修正しても、updateDate() が勤怠を書き換えずにその勤怠の勤怠詳細画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_does_not_overwrite_existing_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-02',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($admin)->post('/admin/attendance/staff/'.$user->id.'/date/2026-06-02', [
            'new_clock_in' => '08:00',
            'new_clock_out' => '17:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }

    /**
     * 承認待ちの申請がある勤怠を管理者が開くと、renderDetail() が読み取り専用にせずに修正のフォームを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_pending_record_is_editable(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('name="new_clock_in"', false);
        $response->assertDontSee('承認待ちのため修正はできません。');
        $response->assertViewIs('admin.admin-detail');
    }

    /**
     * 承認待ちの申請がある勤怠で管理者がエラーで戻ると、renderDetail() が送った値を休憩の行の番号を保ったまま欄に出すことを確かめる。
     * 空の行を詰めて番号をずらすとエラーの文言が別の行に出る誤りが分かるように、1行目の休憩を空にしてエラーになる休憩を2行目に送る。
     * 送った値と勤怠の値を見分けられるように、送る出勤を勤怠の出勤と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_old_input_is_kept_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);
        $this->actingAs($admin)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '10:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['', '19:00', ''],
                'new_break_out' => ['', '13:00', ''],
                'comment' => '',
            ]);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('value="10:00"', false);
        $response->assertSeeInOrder(['name="new_break_in[1]"', '休憩時間が不適切な値です', 'name="new_break_in[2]"'], false);
        $response->assertSee('name="new_break_in[2]" value=""', false);
        $response->assertDontSee('name="new_break_in[3]"', false);
        $response->assertViewIs('admin.admin-detail');
    }

    /**
     * 勤怠がない昨日の日付を管理者が開くと、findOrNewForDate() が日付を通して空の勤怠詳細画面を出すことを確かめる。
     * 開ける日の境目が分かるように、URL の日付を開く日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_opens_day_without_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田 太郎']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-02');

        $response->assertOk();
        $response->assertViewIs('admin.admin-detail');
        $response->assertSee('action="'.url('/admin/attendance/staff/'.$user->id.'/date/2026-06-02').'"', false);
        $response->assertSee('山田 太郎');
        $this->assertMatchesRegularExpression('#name="new_clock_in"\s+value=""#', $response->getContent());
        $this->assertMatchesRegularExpression('#name="new_clock_out"\s+value=""#', $response->getContent());
        $response->assertSee('name="comment" id="comment"></textarea>', false);
    }

    /**
     * URL の日付が今日なら、管理者が開いても findOrNewForDate() が見つからない応答を返すことを確かめる。
     * 開ける日の境目が分かるように、URL の日付を開く日と同じ日にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_today_and_future_return_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-03');

        $response->assertNotFound();
    }

    /**
     * いない人の id で日付の勤怠詳細画面を開くと、findOrNewForDate() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_id_returns_not_found_on_staff_date(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/999/date/2026-06-02');

        $response->assertNotFound();
    }

    /**
     * 管理者の id で日付の勤怠詳細画面を開くと、findOrNewForDate() が見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_id_returns_not_found_on_staff_date(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$admin->id.'/date/2026-06-02');

        $response->assertNotFound();
    }

    /**
     * その日に他の一般ユーザーの勤怠だけがある日を管理者が開くと、findOrNewForDate() が他の人の勤怠を使わずに URL の id の人の名前と空の入力欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_users_record_is_not_used_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田 太郎']);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2026-06-02',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-02');

        $response->assertOk();
        $response->assertSee('山田 太郎');
        $response->assertViewHas('attendanceRecord', fn (array $detail): bool => $detail['clock_in'] === null
            && $detail['clock_out'] === null
            && $detail['breaks'] === []
            && $detail['comment'] === null);
        $response->assertDontSee('value="09:00"', false);
    }

    /**
     * その日にその人の他の日の勤怠だけがある日を管理者が開くと、findOrNewForDate() が他の日の勤怠を使わずに空の入力欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_day_record_is_not_used_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
        ]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-02');

        $response->assertOk();
        $response->assertViewHas('attendanceRecord', fn (array $detail): bool => $detail['clock_in'] === null
            && $detail['clock_out'] === null
            && $detail['breaks'] === []
            && $detail['comment'] === null);
    }
}
