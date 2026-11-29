<?php

namespace Tests\Feature\App\Models;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * fill() に承認の状態を渡しても、is_approved が空のままであることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_is_approved_is_not_fillable(): void
    {
        $application = new Application;

        $application->fill(['is_approved' => true]);

        $this->assertNull($application->is_approved);
    }

    /**
     * is_approved を渡さずに作った申請を読み直すと、$casts が is_approved を false の真偽値にすることを確かめる。
     * 作った直後のモデルにはデータベースが入れた既定の値が入らないため、申請をデータベースから読み直す。
     *
     * @return void 返す値はない
     */
    public function test_is_approved_is_cast_to_bool(): void
    {
        $application = Application::factory()->create();

        $this->assertFalse($application->fresh()->is_approved);
    }

    /**
     * user() が申請した人を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $application = Application::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($application->user->is($user));
    }

    /**
     * proposalBreaks() が申請の休憩を入りの早い順に返すことを確かめる。
     * 並べ替えていなければ15時の休憩が先に出て誤りが分かるように、15時の休憩を先に作る。
     *
     * @return void 返す値はない
     */
    public function test_proposal_breaks_are_sorted(): void
    {
        $application = Application::factory()->create();
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $this->assertSame(['12:00:00', '15:00:00'], $application->proposalBreaks->pluck('break_in')->all());
    }

    /**
     * 他の申請の休憩があっても、proposalBreaks() がその申請の休憩だけを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_has_proposal_breaks(): void
    {
        $application = Application::factory()->create();
        $otherApplication = Application::factory()->create();
        $proposalBreak = ProposalBreak::factory()->create(['application_id' => $application->id]);
        ProposalBreak::factory()->create(['application_id' => $otherApplication->id]);

        $this->assertSame([$proposalBreak->id], $application->proposalBreaks->pluck('id')->all());
    }

    /**
     * 申請日が違うとき、scopeLatestApplied() が申請を申請日の新しい順に並べることを確かめる。
     * 作った順や id の順で並べる誤りが分かるように、申請を申請日の順と違う順に作る。
     *
     * @return void 返す値はない
     */
    public function test_list_rows_are_sorted(): void
    {
        $firstApplication = Application::factory()->create(['created_at' => '2026-06-01 10:00:00']);
        $thirdApplication = Application::factory()->create(['created_at' => '2026-06-03 10:00:00']);
        $secondApplication = Application::factory()->create(['created_at' => '2026-06-02 10:00:00']);

        $this->assertSame(
            [$thirdApplication->id, $secondApplication->id, $firstApplication->id],
            Application::latestApplied()->pluck('id')->all(),
        );
    }

    /**
     * 申請日が同じとき、scopeLatestApplied() が申請を id の大きい順に並べることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_same_time_applications_are_sorted_by_id(): void
    {
        $firstApplication = Application::factory()->create(['created_at' => '2026-06-02 10:00:00']);
        $secondApplication = Application::factory()->create(['created_at' => '2026-06-02 10:00:00']);

        $this->assertSame([$secondApplication->id, $firstApplication->id], Application::latestApplied()->pluck('id')->all());
    }

    /**
     * 申請がないとき、一般ユーザーが申請一覧を開くと、listRowsFor() が行を返さず、表に申請の行が出ないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_no_rows_are_shown_without_applications(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertDontSee('table__description', false);
    }

    /**
     * 自分と他の人の承認待ちの申請があるとき、一般ユーザーが申請一覧を開くと、listRowsFor() が自分の申請だけを全部返し、承認待ちの表に出ることを確かめる。
     * 一般ユーザーが画面から送った申請が出るかが分かるように、申請を勤怠詳細から修正を送って作る。
     * 1件だけを出す誤りが分かるように、自分の申請を2件作る。
     *
     * @return void 返す値はない
     */
    public function test_pending_applications_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-05 10:00:00'));
        collect(['2026-06-01', '2026-06-02'])->each(function (string $date) use ($user): void {
            $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => $date]);
            $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '08:30',
                'new_clock_out' => '18:30',
                'comment' => '自分の申請',
            ]);
        });
        Application::factory()->create(['user_id' => $otherUser->id, 'comment' => '他の人の申請']);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertOk();
        $pendingTable = Str::between($response->getContent(), 'id="content1"', 'id="content2"');
        $this->assertStringContainsString('承認待ち', $pendingTable);
        $this->assertStringContainsString('自分の申請', $pendingTable);
        $response->assertDontSee('他の人の申請');
        $response->assertViewIs('user.user-application-list');
        $this->assertSame(2, substr_count($pendingTable, '自分の申請'));
        $this->assertStringContainsString('2026/06/01', $pendingTable);
        $this->assertStringContainsString('2026/06/02', $pendingTable);
    }

    /**
     * 申請の日の勤怠がないとき、一般ユーザーが申請一覧を開くと、listRowsFor() が申請の日付で対象日を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_for_day_without_record_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertSee('2026/06/01');
        $response->assertSee('山田太郎');
    }

    /**
     * 一般ユーザーが申請一覧を開くと、listRowsFor() が申請日を対象日と分けて出し、見出し、タブ、表の見出し、行の値、リンクが画面に出ることを確かめる。
     * 申請日に対象日を出す誤りが分かるように、申請を作った日時を対象日の翌日にする。
     *
     * @return void 返す値はない
     */
    public function test_row_values_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'comment' => '打刻の時刻を誤ったため',
            'created_at' => '2026-06-02 10:00:00',
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertSee('2026/06/02');
        $response->assertSee('<h1 class="content__header--item">申請一覧</h1>', false);
        $response->assertSeeInOrder(['for="tab1">承認待ち</label>', 'for="tab2">承認済み</label>'], false);
        $response->assertSee('id="tab1" type="radio" name="tab_item" checked>', false);
        $response->assertSeeInOrder(['山田太郎', '2026/06/01', '打刻の時刻を誤ったため', '2026/06/02', url('/application/'.$application->id)], false);
        $headers = [
            '<p class="table__header--item">状態</p>',
            '<p class="table__header--item">名前</p>',
            '<p class="table__header--item">対象日時</p>',
            '<p class="table__header--item">申請理由</p>',
            '<p class="table__header--item">申請日時</p>',
            '<p class="table__header--item">詳細</p>',
        ];
        $response->assertSeeInOrder([...$headers, ...$headers], false);
        $pendingTable = Str::between($response->getContent(), 'id="content1"', 'id="content2"');
        $this->assertMatchesRegularExpression('#<tr class="table__row">\s*<td class="table__description">\s*<p class="table__description--item">承認待ち</p>#', $pendingTable);
        $response->assertSee('href="'.url('/application/'.$application->id).'">詳細</a>', false);
    }

    /**
     * 同じ日の勤怠と違う値の申請を一般ユーザーが申請詳細で開くと、toDetailData() が勤怠の値ではなく申請の値を出すことを確かめる。
     * 勤怠の値を出す誤りが分かるように、申請の時刻と休憩を勤怠の時刻と休憩から30分ずらす。
     *
     * @return void 返す値はない
     */
    public function test_pending_application_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:30:00', 'break_out' => '13:30:00']);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertOk();
        $response->assertSee('value="08:30"', false);
        $response->assertSee('value="18:30"', false);
        $response->assertSee('value="12:30"', false);
        $response->assertSee('value="13:30"', false);
        $response->assertSee('打刻の時刻を誤ったため');
        $response->assertDontSee('value="09:00"', false);
        $response->assertDontSee('value="18:00"', false);
        $response->assertDontSee('value="12:00"', false);
        $response->assertDontSee('value="13:00"', false);
        $response->assertViewIs('user.user-detail');
        $response->assertSee('value="山田太郎"', false);
        $response->assertSee('value="2026年"', false);
        $response->assertSee('value="6月1日"', false);
        $response->assertSee('承認待ちのため修正はできません。');
        $response->assertSee('action="'.url('/attendance/'.$attendanceRecord->id).'"', false);
    }

    /**
     * 申請の休憩がないとき、toDetailData() が休憩を空の配列で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_detail_data_without_breaks(): void
    {
        $application = Application::factory()->create();

        $this->assertSame([], $application->toDetailData()['breaks']);
    }

    /**
     * 同じ人と日付の勤怠があるとき、toDetailData() がその勤怠の id、年と月日に分けた日付、入りの早い順の休憩を返すことを確かめる。
     * 並べ替えていなければ15時の休憩が先に出て誤りが分かるように、15時の申請の休憩を先に作る。
     *
     * @return void 返す値はない
     */
    public function test_detail_data_breaks(): void
    {
        $user = User::factory()->create();
        // 勤怠と申請の id が同じ値だと、申請の id を返す誤りでもテストが通る。そのため、先に別の日の勤怠を作って id をずらす。
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31']);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $detailData = $application->toDetailData();

        $this->assertSame($attendanceRecord->id, $detailData['id']);
        $this->assertSame('2026年', $detailData['year']);
        $this->assertSame('6月1日', $detailData['date']);
        $this->assertSame(
            [['break_in' => '12:00', 'break_out' => '13:00'], ['break_in' => '15:00', 'break_out' => '15:15']],
            $detailData['breaks'],
        );
    }

    /**
     * 同じ人と日付の勤怠がないとき、toDetailData() が勤怠の id を空にし、申請の日付を送り先の日付で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_detail_data_id_is_null_without_record(): void
    {
        $application = Application::factory()->create(['date' => '2026-06-01']);

        $detailData = $application->toDetailData();

        $this->assertNull($detailData['id']);
        $this->assertSame('2026-06-01', $detailData['full_date']);
    }

    /**
     * 一般ユーザーが勤怠詳細から修正を送った後に管理者が申請一覧を開くと、submit() が作った申請が承認待ちの表に出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_submitted_application_is_shown_to_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:30',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $pendingTable = Str::between($response->getContent(), 'id="content1"', 'id="content2"');
        $this->assertStringContainsString('山田太郎', $pendingTable);
        $this->assertStringContainsString('2026/06/01', $pendingTable);
        $this->assertStringContainsString('打刻の時刻を誤ったため', $pendingTable);
    }

    /**
     * 一般ユーザーが勤怠詳細から修正を送った後に管理者が申請詳細を開くと、submit() が保存した時刻、休憩、備考が出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_submitted_application_detail_is_shown_to_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:30',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻の時刻を誤ったため',
        ]);
        $application = Application::sole();

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $response->assertSee('value="08:30"', false);
        $response->assertSee('value="18:30"', false);
        $response->assertSee('value="12:00"', false);
        $response->assertSee('value="13:00"', false);
        $response->assertSee('打刻の時刻を誤ったため');
        $response->assertViewIs('admin.admin-application-detail');
        $response->assertSee('value="山田太郎"', false);
        $response->assertSee('value="2026年"', false);
        $response->assertSee('value="6月1日"', false);
        $response->assertSee('type="submit">承認</button>', false);
    }

    /**
     * 保存した勤怠に修正を送ると、submit() が送った値で申請と申請の休憩を作り、勤怠と休憩を変えないことを確かめる。
     * 勤怠を書き換える誤りが分かるように、送る時刻と休憩を勤怠の時刻と休憩から30分ずらす。
     *
     * @return void 返す値はない
     */
    public function test_application_is_created(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:30',
            'new_break_in' => ['12:30'],
            'new_break_out' => ['13:30'],
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseHas('applications', [
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '打刻の時刻を誤ったため',
            'is_approved' => false,
        ]);
        $this->assertDatabaseCount('proposal_breaks', 1);
        $this->assertDatabaseHas('proposal_breaks', ['break_in' => '12:30:00', 'break_out' => '13:30:00']);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => null,
        ]);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
    }

    /**
     * 勤怠がない日に修正を送ると、submit() がログインしている人とその日付で申請を作り、勤怠を作らないことを確かめる。
     * 今日より前の日でなければ勤怠詳細を開けないため、今の日時を申請する日の翌日にする。
     *
     * @return void 返す値はない
     */
    public function test_application_is_created_for_day_without_record(): void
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
        $this->assertDatabaseHas('applications', ['user_id' => $user->id, 'date' => '2026-06-02']);
        $this->assertDatabaseCount('proposal_breaks', 1);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 休憩を送らない修正では、submit() が申請を作り、申請の休憩を作らないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_is_created_without_breaks(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-02 10:00:00'));
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:30',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseCount('proposal_breaks', 0);
    }

    /**
     * 申請がないとき、管理者が申請一覧を開くと、allForAdminList() が申請を返さず、表に申請の行が出ないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_no_rows_are_shown_without_applications_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertDontSee('table__description', false);
    }

    /**
     * 2人の一般ユーザーの承認待ちと承認済みの申請があるとき、管理者が申請一覧を開くと、allForAdminList() が全員の申請を返し、承認の状態ごとの表に出ることを確かめる。
     * 1人の申請だけを返す誤りが分かるように、一般ユーザーを2人作る。
     *
     * @return void 返す値はない
     */
    public function test_all_applications_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        Application::factory()->create(['user_id' => $user->id, 'comment' => '1人目の承認待ち']);
        Application::factory()->create(['user_id' => $user->id, 'comment' => '1人目の承認済み', 'is_approved' => true]);
        Application::factory()->create(['user_id' => $otherUser->id, 'comment' => '2人目の承認待ち']);
        Application::factory()->create(['user_id' => $otherUser->id, 'comment' => '2人目の承認済み', 'is_approved' => true]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewIs('admin.admin-application-list');
        $pendingTable = Str::between($response->getContent(), 'id="content1"', 'id="content2"');
        $approvedTable = Str::after($response->getContent(), 'id="content2"');
        $this->assertStringContainsString('1人目の承認待ち', $pendingTable);
        $this->assertStringContainsString('2人目の承認待ち', $pendingTable);
        $this->assertStringContainsString('1人目の承認済み', $approvedTable);
        $this->assertStringContainsString('2人目の承認済み', $approvedTable);
        $this->assertStringNotContainsString('承認済み', $pendingTable);
        $this->assertStringNotContainsString('承認待ち', $approvedTable);
    }

    /**
     * 管理者が承認した後に一般ユーザーが申請一覧を開くと、approve() が承認済みにした申請が全部承認済みの表に出て、承認待ちの表に出ないことを確かめる。
     * 一般ユーザーが画面から送った申請が出るかが分かるように、申請を勤怠詳細から修正を送って作る。
     * 1件だけを承認済みにする誤りが分かるように、申請を2件作って両方を承認する。
     *
     * @return void 返す値はない
     */
    public function test_user_sees_approved_after_approve(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-05 10:00:00'));
        collect(['2026-06-01', '2026-06-02'])->each(function (string $date) use ($user): void {
            $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => $date]);
            $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '08:30',
                'new_clock_out' => '18:30',
                'comment' => '打刻の時刻を誤ったため',
            ]);
        });
        Application::all()->each(fn (Application $application): TestResponse => $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id));

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertOk();
        $pendingTable = Str::between($response->getContent(), 'id="content1"', 'id="content2"');
        $approvedTable = Str::after($response->getContent(), 'id="content2"');
        $this->assertStringContainsString('打刻の時刻を誤ったため', $approvedTable);
        $this->assertStringNotContainsString('打刻の時刻を誤ったため', $pendingTable);
        $this->assertSame(2, substr_count($approvedTable, '打刻の時刻を誤ったため'));
        $this->assertStringContainsString('2026/06/01', $approvedTable);
        $this->assertStringContainsString('2026/06/02', $approvedTable);
        $this->assertStringNotContainsString('2026/06/01', $pendingTable);
        $this->assertStringNotContainsString('2026/06/02', $pendingTable);
    }

    /**
     * 同じ日の勤怠がある申請を承認すると、approve() が勤怠を申請の時刻と備考に書き換え、申請を承認済みにすることを確かめる。
     * 書き換えていない誤りが分かるように、申請の時刻を勤怠の時刻から30分ずらす。
     *
     * @return void 返す値はない
     */
    public function test_application_is_approved(): void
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
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response = $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id);

        $response->assertRedirect('/stamp_correction_request/approve/'.$application->id);
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);
        $this->assertTrue($application->fresh()->is_approved);
    }

    /**
     * 同じ日の勤怠がない申請を承認すると、approve() が申請の値で勤怠を1件作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_approve_creates_record_for_day_without_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-02',
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '18:30:00',
        ]);

        $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id);

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-06-02',
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
        ]);
        $this->assertTrue($application->fresh()->is_approved);
    }

    /**
     * 申請の後に管理者がその日の勤怠を作っていても、approve() が勤怠を増やさずに申請の値に書き換えることを確かめる。
     * 今日より前の日でなければ勤怠詳細を開けないため、今の日時を申請する日の翌日にする。
     * 書き換えたかが分かるように、管理者が作る勤怠の時刻を申請の時刻と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_approve_updates_record_made_after_application(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $this->actingAs($user)->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:30',
            'comment' => '打刻漏れのため',
        ]);
        $this->actingAs($admin)->post('/admin/attendance/staff/'.$user->id.'/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'comment' => '打刻漏れのため',
        ]);
        $application = Application::sole();

        $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id);

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-06-02',
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
        ]);
        $this->assertTrue($application->fresh()->is_approved);
    }

    /**
     * 申請の休憩がない申請を承認すると、approve() が勤怠の休憩を消し、休憩の分を計算し直すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_breaks_are_removed(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id);

        $response->assertRedirect('/stamp_correction_request/approve/'.$application->id);
        $this->assertDatabaseCount('breaks', 0);
        $this->assertSame(0, $attendanceRecord->fresh()->break_minutes);
        $this->assertTrue($application->fresh()->is_approved);
    }

    /**
     * 勤怠の休憩と違う休憩の申請を承認すると、approve() が勤怠の休憩を申請の休憩に置き換え、休憩と勤務の分を計算し直すことを確かめる。
     * 勤怠の休憩を残したまま足す誤りが分かるように、勤怠の休憩を2行にし、申請の休憩をそのどちらとも違う1行にする。
     *
     * @return void 返す値はない
     */
    public function test_breaks_are_replaced_and_recalculated(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:30:00', 'break_out' => '13:30:00']);

        $response = $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id);

        $response->assertRedirect('/stamp_correction_request/approve/'.$application->id);
        $attendanceBreak = $attendanceRecord->breaks()->sole();
        $this->assertSame('12:30:00', $attendanceBreak->break_in);
        $this->assertSame('13:30:00', $attendanceBreak->break_out);
        $attendanceRecord = $attendanceRecord->fresh();
        $this->assertSame(60, $attendanceRecord->break_minutes);
        $this->assertSame(540, $attendanceRecord->work_minutes);
        $this->assertTrue($application->fresh()->is_approved);
    }

    /**
     * 承認のフォームから備考を送っても、approve() が勤怠の備考を申請の備考にすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_sent_values_are_ignored(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'comment' => '打刻の時刻を誤ったため']);

        $response = $this->actingAs($admin)->post('/stamp_correction_request/approve/'.$application->id, ['comment' => '別の備考']);

        $response->assertRedirect('/stamp_correction_request/approve/'.$application->id);
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'comment' => '打刻の時刻を誤ったため']);
        $this->assertTrue($application->fresh()->is_approved);
    }

    /**
     * 同じ人と日付の勤怠がないとき、findAttendanceRecord() が勤怠を返さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_find_attendance_record_returns_null_without_record(): void
    {
        $application = Application::factory()->create(['date' => '2026-06-01']);

        $this->assertNull($application->findAttendanceRecord());
    }

    /**
     * 他の人の同じ日の勤怠があっても、findAttendanceRecord() が同じ人と日付の勤怠を返すことを確かめる。
     * 人で絞らずに最初の行を返す誤りが分かるように、他の人の勤怠を先に作る。
     *
     * @return void 返す値はない
     */
    public function test_application_finds_same_day_record(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $this->assertTrue($application->findAttendanceRecord()->is($attendanceRecord));
    }

    /**
     * 同じ人の他の日の勤怠だけがあるとき、findAttendanceRecord() が勤怠を返さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_find_attendance_record_ignores_other_day_record(): void
    {
        $user = User::factory()->create();
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $this->assertNull($application->findAttendanceRecord());
    }

    /**
     * newDate() が申請の日付を Carbon にして返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_new_date_is_carbon_of_date(): void
    {
        $application = Application::factory()->create(['date' => '2026-06-01']);

        $this->assertInstanceOf(Carbon::class, $application->new_date);
        $this->assertSame('2026-06-01', $application->new_date->toDateString());
    }

    /**
     * 管理者が承認待ちの申請詳細を開くと、newDate() が日付を年と月日に分けて出し、申請の値と承認のボタンが出ることを確かめる。
     * 月と日の頭に0を付けて06月01日と出す誤りが分かるように、申請の日付を月も日も1桁の6月1日にする。
     *
     * @return void 返す値はない
     */
    public function test_pending_application_is_shown_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'new_clock_in' => '08:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:30:00', 'break_out' => '13:30:00']);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $response->assertSee('value="2026年"', false);
        $response->assertSee('value="6月1日"', false);
        $response->assertViewIs('admin.admin-application-detail');
        $response->assertSee('value="山田太郎"', false);
        $response->assertSee('value="08:30"', false);
        $response->assertSee('value="18:30"', false);
        $response->assertSee('value="12:30"', false);
        $response->assertSee('value="13:30"', false);
        $response->assertSee('打刻の時刻を誤ったため');
        $response->assertSee('type="submit">承認</button>', false);
        $response->assertSee('action="'.url('/stamp_correction_request/approve/'.$application->id).'"', false);
    }

    /**
     * 承認済みの申請があるとき、一般ユーザーが申請一覧を開くと、approvalStatus() が承認済みの状態を返し、承認済みの表に状態、名前、対象日、申請理由、申請日、リンクの順で出ることを確かめる。
     * 申請日に対象日を出す誤りが分かるように、申請を作った日時を対象日の翌日にする。
     *
     * @return void 返す値はない
     */
    public function test_approved_applications_are_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'comment' => '承認された申請',
            'is_approved' => true,
            'created_at' => '2026-06-02 10:00:00',
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertOk();
        $approvedTable = Str::after($response->getContent(), 'id="content2"');
        $this->assertStringContainsString('承認済み', $approvedTable);
        $this->assertStringContainsString('承認された申請', $approvedTable);
        $this->assertMatchesRegularExpression(
            '#承認済み.*山田太郎.*2026/06/01.*承認された申請.*2026/06/02.*'.preg_quote('href="'.url('/application/'.$application->id).'">詳細</a>', '#').'#s',
            $approvedTable
        );
    }

    /**
     * 管理者が承認済みの申請詳細を開くと、approvalStatus() が承認済みの状態を返し、承認のボタンが出ないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_approved_application_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $application = Application::factory()->create(['is_approved' => true]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $response->assertSee('<p class="applied-form__item">承認済み</p>', false);
        $response->assertDontSee('type="submit">承認</button>', false);
    }

    /**
     * 承認していない申請では、approvalStatus() が承認待ちの文字を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_approval_status_is_pending(): void
    {
        $application = Application::factory()->create(['is_approved' => false]);

        $this->assertSame('承認待ち', $application->approval_status);
    }

    /**
     * 承認した申請では、approvalStatus() が承認済みの文字を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_approval_status_is_approved(): void
    {
        $application = Application::factory()->create(['is_approved' => true]);

        $this->assertSame('承認済み', $application->approval_status);
    }

    /**
     * applicationDate() が申請を作った日時を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_date_is_created_at(): void
    {
        $application = Application::factory()->create(['created_at' => '2026-06-02 10:00:00']);

        $this->assertSame('2026-06-02 10:00:00', $application->fresh()->application_date->format('Y-m-d H:i:s'));
    }
}
