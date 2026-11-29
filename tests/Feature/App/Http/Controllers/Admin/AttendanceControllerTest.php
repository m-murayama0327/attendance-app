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
     * その日に管理者の勤怠があるなら、管理者の名前の行が 09:00 と 18:00 で出ることを確かめる。
     * 管理者の 2026-06-01 の勤怠（09:00〜18:00）があるときに、管理者が同じ日に GET /admin/attendance/list を送り、index() が管理者も一覧に入れて、200 で名前の行に 09:00 と 18:00 が出るかを見る。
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
     * その日に一般ユーザーの勤怠があるなら、その人の名前、「09:00」「18:00」「1:00」、/attendance/{id} のリンクが出ることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠（09:00〜18:00、休憩 12:00〜13:00）があるときに、管理者が同じ日に GET /admin/attendance/list を送り、index() がその日の勤怠を探して、200 でその人の名前、中身がちょうど「09:00」「18:00」「1:00」の欄、/attendance/{id} のリンクが出て、total_time 08:00 が渡り、見出し「2026年06月01日の勤怠」と表の見出し「名前」「出勤」「退勤」「休憩」「合計」「詳細」がこの順に出て、行の合計が「8:00」で、リンクの文字が「詳細」かを見る。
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
     * 一般ユーザー B に他の日の勤怠だけがあっても、表示する日 2026-06-01 の一般ユーザー A の 09:00 と 18:00 が出て、B の 07:15 と 16:45 が出ないことを確かめる。
     * A の 2026-06-01（09:00〜18:00）と B の 2026-05-29（07:15〜16:45）の勤怠だけがあるときに、管理者が 2026-06-01 に GET /admin/attendance/list を送り、index() がその日の勤怠だけを探して、200 で admin.admin-attendance-list が返り、A の 09:00 と 18:00 が出て、B の 07:15 と 16:45 が出ないかを見る。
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
        $response->assertViewIs('admin.admin-attendance-list');
        $response->assertSeeInOrder(['山田 太郎', '09:00', '18:00']);
        $response->assertDontSee('07:15');
        $response->assertDontSee('16:45');
    }

    /**
     * id がいない id（999）なら、404 が返ることを確かめる。
     * 管理者が GET /admin/attendance/staff/999 を送り、staff() が一般ユーザーの中から findOrFail() で探して、404 が返るかを見る。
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
     * 管理者が出力した CSV の見出しの次に勤怠の行が書かれることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠（09:00〜18:00、休憩 12:00〜13:00）があるときに、管理者が POST /export で user_id にその人の id、year_month に 2026-06 を送り、export() が AttendanceRecord.php の csvRows() が返した行を見出しの行の後に1行ずつ CSV に書いて、200 で見出しの次の行が「その人の id,山田太郎,06/01(月),09:00,18:00,1:00,8:00」かを見る。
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
     * 管理者が一般ユーザーの1か月分の勤怠を CSV でダウンロードできることを確かめる。
     * 管理者が POST /export で user_id に一般ユーザーの id、year_month に 2026-06 を送り、export() が送った一般ユーザーと月の勤怠を BOM 付きの UTF-8 の CSV にしてダウンロードさせ、200 で、ファイル名が attendance_{id}_2026-06.csv、Content-Type が text/csv; charset=UTF-8、中身の先頭が BOM（EF BB BF）、1行目が ID,名前,日付,出勤,退勤,休憩,合計 になり、見出しの次の行が 06/01 の行で、見出しの後に 2026-06 の30日分の行があるかを見る。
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
     * CSV の出力で、user_id の一般ユーザーがいないと、ページがないと返すことを確かめる。
     * 管理者が POST /export で user_id に 999、year_month に 2026-06 を送り、export() が一般ユーザーの中から user_id で探して、見つからないので 404 が返るかを見る。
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
     * CSV の出力で、user_id が管理者の id だと、ページがないと返すことを確かめる。
     * 管理者が POST /export で user_id に管理者の id、year_month に 2026-06 を送り、export() が一般ユーザーだけを探して（User::general()）、管理者の id も見つからない id として 404 が返るかを見る。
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
     * CSV の出力で、user_id が数字でないと、ページがないと返すことを確かめる。
     * 管理者が POST /export で user_id に一般ユーザーの id の後ろに abc を付けた値、year_month に 2026-06 を送り、export() が数字だけでできていない user_id を止めて（ctype_digit()）、404 が返るかを見る。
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
     * CSV の出力で、year_month が年月として読めないと、ページがないと返すことを確かめる。
     * 管理者が POST /export で user_id に一般ユーザーの id、year_month に abc を送り、export() が年月として読めない year_month の InvalidFormatException を受けて、404 が返るかを見る。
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
     * CSV の出力で、year_month がない月だと、ページがないと返すことを確かめる。
     * 管理者が POST /export で user_id に一般ユーザーの id、year_month に 2026-13 を送り、export() が読んだ月を年月の形に戻した値（2027-01）と送った値を比べて、違うので 404 が返るかを見る。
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
     * CSV の出力で、year_month が配列だと、ページがないと返すことを確かめる。
     * 管理者が POST /export で user_id に一般ユーザーの id、year_month に配列を送り、export() が文字でない year_month を止めて（is_string()）、404 が返るかを見る。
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
     * 送った一般ユーザーの CSV に他の一般ユーザーの勤怠が出ないことを確かめる。
     * 一般ユーザー B の 2026-06-01 の勤怠（07:15〜16:45）だけがあるときに、管理者が POST /export で user_id に A の id、year_month に 2026-06 を送り、export() が送った user_id の人を csvRows() に渡して、200 で CSV に 07:15 と 16:45 が出ず、06/01 の行の時刻が空かを見る。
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
     * 送った月の CSV に同じ人の他の月の勤怠が出ないことを確かめる。
     * 一般ユーザーの 2026-05-29 の勤怠（07:15〜16:45）だけがあるときに、管理者が POST /export で user_id にその人の id、year_month に 2026-06 を送り、export() が送った year_month の月を csvRows() に渡して、200 で CSV に 06/01 の行が出て、05/29 の行と 07:15 が出ないかを見る。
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
     * 勤怠の承認待ちの申請があっても、読み取り専用にならずに修正のフォームが出ることを確かめる。
     * 一般ユーザーの勤怠に承認待ちの申請があるときに、管理者が GET /attendance/{id} を送り、renderDetail() が申請を見ずに、200 で admin.admin-detail が返り、修正のフォームが出て、承認待ちの文が出ないかを見る。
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
        $response->assertViewIs('admin.admin-detail');
        $response->assertSee('name="new_clock_in"', false);
        $response->assertDontSee('承認待ちのため修正はできません。');
    }

    /**
     * 承認待ちの申請があっても、エラーで戻ったときの送った 10:00 が欄に残り、休憩の行の番号がエラーと合い、空の行が1つだけ出ることを確かめる。
     * 承認待ちの申請がある勤怠に出勤 10:00 と、1行目が空で2行目が 19:00〜13:00 の休憩などを送ってエラーで戻った後に、管理者が GET /attendance/{id} を送り、renderDetail() が送った値を渡して、200 で admin.admin-detail が返り、10:00 が残り、2行目の休憩の欄の後に「休憩時間が不適切な値です」が出て、3行目の休憩の欄が空で出て、4行目の休憩の欄が出ないかを見る。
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
        $response->assertViewIs('admin.admin-detail');
        $response->assertSee('value="10:00"', false);
        $response->assertSeeInOrder(['name="new_break_in[1]"', '休憩時間が不適切な値です', 'name="new_break_in[2]"'], false);
        $response->assertSee('name="new_break_in[2]" value=""', false);
        $response->assertDontSee('name="new_break_in[3]"', false);
    }

    /**
     * その日のその人の勤怠があるなら、/attendance/{その勤怠の id} に移ることを確かめる。
     * 一般ユーザーの 2026-06-02 の勤怠があるときに、管理者が GET /admin/attendance/staff/{id}/date/2026-06-02 を送り、showDate() がその勤怠を見つけて、その勤怠の詳細に移るかを見る。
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
     * 開く日が 2026-06-03 で URL の日付が昨日の 2026-06-02 なら、200 で開けることを確かめる。
     * 一般ユーザーの 2026-06-02 の勤怠がないときに、管理者が 2026-06-03 に GET /admin/attendance/staff/{id}/date/2026-06-02 を送り、findOrNewForDate() が昨日の日付を通して、200 で「山田 太郎」が出て、送り先が /admin/attendance/staff/{id}/date/2026-06-02 のフォームが出て、admin.admin-detail が返り、出勤、退勤、備考の欄が空で出るかを見る。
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
        $response->assertSee('山田 太郎');
        $response->assertSee('action="'.url('/admin/attendance/staff/'.$user->id.'/date/2026-06-02').'"', false);
        $response->assertViewIs('admin.admin-detail');
        $this->assertMatchesRegularExpression('#name="new_clock_in"\s+value=""#', $response->getContent());
        $this->assertMatchesRegularExpression('#name="new_clock_out"\s+value=""#', $response->getContent());
        $response->assertSee('name="comment" id="comment"></textarea>', false);
    }

    /**
     * 開く日が 2026-06-03 で URL の日付が今日の 2026-06-03 なら、404 が返ることを確かめる。
     * 管理者が 2026-06-03 に GET /admin/attendance/staff/{id}/date/2026-06-03 を送り、findOrNewForDate() が今日以降の日を止めて、404 が返るかを見る。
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
     * id がいない id（999）なら、404 が返ることを確かめる。
     * 管理者が GET /admin/attendance/staff/999/date/2026-06-02 を送り、findOrNewForDate() が一般ユーザーの中から findOrFail() で探して、404 が返るかを見る。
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
     * id が管理者の id なら、404 が返ることを確かめる。
     * 管理者が GET /admin/attendance/staff/{管理者の id}/date/2026-06-02 を送り、findOrNewForDate() が一般ユーザーだけから探して、404 が返るかを見る。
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
     * その日に他の一般ユーザーの勤怠だけがあるなら、URL の id の人の名前と空の入力欄が出て、他の人の 09:00 が出ないことを確かめる。
     * 他の一般ユーザーの 2026-06-02 の勤怠（09:00〜18:00）だけがあるときに、管理者が GET /admin/attendance/staff/{id}/date/2026-06-02 を送り、findOrNewForDate() が id の人の勤怠だけを探して、200 で「山田 太郎」が出て、attendanceRecord の clock_in、clock_out、breaks、comment が空で渡り、09:00 が出ないかを見る。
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
     * その日にその人の他の日の勤怠だけがあるなら、入力欄が空で出ることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠だけがあるときに、管理者が GET /admin/attendance/staff/{その人の id}/date/2026-06-02 を送り、findOrNewForDate() が URL の日付の勤怠だけを探して、200 でattendanceRecord の clock_in、clock_out、breaks、comment が空で渡るかを見る。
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

    /**
     * 勤怠の承認待ちの申請があっても、勤怠の clock_in が 08:30:00 に変わり、申請は承認待ちのままであることを確かめる。
     * 一般ユーザーの勤怠（09:00〜18:00）に承認待ちの申請があるときに、管理者が POST /attendance/{id} で出勤 08:30 などを送り、update() が書き換えて、/attendance/{id} に移り、clock_in が 08:30:00 になり、申請が承認待ちのままかを見る。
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
     * その日のその人の勤怠があるなら、勤怠は1件のままで 09:00〜18:00 から変わらないことを確かめる。
     * 一般ユーザーの 2026-06-02 の勤怠（09:00〜18:00）があるときに、管理者が POST /admin/attendance/staff/{id}/date/2026-06-02 で出勤 08:00 などを送り、updateDate() が書き換えずに、/attendance/{id} に移り、勤怠が1件のままで変わらないかを見る。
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
}
