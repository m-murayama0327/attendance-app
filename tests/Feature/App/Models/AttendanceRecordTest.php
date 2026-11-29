<?php

namespace Tests\Feature\App\Models;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AttendanceRecordTest extends TestCase
{
    use RefreshDatabase;

    // monthlyRows() が1日分の行に持たせるキー（提供された Blade と勤怠一覧の画面が読む名前）
    private const ROW_KEYS = ['date', 'full_date', 'clock_in', 'clock_out', 'total_break_time', 'total_time', 'id'];

    /**
     * 計算で決まる値を渡しても、fill() が is_late_arrival と work_minutes を入れずに空のままにすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_calculated_values_are_not_fillable(): void
    {
        $attendanceRecord = new AttendanceRecord;

        $attendanceRecord->fill(['is_late_arrival' => true, 'work_minutes' => 999]);

        $this->assertNull($attendanceRecord->is_late_arrival);
        $this->assertNull($attendanceRecord->work_minutes);
    }

    /**
     * フラグを渡さずに作った勤怠を読み直すと、$casts が遅刻、早退、長時間勤務の3つのフラグを真偽値の偽で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_flags_are_cast_to_bool(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create()->fresh();

        $this->assertFalse($attendanceRecord->is_late_arrival);
        $this->assertFalse($attendanceRecord->is_early_departure);
        $this->assertFalse($attendanceRecord->is_long_work);
    }

    /**
     * 勤怠を消すと、booted() が同じ人と日付の申請と申請の休憩だけを消すことを確かめる。
     * 他の日の申請まで消す誤りが分かるように、同じ人の別の日の申請も作る。
     *
     * @return void 返す値はない
     */
    public function test_deleting_record_deletes_applications(): void
    {
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create(['application_id' => $application->id]);
        $otherDayApplication = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);

        $attendanceRecord->delete();

