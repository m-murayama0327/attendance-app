<?php

namespace Tests\Feature\App\Models;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    // 勤怠登録画面（attendance-register.blade.php）が打刻の種類ごとにボタンに出す文字
    private const BUTTON_LABELS = [
        AttendanceRecord::ACTION_CLOCK_IN => '出勤',
        AttendanceRecord::ACTION_CLOCK_OUT => '退勤',
        AttendanceRecord::ACTION_BREAK_IN => '休憩入',
        AttendanceRecord::ACTION_BREAK_OUT => '休憩戻',
    ];

    /**
     * 会員登録をすると、MustVerifyEmail を実装した User に認証メールの通知が1通送られ、未認証のままログインすることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_verification_mail_is_sent_after_register(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => '山田太郎',
            'email' => 'yamada@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'yamada@example.com')->first();
        $response->assertRedirect('/attendance');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    /**
     * fill() に管理者の区分を渡しても、admin_status が空のままであることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_status_is_not_fillable(): void
    {
        $user = new User;

        $user->fill(['admin_status' => true]);

        $this->assertNull($user->admin_status);
    }

    /**
     * admin_status を渡さずに作ったユーザーを読み直すと、$casts が admin_status を false の真偽値にすることを確かめる。
     * 作った直後のモデルにはデータベースが入れた既定の値が入らないため、ユーザーをデータベースから読み直す。
     *
     * @return void 返す値はない
     */
    public function test_admin_status_is_cast_to_bool(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertFalse($user->admin_status);
    }

    /**
     * 他の人の勤怠があっても、attendanceRecords() が自分の勤怠だけを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_has_attendance_records(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id]);
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id]);

        $this->assertSame([$attendanceRecord->id], $user->attendanceRecords->pluck('id')->all());
    }

    /**
     * 他の人の申請があっても、applications() が自分の申請だけを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_has_applications(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $application = Application::factory()->create(['user_id' => $user->id]);
        Application::factory()->create(['user_id' => $otherUser->id]);

        $this->assertSame([$application->id], $user->applications->pluck('id')->all());
    }

    /**
     * 管理者がスタッフ一覧を開くと、scopeGeneral() が管理者を除き、見出し、表の見出し、一般ユーザーの名前、メール、勤怠一覧のリンクが id の順で出ることを確かめる。
     * 名前の順で並べる誤りが分かるように、名前の読みの順と逆の順で一般ユーザーを2人作る。
     *
     * @return void 返す値はない
     */
    public function test_general_users_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true, 'name' => '管理者太郎']);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎', 'email' => 'yamada@example.com']);
        $otherUser = User::factory()->create(['admin_status' => false, 'name' => '佐藤花子', 'email' => 'sato@example.com']);

        $response = $this->actingAs($admin)->get('/admin/staff/list');

        $response->assertOk();
        $response->assertDontSee('管理者太郎');
        $response->assertViewIs('admin.staff-list');
        $response->assertSeeInOrder([
            '<h1 class="content__header--item">スタッフ一覧</h1>',
            '<p class="table__header--item">名前</p>',
            '<p class="table__header--item">メールアドレス</p>',
            '<p class="table__header--item">月次勤怠</p>',
        ], false);
        $response->assertSeeInOrder([
            '山田太郎',
            'yamada@example.com',
            url('/admin/attendance/staff/'.$user->id),
            '佐藤花子',
            'sato@example.com',
            url('/admin/attendance/staff/'.$otherUser->id),
        ], false);
        $response->assertSee('href="'.url('/admin/attendance/staff/'.$user->id).'">詳細</a>', false);
        $response->assertSee('href="'.url('/admin/attendance/staff/'.$otherUser->id).'">詳細</a>', false);
    }

    /**
     * URL の id が管理者のとき、scopeGeneral() が管理者を除き、スタッフ別の勤怠一覧が見つからない応答になることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_id_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$admin->id);

        $response->assertNotFound();
    }

    /**
     * ユーザーの登録の順が名前の順と違うとき、管理者が勤怠一覧を開くと、scopeOrderByRegistration() が勤怠を登録の順に並べることを確かめる。
     * 名前の順で並べる誤りが分かるように、名前の読みの順と逆の順でユーザーを登録する。
     *
     * @return void 返す値はない
     */
    public function test_todays_records_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $firstUser = User::factory()->create(['admin_status' => false, 'name' => 'わたなべ']);
        $secondUser = User::factory()->create(['admin_status' => false, 'name' => 'あおき']);
        AttendanceRecord::factory()->create(['user_id' => $firstUser->id, 'date' => '2026-06-01']);
        AttendanceRecord::factory()->create(['user_id' => $secondUser->id, 'date' => '2026-06-01']);
        $this->travelTo(Carbon::parse('2026-06-01 20:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSeeInOrder(['わたなべ', 'あおき']);
        $response->assertViewIs('admin.admin-attendance-list');
    }

    /**
     * 他の人の今日の勤怠だけがあるとき、一般ユーザーが退勤を打っても、findTodayAttendanceRecord() が他の人の勤怠を見つけず、他の人の勤怠が変わらないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_ignores_other_user(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 12:00:00'));
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => null]);

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_OUT]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', ['user_id' => $otherUser->id, 'clock_in' => '09:00:00', 'clock_out' => null]);
    }

    /**
     * 他の人の今日の勤怠だけがあるとき、一般ユーザーが出勤を打つと、findTodayAttendanceRecord() が他の人の勤怠を見つけず、自分の勤怠ができることを確かめる。
     * 他の人の勤怠の出勤と見分けられるように、出勤を打つ時刻を他の人の出勤と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_ignores_other_user(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => null]);

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_IN]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '10:00:00']);
        $this->assertDatabaseHas('attendance_records', ['user_id' => $otherUser->id, 'clock_in' => '09:00:00', 'clock_out' => null]);
    }

    /**
     * 他の人の今日の勤怠だけがあるとき、一般ユーザーが打刻の画面を開くと、findTodayAttendanceRecord() が他の人の勤怠を見つけず、勤務外の状態と出勤のボタンだけが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_other_users_record_is_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => null]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('勤務外');
        $this->assertOnlyButtons($response, [AttendanceRecord::ACTION_CLOCK_IN]);
    }

    /**
     * 前の日の退勤のない勤怠だけがあるとき、翌日に退勤を打っても、findTodayAttendanceRecord() が前の日の勤怠を見つけず、前の日の退勤が空のままであることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_out_next_day_is_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31', 'clock_in' => '09:00:00', 'clock_out' => null]);
        // 出勤と同じ秒の退勤は書かれない。そのため、前の日の勤怠を見つけてしまったときに退勤が書かれてテストが落ちるように、退勤を打つ時刻を出勤と違う時刻にする。
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_OUT]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-05-31', 'clock_out' => null]);
    }

    /**
     * 前の日の退勤のない勤怠だけがあるとき、翌日に出勤を打つと、findTodayAttendanceRecord() が前の日の勤怠を見つけず、翌日の勤怠ができることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_in_next_day_creates_new_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31', 'clock_in' => '09:00:00', 'clock_out' => null]);
        $this->travelTo(Carbon::parse('2026-06-01 09:00:00'));

        $response = $this->actingAs($user)->post('/attendance', ['action' => AttendanceRecord::ACTION_CLOCK_IN]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00']);
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-05-31', 'clock_out' => null]);
    }

    /**
     * 勤怠の日の日付が変わる直前に打刻の画面を開くと、findTodayAttendanceRecord() がその日の勤怠を見つけ、休憩中の状態と休憩戻のボタンだけが出ることを確かめる。
     * 日付の境目の直前でも今日の勤怠を見つけるかが分かるように、画面を開く時刻を勤怠の日の最後の秒にする。
     *
     * @return void 返す値はない
     */
    public function test_same_day_open_record_is_used_before_midnight(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31', 'clock_in' => '09:00:00', 'clock_out' => null]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '23:59:00', 'break_out' => null]);
        $this->travelTo(Carbon::parse('2026-05-31 23:59:59'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('休憩中');
        $this->assertOnlyButtons($response, [AttendanceRecord::ACTION_BREAK_OUT]);
    }

    /**
     * 勤怠の日の翌日になった直後に打刻の画面を開くと、findTodayAttendanceRecord() が前の日の勤怠を見つけず、勤務外の状態と出勤のボタンだけが出ることを確かめる。
     * 日付の境目の直後に前の日の勤怠を見つける誤りが分かるように、画面を開く時刻を翌日の最初の秒にする。
     *
     * @return void 返す値はない
     */
    public function test_previous_day_open_record_is_ignored(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31', 'clock_in' => '09:00:00', 'clock_out' => null]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '23:59:00', 'break_out' => null]);
        $this->travelTo(Carbon::parse('2026-06-01 00:00:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('勤務外');
        $this->assertOnlyButtons($response, [AttendanceRecord::ACTION_CLOCK_IN]);
    }

    /**
     * 今日の勤怠がないとき、resolveAttendanceStatus() が勤務外の状態を返し、打刻の画面に出勤のボタンだけが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_status_off_duty(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 08:00:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('勤務外');
        $this->assertOnlyButtons($response, [AttendanceRecord::ACTION_CLOCK_IN]);
    }

    /**
     * 退勤も休憩もない今日の勤怠があるとき、resolveAttendanceStatus() が出勤中の状態を返し、打刻の画面に退勤と休憩入のボタンだけが出ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_status_working(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => null]);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('出勤中');
        $this->assertOnlyButtons($response, [AttendanceRecord::ACTION_CLOCK_OUT, AttendanceRecord::ACTION_BREAK_IN]);
    }

    /**
     * 退勤がある今日の勤怠があるとき、resolveAttendanceStatus() が退勤済の状態を返し、打刻の画面にお礼の文が出て、ボタンが出ないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_status_finished(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        $this->travelTo(Carbon::parse('2026-06-01 19:00:00'));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('退勤済');
        $response->assertSee('お疲れ様でした。');
        $this->assertOnlyButtons($response, []);
    }

    /**
     * 一般ユーザーがログインすると、homePath() が打刻の画面を返し、打刻の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_redirects_to_attendance(): void
    {
        $user = User::factory()->create(['admin_status' => false, 'email' => 'test@example.com']);

        $response = $this->post('/login', ['email' => 'test@example.com', 'password' => 'password']);

        $response->assertRedirect('/attendance');
        $this->assertAuthenticatedAs($user);
    }

    /**
     * 管理者がログインすると、homePath() が管理者の勤怠一覧を返し、管理者の勤怠一覧に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_redirects_to_admin_list(): void
    {
        $admin = User::factory()->create(['admin_status' => true, 'email' => 'admin@example.com']);

        $response = $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'password']);

        $response->assertRedirect('/admin/attendance/list');
        $this->assertAuthenticatedAs($admin);
    }

    /**
     * 打刻の画面に渡した打刻の種類のボタンだけが出て、他の打刻の種類のボタンが出ず、出たボタンの文字が打刻の種類に合うことを確かめる。
     *
     * @param  TestResponse  $response  打刻の画面を開いた応答
     * @param  array<int, string>  $actions  出るはずのボタンの打刻の種類（AttendanceRecord の ACTION_ の定数）
     * @return void 返す値はない
     */
    private function assertOnlyButtons(TestResponse $response, array $actions): void
    {
        collect(AttendanceRecord::ACTIONS)->each(fn (string $action): TestResponse => in_array($action, $actions, true)
            ? $response->assertSee('value="'.$action.'"', false)
            : $response->assertDontSee('value="'.$action.'"', false));
        collect($actions)->each(fn (string $action): TestResponse => $response->assertSee('value="'.$action.'">'.self::BUTTON_LABELS[$action].'</button>', false));
    }
}