        $this->assertModelMissing($application);
        $this->assertModelExists($otherDayApplication);
        $this->assertDatabaseCount('proposal_breaks', 0);
    }

    /**
     * user() が勤怠の user_id のユーザーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($attendanceRecord->user->is($user));
    }

    /**
     * 他の勤怠にも休憩があるときに、breaks() がこの勤怠の休憩だけを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_has_breaks(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create();
        $otherAttendanceRecord = AttendanceRecord::factory()->create();
        $attendanceBreak = AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $otherAttendanceRecord->id]);

        $this->assertSame([$attendanceBreak->id], $attendanceRecord->breaks->pluck('id')->all());
    }

    /**
     * 月末の日に勤怠一覧を開いても、resolveMonthView() が前月と翌月を1か月ずつずらさずに渡すことを確かめる。
     * 翌月に31日がないと2月を飛ばして3月になる誤りが分かるように、勤怠一覧を開く日を1月31日にする。
     *
     * @return void 返す値はない
     */
    public function test_next_month_does_not_overflow(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-01-31 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('previousMonth', '2025-12');
        $response->assertViewHas('nextMonth', '2026-02');
    }

    /**
     * 年の最後の月に勤怠一覧を開くと、resolveMonthView() が翌月を次の年の最初の月にして渡すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_next_month_crosses_year(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('nextMonth', '2027-01');
    }

    /**
     * 月の途中の日を指定して勤怠一覧を開くと、resolveMonthView() がその月の初めの日から行を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_is_moved_to_first_day_of_month(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list?'.http_build_query(['date' => '2026-06-15']));

        $response->assertSee('2026/06');
        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => $rows[0]['full_date'] === '2026-06-01');
    }

    /**
     * 勤怠がある月の勤怠一覧を開くと、monthlyRows() がその日の行に日付、時刻、休憩、合計、勤怠詳細のリンクを入れ、画面に表の見出しと行の値が順に出ることを確かめる。
     * 提供された画面の見本では6月23日の行が2つあったため、勤怠一覧に6月23日の行が1つだけ出ることも確かめる。
     *
     * @return void 返す値はない
     */
    public function test_row_values_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $attendanceRecord->recalculate();
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-01') === [
            'date' => '06/01(月)',
            'full_date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'total_break_time' => '01:00',
            'total_time' => '08:00',
            'id' => $attendanceRecord->id,
        ]);
        $response->assertSeeInOrder([
            '<h1 class="content__header--item">勤怠一覧</h1>',
            '<p class="table__header--item">日付</p>',
            '<p class="table__header--item">出勤</p>',
            '<p class="table__header--item">退勤</p>',
            '<p class="table__header--item">休憩</p>',
            '<p class="table__header--item">合計</p>',
            '<p class="table__header--item">詳細</p>',
        ], false);
        $response->assertSee('1:00');
        $response->assertSee('href="'.url('/attendance/'.$attendanceRecord->id).'"', false);
        $response->assertSeeInOrder(['06/01(月)', '09:00', '>18:00<', '>1:00<', '>8:00<', 'href="'.url('/attendance/'.$attendanceRecord->id).'">詳細</a>'], false);
        $this->assertSame(1, substr_count($response->getContent(), '06/23(火)'));
    }

    /**
     * 他の人の勤怠もあるときに勤怠一覧を開くと、monthlyRows() がその人の勤怠だけを月の全部の日の行に出すことを確かめる。
     * 他の人の出勤が出たときに見分けられるように、他の人の出勤をその人のどの出勤とも違う時刻にする。
     * 月の最後の日の勤怠を読み漏らす誤りが分かるように、自分の3つ目の勤怠の日を月の最後の日の6月30日にする。
     *
     * @return void 返す値はない
     */
    public function test_only_own_records_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02', 'clock_in' => '09:10:00']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-30', 'clock_in' => '09:20:00']);
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-02', 'clock_in' => '07:45:00']);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertOk();
        $response->assertSee('09:00');
        $response->assertDontSee('07:45');
        $response->assertViewIs('user.user-attendance-list');
        $response->assertSeeInOrder(['09:00', '09:10', '09:20']);
    }

    /**
     * 他の一般ユーザーの勤怠もあるときにスタッフ別の勤怠一覧を開くと、monthlyRows() が選んだ人の勤怠だけを出し、画面に名前、表の見出し、行の値、CSV 出力のフォームが出ることを確かめる。
     * 他の人の出勤が出たときに見分けられるように、他の一般ユーザーの出勤を選んだ人の出勤と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_selected_users_records_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $attendanceRecord->recalculate();
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01', 'clock_in' => '07:45:00']);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id);

        $response->assertOk();
        $response->assertSee('09:00');
        $response->assertDontSee('07:45');
        $response->assertViewIs('admin.staff-attendance-list');
        $response->assertSee('山田太郎さんの勤怠');
        $response->assertSeeInOrder([
            '<p class="table__header--item">日付</p>',
            '<p class="table__header--item">出勤</p>',
            '<p class="table__header--item">退勤</p>',
            '<p class="table__header--item">休憩</p>',
            '<p class="table__header--item">合計</p>',
            '<p class="table__header--item">詳細</p>',
        ], false);
        $response->assertSeeInOrder(['>06/01(月)<', '>09:00<', '>18:00<', '>1:00<', '>8:00<'], false);
        $response->assertSee('action="/export"', false);
        $response->assertSee('value="CSV出力"', false);
        $response->assertSee('name="user_id" value="'.$user->id.'"', false);
    }

    /**
     * スタッフ別の勤怠一覧を開くと、monthlyRows() が勤怠のある日の行に勤怠詳細へのリンクを入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_detail_link_on_day_with_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id);

        $response->assertOk();
        $response->assertSee('href="'.url('/attendance/'.$attendanceRecord->id).'"', false);
    }

    /**
     * 勤怠のない今日より後の月を開くと、monthlyRows() がその月の全部の日の行を時刻が空のまま作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_future_month_shows_empty_rows(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list?'.http_build_query(['date' => '2026-07']));

        $response->assertOk();
        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => count($rows) === 31
            && collect($rows)->every(fn (array $row): bool => $row['clock_in'] === null && $row['clock_out'] === null));
    }

    /**
     * 2月を渡すと、monthlyRows() が2月の全部の日の行を作り、どの行にも画面が読むキーを同じ順で入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_monthly_rows_cover_february(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $rows = AttendanceRecord::monthlyRows($user, Carbon::parse('2026-02-01'));

        $this->assertCount(28, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => array_keys($row) === self::ROW_KEYS));
    }

    /**
     * 小の月を渡すと、monthlyRows() がその月の全部の日の行を作り、どの行にも画面が読むキーを同じ順で入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_monthly_rows_cover_30_day_month(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $rows = AttendanceRecord::monthlyRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => array_keys($row) === self::ROW_KEYS));
    }

    /**
     * 大の月を渡すと、monthlyRows() がその月の全部の日の行を作り、どの行にも画面が読むキーを同じ順で入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_monthly_rows_cover_31_day_month(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $rows = AttendanceRecord::monthlyRows($user, Carbon::parse('2026-07-01'));

        $this->assertCount(31, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => array_keys($row) === self::ROW_KEYS));
    }

    /**
     * 今日の勤怠がないときに出勤を打つと、clockIn() が作った勤怠の出勤が勤怠一覧のその日の行に出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_is_shown_after_stamp(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-01')['clock_in'] === '09:00');
    }

    /**
     * 一般ユーザーが出勤と休憩を打つと、clockIn() が作った勤怠の出勤と休憩が管理者の勤怠一覧にその人の名前の後に出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_stamps_are_shown_to_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);
        $this->stamp($user, '2026-06-01 13:00:00', AttendanceRecord::ACTION_BREAK_OUT);

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSeeInOrder(['山田太郎', '09:00', '1:00']);
    }

    /**
     * 今日の勤怠があるときにもう一度出勤を打っても、clockIn() が勤怠を増やさず最初の出勤の時刻を残すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_twice_keeps_first_value(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 09:00:00'));
        AttendanceRecord::clockIn($user);
        $this->travelTo(Carbon::parse('2026-06-01 09:05:00'));

        AttendanceRecord::clockIn($user);

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00']);
    }

    /**
     * 出勤の打刻の途中で0時を過ぎても、clockIn() が日付と出勤の時刻を同じ1つの今の日時から作ることを確かめる。
     * 日付と時刻を別々に読むと日付だけが次の日になる誤りが分かるように、最初に読む今の日時を0時の1秒前にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_keeps_date_across_midnight(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $isFirstRead = true;
        $this->travelTo(function () use (&$isFirstRead): Carbon {
            $now = Carbon::parse($isFirstRead ? '2026-11-30 23:59:59' : '2026-12-01 00:00:00');
            $isFirstRead = false;

            return $now;
        });

        AttendanceRecord::clockIn($user);

        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-11-30', 'clock_in' => '23:59:59']);
    }

    /**
     * 今日の勤怠がないときに出勤を打つと、clockIn() が今の日付と秒までの時刻で勤怠を作り、打刻画面に出勤中の状態が出ることを確かめる。
     * 秒を落として保存する誤りが分かるように、出勤を打つ時刻に0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_saves_time(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->stamp($user, '2026-06-01 09:30:15', AttendanceRecord::ACTION_CLOCK_IN);
        $stampPage = $this->actingAs($user)->get('/attendance');

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:30:15']);
        $stampPage->assertSee('出勤中');
    }

    /**
     * 今日の勤怠がないときに出勤を打つと、clockIn() が作った勤怠の遅刻を計算することを確かめる。
     * 計算しなければ遅刻が偽のままで誤りが分かるように、出勤を打つ時刻を始業の9時より後にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_calculates_new_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->stamp($user, '2026-06-01 09:30:15', AttendanceRecord::ACTION_CLOCK_IN);

        $response->assertRedirect('/attendance');
        $this->assertTrue(AttendanceRecord::sole()->is_late_arrival);
    }

    /**
     * 出勤した後に退勤を打つと、clockOut() が書いた退勤が勤怠一覧のその日の行に出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_is_shown_after_stamp(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 18:00:00', AttendanceRecord::ACTION_CLOCK_OUT);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-01')['clock_out'] === '18:00');
    }

    /**
     * 出勤の1秒後に退勤を打つと、clockOut() が退勤を書くことを確かめる。
     * 出勤と同じ秒の退勤を書かない分かれ目のすぐ外を確かめるように、退勤を打つ時刻を出勤の1秒後にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_one_second_after_clock_in_is_saved(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);

        $response = $this->stamp($user, '2026-06-01 09:00:01', AttendanceRecord::ACTION_CLOCK_OUT);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'clock_out' => '09:00:01']);
    }

    /**
     * 出勤と同じ秒に退勤を打つと、clockOut() が退勤を書かずに空のままにすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_at_same_second_is_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);

        $response = $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_OUT);

        $response->assertRedirect('/attendance');
        $this->assertNull(AttendanceRecord::sole()->clock_out);
    }

    /**
     * 出勤した後に退勤を打つと、clockOut() が秒までの退勤を書いて勤務時間を計算し、打刻画面に退勤済の状態とお礼の文言が出ることを確かめる。
     * 退勤を秒まで保存し、勤務時間は秒を落として分で数えると分かるように、退勤を打つ時刻に0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_saves_time(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);

        $response = $this->stamp($user, '2026-06-01 18:00:20', AttendanceRecord::ACTION_CLOCK_OUT);
        $stampPage = $this->actingAs($user)->get('/attendance');

        $response->assertRedirect('/attendance');
        $attendanceRecord = AttendanceRecord::sole();
        $this->assertSame('18:00:20', $attendanceRecord->clock_out);
        $stampPage->assertSee('退勤済');
        $stampPage->assertSee('お疲れ様でした。');
        $this->assertSame(540, $attendanceRecord->work_minutes);
    }

    /**
     * 休憩を1回閉じた後にもう一度休憩入を打つと、breakIn() が休憩を作り、打刻画面に休憩中の状態と休憩戻のボタンが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_can_repeat(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);
        $this->stamp($user, '2026-06-01 12:30:00', AttendanceRecord::ACTION_BREAK_OUT);
        $this->stamp($user, '2026-06-01 15:00:00', AttendanceRecord::ACTION_BREAK_IN);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee('value="break_out"', false);
        $response->assertSee('休憩中');
    }

    /**
     * 出勤中に休憩入を打つと、breakIn() が戻りの空の休憩を1行作り、打刻画面に休憩中の状態が出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_creates_row(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);

        $response = $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);
        $stampPage = $this->actingAs($user)->get('/attendance');

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('breaks', 1);
        $this->assertDatabaseHas('breaks', ['break_in' => '12:00:00', 'break_out' => null]);
        $stampPage->assertSee('休憩中');
    }

    /**
     * 休憩入と休憩戻を打つと、breakOut() が計算した休憩時間が勤怠一覧のその日の行に出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_is_shown_after_stamp(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);
        $this->stamp($user, '2026-06-01 13:00:00', AttendanceRecord::ACTION_BREAK_OUT);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-01')['total_break_time'] === '01:00');
    }

    /**
     * 休憩の入りの1秒後に休憩戻を打つと、breakOut() が戻りを書くことを確かめる。
     * 入りと同じ秒の戻りを書かない分かれ目のすぐ外を確かめるように、休憩戻を打つ時刻を入りの1秒後にする。
     *
     * @return void 返す値はない
     */
    public function test_break_out_one_second_after_break_in_is_saved(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);

        $this->stamp($user, '2026-06-01 12:00:01', AttendanceRecord::ACTION_BREAK_OUT);

        $this->assertDatabaseHas('breaks', ['break_in' => '12:00:00', 'break_out' => '12:00:01']);
    }

    /**
     * 休憩の入りと同じ秒に休憩戻を打つと、breakOut() が戻りを書かずに空のままにし、打刻画面に休憩中の状態が出たままになることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_at_same_second_is_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);

        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_OUT);
        $stampPage = $this->actingAs($user)->get('/attendance');

        $this->assertDatabaseHas('breaks', ['break_in' => '12:00:00', 'break_out' => null]);
        $stampPage->assertSee('休憩中');
    }

    /**
     * 閉じた休憩と戻りのない休憩があるときに休憩戻を打つと、breakOut() が戻りのない休憩だけを閉じ、2つの休憩を足して休憩時間にすることを確かめる。
     * 片方の休憩だけを数える誤りが分かるように、2つの休憩の長さを違う長さにする。
     *
     * @return void 返す値はない
     */
    public function test_breaks_can_repeat(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);
        $this->stamp($user, '2026-06-01 12:30:00', AttendanceRecord::ACTION_BREAK_OUT);
        $this->stamp($user, '2026-06-01 15:00:00', AttendanceRecord::ACTION_BREAK_IN);

        $this->stamp($user, '2026-06-01 15:15:00', AttendanceRecord::ACTION_BREAK_OUT);

        $this->assertDatabaseCount('breaks', 2);
        $this->assertDatabaseHas('breaks', ['break_in' => '12:00:00', 'break_out' => '12:30:00']);
        $this->assertSame(45, AttendanceRecord::sole()->break_minutes);
    }

    /**
     * 休憩中に休憩戻を打つと、breakOut() が同じ休憩の行に戻りを書いて休憩時間を計算し、打刻画面に出勤中の状態と休憩入のボタンが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_closes_row(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 12:00:00', AttendanceRecord::ACTION_BREAK_IN);

        $response = $this->stamp($user, '2026-06-01 13:00:00', AttendanceRecord::ACTION_BREAK_OUT);
        $stampPage = $this->actingAs($user)->get('/attendance');

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('breaks', 1);
        $this->assertDatabaseHas('breaks', ['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $stampPage->assertSee('出勤中');
        $stampPage->assertSee('value="break_in"', false);
        $this->assertSame(60, AttendanceRecord::sole()->break_minutes);
    }

    /**
     * 同じ人と日付の承認待ちの申請があるときに勤怠詳細を開くと、pendingApplication() が申請を見つけ、勤怠の時刻と承認待ちの文言が出て、申請の時刻と修正のボタンが出ないことを確かめる。
     * 申請の時刻が出たときに見分けられるように、申請の時刻を勤怠の時刻と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_pending_record_is_read_only(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('value="09:00"', false);
        $response->assertDontSee('value="08:30"', false);
        $response->assertDontSee('type="submit">修正</button>', false);
        $response->assertSee('承認待ちのため修正はできません。');
    }

    /**
     * 同じ人と日付の申請が承認済みだけのときに修正を送ると、pendingApplication() が承認済みの申請を選ばず、申請が1つ増えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_approved_record_can_be_applied_again(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'is_approved' => true]);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 2);
    }

    /**
     * 同じ人と日付の申請がないときに、pendingApplication() が null を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_pending_application_is_null_without_applications(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create();

        $this->assertNull($attendanceRecord->pendingApplication());
    }

    /**
     * 休憩が2つある勤怠の勤怠詳細を開くと、toDetailData() が休憩を入りの早い順に並べ、最後に追加用の空の行を足して、行の名前に番号を付けて出すことを確かめる。
     * 並べ替えていなければ15時の休憩が先に出て誤りが分かるように、15時の休憩を先に作る。
     *
     * @return void 返す値はない
     */
    public function test_breaks_are_sorted_with_empty_row(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertSeeInOrder(['value="12:00"', 'value="13:00"', 'value="15:00"', 'value="15:15"'], false);
        $response->assertSeeInOrder([
            '<label class="form__header">休憩</label>',
            'name="new_break_in[0]"',
            '<label class="form__header">休憩2</label>',
            'name="new_break_in[1]"',
            '<label class="form__header">休憩3</label>',
            'name="new_break_in[2]"',
        ], false);
        $response->assertSee('name="new_break_in[2]" value=""', false);
    }

    /**
     * 修正を送ってエラーで戻ったときに勤怠詳細を開くと、toDetailData() が勤怠の出勤と備考の代わりに送った出勤と空の備考を出すことを確かめる。
     * 勤怠の値のまま出す誤りが分かるように、送る出勤と備考を勤怠の値と違う値にする。
     *
     * @return void 返す値はない
     */
    public function test_old_input_is_kept(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'comment' => '在宅勤務のため']);
        $this->actingAs($user)->from('/attendance/'.$attendanceRecord->id)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '10:00',
            'new_clock_out' => '18:00',
            'comment' => '',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertSee('id="new_clock_in" type="text" name="new_clock_in" value="10:00"', false);
        $response->assertSee('id="comment" name="comment"></textarea>', false);
    }

    /**
     * 修正を送ってエラーで戻ったときに勤怠詳細を開くと、toDetailData() が勤怠の退勤の代わりに送った退勤を出すことを確かめる。
     * 勤怠の値のまま出す誤りが分かるように、送る退勤を勤怠の退勤と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_old_clock_out_is_kept(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-02 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        $this->actingAs($user)->from('/attendance/'.$attendanceRecord->id)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '19:00',
            'comment' => '',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertSee('name="new_clock_out" value="19:00"', false);
    }

    /**
     * 送った最後の休憩の行が両方空でエラーで戻ったときに勤怠詳細を開くと、toDetailData() がその行を除き、追加用の空の行が1つだけ出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_last_blank_row_is_not_doubled(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)->from('/attendance/'.$attendanceRecord->id)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertSee('name="new_break_in[1]" value=""', false);
        $response->assertDontSee('name="new_break_in[2]"', false);
    }

    /**
     * 送った最後の休憩の行に値があってエラーで戻ったときに勤怠詳細を開くと、toDetailData() がその行を除かずに出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_last_filled_row_is_kept(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)->from('/attendance/'.$attendanceRecord->id)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00', '15:00'],
            'new_break_out' => ['13:00', '15:15'],
            'comment' => '',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertSee('name="new_break_in[1]" value="15:00"', false);
        $response->assertSee('name="new_break_out[1]" value="15:15"', false);
    }

    /**
     * 休憩のない勤怠で、toDetailData() が休憩を空の配列で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_detail_data_without_breaks(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create();

        $this->assertSame([], $attendanceRecord->toDetailData()['breaks']);
    }

    /**
     * 休憩の入りを配列でない文字で送ってエラーで戻ったときに勤怠詳細を開くと、toDetailData() がその値を除き、休憩の欄を空の行で出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_string_break_in_is_ignored_on_back(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)->from('/attendance/'.$attendanceRecord->id)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => 'abc',
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('name="new_break_in[0]" value=""', false);
    }

    /**
     * 休憩の戻りだけを配列でない文字で送ってエラーで戻ったときに勤怠詳細を開くと、toDetailData() が戻りだけを除き、送った入りを残して出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_string_break_out_is_ignored_on_back(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)->from('/attendance/'.$attendanceRecord->id)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => 'abc',
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('name="new_break_in[0]" value="12:00"', false);
        $response->assertSee('name="new_break_out[0]" value=""', false);
    }

    /**
     * 暦にない日付の URL を開くと、parseDateParameter() が別の日に読み替えずに null を返し、見つからないエラーになることを確かめる。
     * 日付を読み替えると次の月の初めの日になる誤りが分かるように、開く日付を2月30日にする。
     *
     * @return void 返す値はない
     */
    public function test_impossible_date_returns_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/date/2026-02-30');

        $response->assertNotFound();
    }

    /**
     * 日付として読めない文字の URL を開くと、parseDateParameter() が null を返し、見つからないエラーになることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unreadable_date_returns_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/date/abc');

        $response->assertNotFound();
    }

    /**
     * 日付を指定せずに管理者の勤怠一覧を開くと、parseDateQuery() が今日を返し、今日と前日と翌日の日付を渡すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_today_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertSee('2026/06/01');
        $response->assertViewHas('previousDay', '2026-05-31');
        $response->assertViewHas('nextDay', '2026-06-02');
    }

    /**
     * 日付を指定せずに勤怠一覧を開くと、parseDateQuery() が今日を返し、今月と前月と翌月を渡すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_current_month_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertSee('2026/06');
        $response->assertViewHas('previousMonth', '2026-05');
        $response->assertViewHas('nextMonth', '2026-07');
    }

    /**
     * 管理者の勤怠一覧の前日へのリンクを開くと、parseDateQuery() が年月日の日付を読み、前日の勤怠を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_previous_day_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31', 'clock_in' => '08:15:00', 'clock_out' => '17:15:00']);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
        $firstResponse = $this->actingAs($admin)->get('/admin/attendance/list');

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-05-31']));

        $response->assertSee('2026/05/31');
        $response->assertSee('08:15');
        $firstResponse->assertSee('href="?date=2026-05-31">前日</a>', false);
    }

    /**
     * 管理者の勤怠一覧の翌日へのリンクを開くと、parseDateQuery() が年月日の日付を読み、翌日の勤怠を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_next_day_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02', 'clock_in' => '08:15:00', 'clock_out' => '17:15:00']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $firstResponse = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-06-01']));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-06-02']));

        $response->assertSee('2026/06/02');
        $response->assertSee('08:15');
        $firstResponse->assertSee('href="?date=2026-06-02">翌日</a>', false);
    }

    /**
     * 時刻の付いた日付を指定して管理者の勤怠一覧を開くと、parseDateQuery() が日付だけを読み、その日の勤怠を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_date_time_uses_date_only(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '08:15:00', 'clock_out' => '17:15:00']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => '2026-06-01 12:30:00']));

        $response->assertSee('2026/06/01');
        $response->assertSee('08:15');
    }

    /**
     * 勤怠一覧で前月のリンクを開くと、parseDateQuery() が送り先の月を読み、前月の勤怠だけが出ることを確かめる。
     * Blade のリンクの送り先が誤っていれば分かるように、最初の画面に出た前月のリンクの送り先を開く。
     * 今月の勤怠が出る誤りが分かるように、開く日の月にも出勤の時刻の違う勤怠を作る。
     *
     * @return void 返す値はない
     */
    public function test_previous_month_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-10', 'clock_in' => '08:15:00']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-10', 'clock_in' => '07:45:00']);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        $firstResponse = $this->actingAs($user)->get('/attendance/list');

        $response = $this->actingAs($user)->get('/attendance/list?'.http_build_query(['date' => '2026-05']));

        $response->assertSee('2026/05');
        $response->assertSee('05/10');
        $response->assertSee('08:15');
        $response->assertDontSee('07:45');
        $firstResponse->assertSee('href="?date=2026-05">前月</a>', false);
    }

    /**
     * 勤怠一覧で翌月のリンクを開くと、parseDateQuery() が送り先の月を読み、翌月の勤怠だけが出ることを確かめる。
     * Blade のリンクの送り先が誤っていれば分かるように、最初の画面に出た翌月のリンクの送り先を開く。
     * 元の月の勤怠が出る誤りが分かるように、元の月にも出勤の時刻の違う勤怠を作る。
     *
     * @return void 返す値はない
     */
    public function test_next_month_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-07-10', 'clock_in' => '08:15:00']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-10', 'clock_in' => '07:45:00']);
        $this->travelTo(Carbon::parse('2026-07-15 10:00:00'));
        $firstResponse = $this->actingAs($user)->get('/attendance/list?'.http_build_query(['date' => '2026-06']));

        $response = $this->actingAs($user)->get('/attendance/list?'.http_build_query(['date' => '2026-07']));

        $response->assertSee('2026/07');
        $response->assertSee('07/10');
        $response->assertSee('08:15');
        $response->assertDontSee('07:45');
        $firstResponse->assertSee('href="?date=2026-07">翌月</a>', false);
    }

    /**
     * スタッフ別勤怠一覧で前月のリンクを開くと、parseDateQuery() が送り先の月を読み、前月の勤怠だけと前月の CSV 出力の月が出ることを確かめる。
     * Blade のリンクの送り先が誤っていれば分かるように、最初の画面に出た前月のリンクの送り先を開く。
     * 今月の勤怠が出る誤りが分かるように、開く日の月にも出勤の時刻の違う勤怠を作る。
     *
     * @return void 返す値はない
     */
    public function test_previous_month_is_shown_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-10', 'clock_in' => '08:15:00']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-10', 'clock_in' => '07:45:00']);
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        $firstResponse = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'?'.http_build_query(['date' => '2026-05']));

        $response->assertSee('2026/05');
        $response->assertSee('05/10');
        $response->assertSee('08:15');
        $response->assertDontSee('07:45');
        $firstResponse->assertSee('href="?date=2026-05">前月</a>', false);
        $response->assertSee('name="year_month" value="2026-05"', false);
    }

    /**
     * スタッフ別勤怠一覧で翌月のリンクを開くと、parseDateQuery() が送り先の月を読み、翌月の勤怠だけが出ることを確かめる。
     * Blade のリンクの送り先が誤っていれば分かるように、最初の画面に出た翌月のリンクの送り先を開く。
     * 元の月の勤怠が出る誤りが分かるように、元の月にも出勤の時刻の違う勤怠を作る。
     *
     * @return void 返す値はない
     */
    public function test_next_month_is_shown_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-07-10', 'clock_in' => '08:15:00']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-10', 'clock_in' => '07:45:00']);
        $this->travelTo(Carbon::parse('2026-07-15 10:00:00'));
        $firstResponse = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'?'.http_build_query(['date' => '2026-06']));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'?'.http_build_query(['date' => '2026-07']));

        $response->assertSee('2026/07');
        $response->assertSee('07/10');
        $response->assertSee('08:15');
        $response->assertDontSee('07:45');
        $firstResponse->assertSee('href="?date=2026-07">翌月</a>', false);
    }

    /**
     * 管理者の勤怠一覧の ?date= に読めない日付を送ると、parseDateQuery() が今日の日付を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_invalid_date_shows_today(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => 'abc']));

        $response->assertOk();
        $response->assertSee('2026/06/01');
    }

    /**
     * 管理者の勤怠一覧の ?date= に文字でない配列を送ると、parseDateQuery() が今日の日付を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_array_date_shows_today(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list?'.http_build_query(['date' => ['x']]));

        $response->assertOk();
        $response->assertSee('2026/06/01');
    }

    /**
     * 退勤がない日は、csvRows() がその日の行の合計を空にすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_without_clock_out(): void
    {
        $user = User::factory()->create(['name' => '山田太郎', 'admin_status' => false]);
        $this->createUserRecord($user, '09:00:00', null, []);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertNull($rows[0][6]);
        $this->assertSame('09:00', $rows[0][3]);
        $this->assertNull($rows[0][4]);
        $this->assertNull($rows[0][5]);
    }

    /**
     * 休憩と退勤がある日は、csvRows() がその日の行の休憩と合計を時の先頭に0を付けない形にすることを確かめる。
     * 先頭の0を消さずに出す誤りが分かるように、休憩と合計を時が1桁の時間にする。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_format_break_and_total(): void
    {
        $user = User::factory()->create(['name' => '山田太郎', 'admin_status' => false]);
        $this->createUserRecord($user, '09:00:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertSame('1:00', $rows[0][5]);
        $this->assertSame('8:00', $rows[0][6]);
        $this->assertSame('06/01(月)', $rows[0][2]);
        $this->assertSame('09:00', $rows[0][3]);
        $this->assertSame('18:00', $rows[0][4]);
    }

    /**
     * 休憩がない日は、csvRows() がその日の行の休憩を空にすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_without_break(): void
    {
        $user = User::factory()->create(['name' => '山田太郎', 'admin_status' => false]);
        $this->createUserRecord($user, '09:00:00', '18:00:00', []);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertNull($rows[0][5]);
        $this->assertSame('9:00', $rows[0][6]);
    }

    /**
     * 勤怠がない日も含めて、csvRows() が全部の行の先頭に渡したユーザーの ID と名前を入れることを確かめる。
     * 勤怠がない日の行で ID と名前を抜かす誤りが分かるように、その月に勤怠がない一般ユーザーを渡す。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_start_with_user_id_and_name(): void
    {
        $user = User::factory()->create(['name' => '山田太郎', 'admin_status' => false]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[0] === $user->id && $row[1] === '山田太郎'));
        $this->assertSame('06/01(月)', $rows[0][2]);
        $this->assertSame('06/30(火)', $rows[29][2]);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => array_slice($row, 3) === [null, null, null, null]));
    }

    /**
     * 勤怠がない日に管理者が直接修正を送ると、createFromAdminEdit() がその人のその日の勤怠と休憩を作って計算することを確かめる。
     * 今日と今日より後の日の勤怠詳細は開けないため、修正を送る日を今日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_creates_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->post('/admin/attendance/staff/'.$user->id.'/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $attendanceRecord = AttendanceRecord::sole();
        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertSame($user->id, $attendanceRecord->user_id);
        $this->assertSame('2026-06-02', $attendanceRecord->date);
        $this->assertSame(480, $attendanceRecord->work_minutes);
        $this->assertDatabaseCount('breaks', 1);
    }

    /**
     * 休憩がない勤怠で、recalculate() が休憩時間をないものとして勤務時間と残業時間を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_without_breaks(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', []);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(0, $attendanceRecord->break_minutes);
        $this->assertSame(540, $attendanceRecord->work_minutes);
        $this->assertSame(60, $attendanceRecord->overtime_minutes);
    }

    /**
     * 勤務時間が所定の時間ちょうどのときに、recalculate() が残業時間を出さず、遅刻、早退、長時間労働のフラグを立てないことを確かめる。
     * 所定の時間を超えた分を残業にする境目が分かるように、勤務時間を所定の8時間ちょうどにする。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_normal_day(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(0, $attendanceRecord->overtime_minutes);
        $this->assertSame(480, $attendanceRecord->work_minutes);
        $this->assertSame(60, $attendanceRecord->break_minutes);
        $this->assertFalse($attendanceRecord->is_late_arrival);
        $this->assertFalse($attendanceRecord->is_early_departure);
        $this->assertFalse($attendanceRecord->is_long_work);
    }

    /**
     * 休憩が複数あるときに、recalculate() が全部の休憩の時間を足すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_with_multiple_breaks(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [
            ['break_in' => '12:00:00', 'break_out' => '13:00:00'],
            ['break_in' => '15:00:00', 'break_out' => '15:15:00'],
        ]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(75, $attendanceRecord->break_minutes);
        $this->assertSame(465, $attendanceRecord->work_minutes);
    }

    /**
     * 戻りのない休憩だけがあるときに、recalculate() がその休憩を休憩時間に入れないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_ignores_open_break(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', null, [['break_in' => '12:00:00', 'break_out' => null]]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(0, $attendanceRecord->break_minutes);
        $this->assertNull($attendanceRecord->work_minutes);
    }

    /**
     * 退勤がないときに、recalculate() が勤務時間と残業時間を空にし、早退と長時間労働のフラグを下ろすことを確かめる。
     * 前の値を残す誤りが分かるように、勤務時間、残業時間、早退、長時間労働に前もって空でない値と true を入れておく。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_without_clock_out(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', null, [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->forceFill(['work_minutes' => 601, 'overtime_minutes' => 121, 'is_early_departure' => true, 'is_long_work' => true])->save();

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertNull($attendanceRecord->work_minutes);
        $this->assertNull($attendanceRecord->overtime_minutes);
        $this->assertFalse($attendanceRecord->is_early_departure);
        $this->assertFalse($attendanceRecord->is_long_work);
        $this->assertSame(60, $attendanceRecord->break_minutes);
        $this->assertFalse($attendanceRecord->is_late_arrival);
    }

    /**
     * 出勤の時と分が始業と同じで秒だけがあるときに、recalculate() が遅刻にしないことを確かめる。
     * 秒まで比べて遅刻にする誤りが分かるように、出勤を始業の分の最後の秒にする。
     * 遅刻のフラグを書き換えない誤りが分かるように、遅刻のフラグを前もって true にしておく。
     *
     * @return void 返す値はない
     */
    public function test_not_late_arrival_at_nine_with_seconds(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:59', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->forceFill(['is_late_arrival' => true])->save();

        $attendanceRecord->recalculate();

        $this->assertFalse($attendanceRecord->fresh()->is_late_arrival);
    }

    /**
     * 出勤が始業の次の分のときに、recalculate() が遅刻にすることを確かめる。
     * 遅刻の境目が分かるように、出勤を始業のちょうど1分後にする。
     *
     * @return void 返す値はない
     */
    public function test_late_arrival_at_nine_one(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:01:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $this->assertTrue($attendanceRecord->fresh()->is_late_arrival);
    }

    /**
     * 退勤が終業ちょうどのときに、recalculate() が早退にしないことを確かめる。
     * 早退の境目が分かるように、退勤を終業ちょうどにする。
     * 早退のフラグを書き換えない誤りが分かるように、早退のフラグを前もって true にしておく。
     *
     * @return void 返す値はない
     */
    public function test_not_early_departure_at_eighteen(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->forceFill(['is_early_departure' => true])->save();

        $attendanceRecord->recalculate();

        $this->assertFalse($attendanceRecord->fresh()->is_early_departure);
    }

    /**
     * 退勤が終業より前の分のときに、recalculate() が早退にすることを確かめる。
     * 早退の境目が分かるように、退勤を終業の1秒前にする。
     *
     * @return void 返す値はない
     */
    public function test_early_departure_before_eighteen(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '17:59:59', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $this->assertTrue($attendanceRecord->fresh()->is_early_departure);
    }

    /**
     * 勤務時間が所定の時間を超えたときに、recalculate() が超えた分を残業時間にすることを確かめる。
     * 残業の境目が分かるように、勤務時間を所定の8時間より1分長くする。
     *
     * @return void 返す値はない
     */
    public function test_overtime_above_eight_hours(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:01:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(1, $attendanceRecord->overtime_minutes);
        $this->assertSame(481, $attendanceRecord->work_minutes);
    }

    /**
     * 勤務時間が長時間労働の境目ちょうどのときに、recalculate() が長時間労働にしないことを確かめる。
     * 長時間労働の境目が分かるように、勤務時間を境目の10時間ちょうどにする。
     * 長時間労働のフラグを書き換えない誤りが分かるように、長時間労働のフラグを前もって true にしておく。
     *
     * @return void 返す値はない
     */
    public function test_not_long_work_at_ten_hours(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('08:00:00', '19:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->forceFill(['is_long_work' => true])->save();

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertFalse($attendanceRecord->is_long_work);
        $this->assertSame(600, $attendanceRecord->work_minutes);
    }

    /**
     * 勤務時間が長時間労働の境目を超えたときに、recalculate() が長時間労働にすることを確かめる。
     * 長時間労働の境目が分かるように、勤務時間を境目の10時間より1分長くする。
     *
     * @return void 返す値はない
     */
    public function test_long_work_above_ten_hours(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('08:00:00', '19:01:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertTrue($attendanceRecord->is_long_work);
        $this->assertSame(601, $attendanceRecord->work_minutes);
        $this->assertSame(121, $attendanceRecord->overtime_minutes);
    }

    /**
     * 計算した後に出勤を直して計算し直すと、recalculate() が前の遅刻のフラグを書き換えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_overwrites_old_values(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:30:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->recalculate();
        $this->assertTrue($attendanceRecord->fresh()->is_late_arrival);
        $attendanceRecord->clock_in = '09:00:00';

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertFalse($attendanceRecord->is_late_arrival);
        $this->assertSame(480, $attendanceRecord->work_minutes);
    }

    /**
     * 計算した後に同じインスタンスの勤怠に休憩を足すと、recalculate() が足した休憩も休憩時間に入れることを確かめる。
     * 前に読み込んだ休憩を使い回す誤りが分かるように、勤怠を読み直さずに同じインスタンスで計算し直す。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_reads_new_breaks(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->recalculate();
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(75, $attendanceRecord->break_minutes);
        $this->assertSame(465, $attendanceRecord->work_minutes);
    }

    /**
     * 出勤が始業より遅く退勤が終業より早いときに、recalculate() が遅刻と早退のフラグを両方立てることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_late_arrival_and_early_departure_together(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:30:00', '17:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertTrue($attendanceRecord->is_late_arrival);
        $this->assertTrue($attendanceRecord->is_early_departure);
    }

    /**
     * 戻りのある休憩と戻りのない休憩があるときに、recalculate() が戻りのある休憩だけを休憩時間に入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_closed_and_open_breaks_together(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', null, [
            ['break_in' => '12:00:00', 'break_out' => '13:00:00'],
            ['break_in' => '15:00:00', 'break_out' => null],
        ]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(60, $attendanceRecord->break_minutes);
        $this->assertNull($attendanceRecord->work_minutes);
    }

    /**
     * 他の人の同じ日の申請があっても、sameDayApplications() が同じ人と日付の申請だけを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_record_finds_same_day_applications(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        Application::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);

        $this->assertSame([$application->id], $attendanceRecord->sameDayApplications()->pluck('id')->all());
    }

    /**
     * 同じ人の他の日の申請があっても、sameDayApplications() が同じ人と日付の申請だけを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_same_day_applications_ignore_other_days(): void
    {
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);

        $this->assertSame([$application->id], $attendanceRecord->sameDayApplications()->pluck('id')->all());
    }

    /**
     * 勤怠詳細から既存の休憩の行も追加用の行も空のまま申請すると、toBreakRows() が空の行を除き、申請の休憩を作らないことを確かめる。
     * 消した休憩の行を休憩にする誤りが分かるように、休憩のある勤怠で既存の休憩の行を空にして送る。
     *
     * @return void 返す値はない
     */
    public function test_blank_breaks_are_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id]);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['', ''],
            'new_break_out' => ['', ''],
            'comment' => '休憩を取らなかったため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseCount('proposal_breaks', 0);
    }

    /**
     * 勤怠がない日の勤怠詳細から空の休憩の行を含めて申請すると、toBreakRows() が空の行だけを除くことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_blank_break_row_is_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertRedirect('/attendance/date/2026-06-02');
        $this->assertDatabaseCount('proposal_breaks', 1);
        $this->assertDatabaseCount('applications', 1);
    }

    /**
     * rewrite() が勤怠の備考を渡した備考に書き換えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_comment_is_updated(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create(['comment' => null]);

        $attendanceRecord->rewrite('09:00', '18:00', '在宅勤務のため', []);

        $this->assertSame('在宅勤務のため', $attendanceRecord->fresh()->comment);
    }

    /**
     * 送った退勤の時と分が今の出勤と同じでも、rewrite() が退勤を今の退勤とだけ比べて送った退勤を書くことを確かめる。
     * 退勤を今の出勤とも比べて出勤の秒を残す誤りが分かるように、送る退勤を今の出勤と時と分が同じ時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_is_not_matched_with_old_clock_in(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create(['clock_in' => '09:00:30', 'clock_out' => '18:00:40']);

        $attendanceRecord->rewrite('08:00', '09:00', '打刻の時刻を誤ったため', []);

        $this->assertSame('09:00:00', $attendanceRecord->fresh()->clock_out);
    }

    /**
     * replaceBreaks() が前の休憩を消して渡した休憩の行に置き換え、休憩時間を計算し直すことを確かめる。
     * 前の休憩が残る誤りが分かるように、渡す休憩を前の休憩と時刻の違う行にする。
     *
     * @return void 返す値はない
     */
    public function test_breaks_are_replaced_with_new_values(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create();
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $attendanceRecord->replaceBreaks([
            ['break_in' => '12:30', 'break_out' => '13:30'],
            ['break_in' => '15:00', 'break_out' => '15:15'],
        ]);

        $this->assertSame(
            [['12:30:00', '13:30:00'], ['15:00:00', '15:15:00']],
            $attendanceRecord->breaks()->orderBy('break_in')->get()->map(fn (AttendanceBreak $attendanceBreak): array => [$attendanceBreak->break_in, $attendanceBreak->break_out])->all(),
        );
        $this->assertSame(75, $attendanceRecord->fresh()->break_minutes);
    }

    /**
     * 送った休憩の入りの時と分が消す前の戻りと同じでも、replaceBreaks() が入りを消す前の入りとだけ比べて送った入りを書くことを確かめる。
     * 入りを消す前の戻りとも比べて戻りの秒を残す誤りが分かるように、送る入りを消す前の戻りと時と分が同じ時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_break_in_is_not_matched_with_old_break_out(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create();
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:20', 'break_out' => '13:00:40']);

        $attendanceRecord->replaceBreaks([['break_in' => '13:00', 'break_out' => '14:00']]);

        $attendanceBreak = $attendanceRecord->breaks()->sole();
        $this->assertSame('13:00:00', $attendanceBreak->break_in);
        $this->assertSame('14:00:00', $attendanceBreak->break_out);
    }

    /**
     * 退勤が出勤と同じ分のときに、totalTime() が空ではなく時と分の文字を返すことを確かめる。
     * 勤務時間が0分のときに空を返す誤りが分かるように、出勤と退勤を同じ分にする。
     *
     * @return void 返す値はない
     */
    public function test_total_time_of_zero_is_zero_text(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '09:00:30', []);
        $attendanceRecord->recalculate();

        $this->assertSame('00:00', $attendanceRecord->fresh()->total_time);
    }

    /**
     * 退勤がなく勤務時間が空のときに、totalTime() が空を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_total_time_is_null_when_empty(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', null, []);
        $attendanceRecord->recalculate();

        $this->assertNull($attendanceRecord->fresh()->total_time);
    }

    /**
     * 休憩をせずに退勤した日に勤怠一覧を開くと、totalBreakTime() が休憩の欄を空にし、休憩の欄に時間が出ないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_no_break_shows_empty_column(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->stamp($user, '2026-06-01 09:00:00', AttendanceRecord::ACTION_CLOCK_IN);
        $this->stamp($user, '2026-06-01 18:00:00', AttendanceRecord::ACTION_CLOCK_OUT);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn (array $rows): bool => collect($rows)->firstWhere('full_date', '2026-06-01')['total_break_time'] === null);
        $response->assertDontSee('>0:00<', false);
    }

    /**
     * 休憩があるときに、totalBreakTime() が休憩時間を時と分の文字で返すことを確かめる。
     * 時の先頭に0を付けない誤りが分かるように、休憩時間を時が1桁の1時間にする。
     *
     * @return void 返す値はない
     */
    public function test_total_break_time(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->recalculate();

        $this->assertSame('01:00', $attendanceRecord->fresh()->total_break_time);
    }

    /**
     * 名前が等号で始まるときに、escapeFormula() が CSV の名前の先頭にタブを付けることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_escape_name_starting_with_equals(): void
    {
        $user = User::factory()->create(['name' => '=1+1', 'admin_status' => false]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[1] === "\t=1+1"));
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[0] === $user->id));
    }

    /**
     * 名前がプラス記号で始まるときに、escapeFormula() が CSV の名前の先頭にタブを付けることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_escape_name_starting_with_plus(): void
    {
        $user = User::factory()->create(['name' => '+1+1', 'admin_status' => false]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[1] === "\t+1+1"));
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[0] === $user->id));
    }

    /**
     * 名前がマイナス記号で始まるときに、escapeFormula() が CSV の名前の先頭にタブを付けることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_escape_name_starting_with_minus(): void
    {
        $user = User::factory()->create(['name' => '-1+1', 'admin_status' => false]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[1] === "\t-1+1"));
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[0] === $user->id));
    }

    /**
     * 名前がアットマークで始まるときに、escapeFormula() が CSV の名前の先頭にタブを付けることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_escape_name_starting_with_at_sign(): void
    {
        $user = User::factory()->create(['name' => '@SUM(1+1)', 'admin_status' => false]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[1] === "\t@SUM(1+1)"));
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[0] === $user->id));
    }

    /**
     * 名前の途中に等号があるときに、escapeFormula() が CSV の名前にタブを付けないことを確かめる。
     * 名前の全体から等号を探す誤りが分かるように、等号を名前の1文字目ではなく途中に入れる。
     *
     * @return void 返す値はない
     */
    public function test_csv_rows_keep_name_with_equals_inside(): void
    {
        $user = User::factory()->create(['name' => '山田=太郎', 'admin_status' => false]);

        $rows = AttendanceRecord::csvRows($user, Carbon::parse('2026-06-01'));

        $this->assertCount(30, $rows);
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[1] === '山田=太郎'));
        $this->assertTrue(collect($rows)->every(fn (array $row): bool => $row[0] === $user->id));
    }

    /**
     * 出勤と退勤に秒があるときに、toMinutes() が秒を切り捨てて勤務時間を出すことを確かめる。
     * 秒を切り捨てずに計算する誤りが分かるように、出勤と退勤に0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_truncates_clock_seconds(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:30', '18:00:10', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);

        $attendanceRecord->recalculate();

        $this->assertSame(480, $attendanceRecord->fresh()->work_minutes);
    }

    /**
     * 休憩の入りと戻りに秒があるときに、toMinutes() が秒を切り捨てて休憩時間を出すことを確かめる。
     * 秒まで引いて休憩時間を1分短くする誤りが分かるように、休憩の入りの秒を戻りの秒より大きくする。
     *
     * @return void 返す値はない
     */
    public function test_recalculate_truncates_break_seconds(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [['break_in' => '12:00:40', 'break_out' => '13:00:10']]);

        $attendanceRecord->recalculate();

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(60, $attendanceRecord->break_minutes);
        $this->assertSame(480, $attendanceRecord->work_minutes);
    }

    /**
     * 時と分を変えずに出勤と退勤を送ると、keepSeconds() が今の時刻の秒を残すことを確かめる。
     * 秒を消す誤りが分かるように、今の出勤と退勤に0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_unchanged_seconds_are_kept(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create(['clock_in' => '09:00:30', 'clock_out' => '18:00:30']);

        $attendanceRecord->rewrite('09:00', '18:00', '在宅勤務のため', []);

        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame('09:00:30', $attendanceRecord->clock_in);
        $this->assertSame('18:00:30', $attendanceRecord->clock_out);
    }

    /**
     * 時と分を変えて出勤を送ると、keepSeconds() が送った時刻を書くことを確かめる。
     * 今の秒を残す誤りが分かるように、今の出勤に0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_changed_time_is_written(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create(['clock_in' => '09:00:30']);

        $attendanceRecord->rewrite('09:30', '18:00', '打刻の時刻を誤ったため', []);

        $this->assertSame('09:30:00', $attendanceRecord->fresh()->clock_in);
    }

    /**
     * 時と分を変えずに休憩を送ると、keepSeconds() が消す前の休憩の秒を残すことを確かめる。
     * 秒を消す誤りが分かるように、今の休憩の入りと戻りに0でない秒を付ける。
     *
     * @return void 返す値はない
     */
    public function test_unchanged_break_seconds_are_kept(): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create();
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:20', 'break_out' => '13:00:40']);

        $attendanceRecord->replaceBreaks([['break_in' => '12:00', 'break_out' => '13:00']]);

        $attendanceBreak = $attendanceRecord->breaks()->sole();
        $this->assertSame('12:00:20', $attendanceBreak->break_in);
        $this->assertSame('13:00:40', $attendanceBreak->break_out);
    }

    /**
     * 勤務時間がちょうどの時間のときに、toHourMinuteText() が時の先頭を0で埋めた時と分の文字を返すことを確かめる。
     * 時の先頭に0を付けない誤りが分かるように、勤務時間を時が1桁の8時間にする。
     *
     * @return void 返す値はない
     */
    public function test_total_time_is_hour_and_minute_text(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [['break_in' => '12:00:00', 'break_out' => '13:00:00']]);
        $attendanceRecord->recalculate();

        $this->assertSame('08:00', $attendanceRecord->fresh()->total_time);
    }

    /**
     * 勤務時間に端数の分があるときに、toHourMinuteText() が分も文字に入れることを確かめる。
     * 分を落とす誤りが分かるように、勤務時間を分が0でない7時間45分にする。
     *
     * @return void 返す値はない
     */
    public function test_total_time_keeps_minutes(): void
    {
        $attendanceRecord = $this->createAttendanceRecord('09:00:00', '18:00:00', [
            ['break_in' => '12:00:00', 'break_out' => '13:00:00'],
            ['break_in' => '15:00:00', 'break_out' => '15:15:00'],
        ]);
        $attendanceRecord->recalculate();

        $this->assertSame('07:45', $attendanceRecord->fresh()->total_time);
    }

    /**
     * recalculate() のテストに使う勤怠を渡した出勤、退勤、休憩で作る。
     * 計算することを各テストの操作として確かめるため、recalculate() はここでは呼ばない。
     *
     * @param  string  $clockIn  出勤（例：09:00:00）
     * @param  string|null  $clockOut  退勤（退勤がないときは null）
     * @param  array<int, array{break_in: string, break_out: string|null}>  $breaks  作る休憩の行（戻りがないときは break_out を null にする）
     * @return AttendanceRecord 作った勤怠
     */
    private function createAttendanceRecord(string $clockIn, ?string $clockOut, array $breaks): AttendanceRecord
    {
        $attendanceRecord = AttendanceRecord::factory()->create([
            'date' => '2026-06-01',
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
        ]);
        AttendanceBreak::factory()->forEachSequence(...$breaks)->create(['attendance_record_id' => $attendanceRecord->id]);

        return $attendanceRecord;
    }

    /**
     * csvRows() のテストに使う勤怠を渡したユーザー、出勤、退勤、休憩で作り、recalculate() で計算する。
     *
     * @param  User  $user  勤怠の持ち主の一般ユーザー
     * @param  string  $clockIn  出勤（例：09:00:00）
     * @param  string|null  $clockOut  退勤（退勤がないときは null）
     * @param  array<int, array{break_in: string, break_out: string}>  $breaks  作る休憩の行
     * @return void 返す値はない
     */
    private function createUserRecord(User $user, string $clockIn, ?string $clockOut, array $breaks): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
        ]);
        AttendanceBreak::factory()->forEachSequence(...$breaks)->create(['attendance_record_id' => $attendanceRecord->id]);
        $attendanceRecord->recalculate();
    }

    /**
     * 今の日時を渡した日時に固定し、渡した一般ユーザーとして POST /attendance に打刻の種類を送る。
     *
     * @param  User  $user  打刻する一般ユーザー
     * @param  string  $time  打刻する日時（例：2026-06-01 09:00:00）
     * @param  string  $action  打刻の種類（AttendanceRecord の ACTION_ の定数）
     * @return TestResponse 打刻を送った応答
     */
    private function stamp(User $user, string $time, string $action): TestResponse
    {
        $this->travelTo(Carbon::parse($time));

        return $this->actingAs($user)->post('/attendance', ['action' => $action]);
    }
}
