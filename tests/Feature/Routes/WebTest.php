<?php

namespace Tests\Feature\Routes;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーが管理者のログインの画面を開くと、RedirectIfAuthenticated の handle() が AuthenticatedSessionController の create() より先に止め、勤怠登録の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_redirects_from_admin_login(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/login');

        $response->assertRedirect('/attendance');
    }

    /**
     * 同じメールアドレスと IP アドレスで管理者のログインを続けて誤ると、FortifyServiceProvider の boot() で決めた回数の制限を超えた送信に回数の超過の応答を返すことを確かめる。
     * 1分に5回までの制限を超えたところが分かるように、違うパスワードでのログインを6回送る。
     *
     * @return void 返す値はない
     */
    public function test_admin_login_is_rate_limited(): void
    {
        User::factory()->create(['admin_status' => true, 'email' => 'admin@example.com']);
        Collection::times(4, fn (): TestResponse => $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'wrongpass',
        ]));

        $fifthResponse = $this->from('/admin/login')->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrongpass']);
        $sixthResponse = $this->from('/admin/login')->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrongpass']);

        $sixthResponse->assertStatus(429);
        $fifthResponse->assertRedirect('/admin/login');
    }

    /**
     * ログインしている管理者が管理者のログインを送ると、RedirectIfAuthenticated の handle() が AuthenticatedSessionController の store() より先に止め、管理者の勤怠一覧の画面に移ることを確かめる。
     * ログインの確かめより先に止めることが分かるように、登録したものと違うパスワードを送る。
     *
     * @return void 返す値はない
     */
    public function test_admin_redirects_from_admin_login_post(): void
    {
        $admin = User::factory()->create(['admin_status' => true, 'email' => 'admin@example.com', 'password' => 'password']);

        $response = $this->actingAs($admin)->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrongpass']);

        $response->assertRedirect('/admin/attendance/list');
    }

    /**
     * 一般ユーザーが管理者のログアウトを送ると、EnsureUserIsAdmin の handle() が AuthenticatedSessionController の destroy() より先に止め、禁止の応答を返し、ログインしたままになることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_stays_logged_in_on_admin_logout(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/admin/logout');

        $response->assertForbidden();
        $this->assertAuthenticatedAs($user);
    }

    /**
     * 一般ユーザーが管理者の勤怠一覧を開くと、EnsureUserIsAdmin の handle() が Admin\AttendanceController の index() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_admin_attendance_list(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/attendance/list');

        $response->assertForbidden();
    }

    /**
     * 一般ユーザーがスタッフ別勤怠一覧を開くと、EnsureUserIsAdmin の handle() が Admin\AttendanceController の staff() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_staff_attendance(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/attendance/staff/'.$user->id);

        $response->assertForbidden();
    }

    /**
     * 管理者がスタッフの番号が数字でないスタッフ別勤怠一覧を開くと、whereNumber() がルートに当てず、見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_non_numeric_staff_id_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/abc');

        $response->assertNotFound();
    }

    /**
     * 一般ユーザーがスタッフの日ごとの勤怠詳細を開くと、EnsureUserIsAdmin の handle() が Admin\AttendanceController の showDate() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_on_staff_date(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-02');

        $response->assertForbidden();
    }

    /**
     * 管理者がスタッフの番号が数字でないスタッフの日ごとの勤怠詳細を開くと、whereNumber() がルートに当てず、見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_non_numeric_staff_id_returns_not_found_on_staff_date(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/abc/date/2026-06-02');

        $response->assertNotFound();
    }

    /**
     * 一般ユーザーがスタッフの日ごとの勤怠詳細に修正を送ると、EnsureUserIsAdmin の handle() が Admin\AttendanceController の updateDate() より先に止め、禁止の応答を返し、勤怠ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_cannot_create_on_staff_date(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/admin/attendance/staff/'.$user->id.'/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 管理者がスタッフの番号が数字でないスタッフの日ごとの勤怠詳細に修正を送ると、whereNumber() がルートに当てず、見つからない応答を返し、勤怠ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_non_numeric_staff_id_returns_not_found_on_staff_date_post(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->post('/admin/attendance/staff/abc/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 一般ユーザーが勤怠の CSV の出力を送ると、EnsureUserIsAdmin の handle() が Admin\AttendanceController の export() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_on_export(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/export', ['user_id' => $user->id, 'year_month' => '2026-06']);

        $response->assertForbidden();
    }

    /**
     * 管理者がない番号の勤怠を管理者の勤怠詳細で開くと、Admin\AttendanceController の show() を呼ぶ前のルートモデルバインディングが見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_admin_attendance(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/admin/attendance/999');

        $response->assertNotFound();
    }

    /**
     * 一般ユーザーが自分の勤怠を管理者の勤怠詳細で開くと、EnsureUserIsAdmin の handle() が Admin\AttendanceController の show() より先に止め、禁止の応答を返すことを確かめる。
     * 勤怠の持ち主でないために止まったのではないと分かるように、開く勤怠を自分の勤怠にする。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_admin_attendance_detail(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/admin/attendance/'.$attendanceRecord->id);

        $response->assertForbidden();
    }

    /**
     * 管理者が管理者の勤怠詳細の URL を開くと、Admin\AttendanceController の show() が管理者の勤怠詳細の画面にその勤怠の値を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_attendance_route_shows_admin_detail(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($admin)->get('/admin/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('value="09:00"', false);
        $response->assertSee('value="18:00"', false);
        $response->assertViewIs('admin.admin-detail');
    }

    /**
     * 一般ユーザーが番号が数字でない管理者の勤怠詳細を開くと、whereNumber() が EnsureUserIsAdmin の handle() より先にルートに当てず、見つからない応答を返すことを確かめる。
     * EnsureUserIsAdmin の handle() より先に止めることが分かるように、開く人を EnsureUserIsAdmin の handle() が止める一般ユーザーにする。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_not_found_for_non_numeric_admin_attendance(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/attendance/abc');

        $response->assertNotFound();
    }

    /**
     * 一般ユーザーがスタッフ一覧を開くと、EnsureUserIsAdmin の handle() が StaffController の index() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_staff_list(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/admin/staff/list');

        $response->assertForbidden();
    }

    /**
     * 一般ユーザーが自分の申請を修正申請承認の画面で開くと、EnsureUserIsAdmin の handle() が Admin\ApplicationController の show() より先に止め、禁止の応答を返すことを確かめる。
     * 申請の持ち主でないために止まったのではないと分かるように、開く申請を自分の申請にする。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_forbidden_admin_application_detail(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertForbidden();
    }

    /**
     * 一般ユーザーが番号が数字でない修正申請承認の画面を開くと、whereNumber() が EnsureUserIsAdmin の handle() より先にルートに当てず、見つからない応答を返すことを確かめる。
     * EnsureUserIsAdmin の handle() より先に止めることが分かるように、開く人を EnsureUserIsAdmin の handle() が止める一般ユーザーにする。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_not_found_for_non_numeric_approve(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/approve/abc');

        $response->assertNotFound();
    }

    /**
     * 一般ユーザーが自分の申請の承認を送ると、EnsureUserIsAdmin の handle() が Admin\ApplicationController の approve() より先に止め、禁止の応答を返し、申請と勤怠が変わらないことを確かめる。
     * 承認されれば勤怠が変わって誤りが分かるように、申請の出勤と退勤を勤怠と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_user_cannot_approve(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'new_clock_in' => '08:30:00', 'new_clock_out' => '18:30:00']);

        $response = $this->actingAs($user)->post('/stamp_correction_request/approve/'.$application->id);

        $response->assertForbidden();
        $this->assertDatabaseHas('applications', ['id' => $application->id, 'is_approved' => false]);
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
    }

    /**
     * 一般ユーザーが番号が数字でない申請の承認を送ると、whereNumber() が EnsureUserIsAdmin の handle() より先にルートに当てず、見つからない応答を返すことを確かめる。
     * EnsureUserIsAdmin の handle() より先に止めることが分かるように、送る人を EnsureUserIsAdmin の handle() が止める一般ユーザーにする。
     *
     * @return void 返す値はない
     */
    public function test_user_gets_not_found_for_non_numeric_approve_post(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/stamp_correction_request/approve/abc');

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が勤怠登録の画面を開くと、AttendanceController の index() より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_attendance_page(): void
    {
        $response = $this->get('/attendance');

        $response->assertRedirect('/login');
    }

    /**
     * 管理者が勤怠登録の画面を開くと、EnsureUserIsGeneral の handle() が AttendanceController の index() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_cannot_open_attendance_page(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance');

        $response->assertForbidden();
    }

    /**
     * メール認証がまだの一般ユーザーが勤怠登録の画面を開くと、EnsureEmailIsVerified の handle() が AttendanceController の index() より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_attendance_page(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertRedirect('/email/verify');
    }

    /**
     * ログインしていない人が出勤の打刻を送ると、AttendanceController の store() より先に Authenticate が止め、勤怠を作らずに redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_stamp(): void
    {
        $response = $this->post('/attendance', ['action' => 'clock_in']);

        $response->assertRedirect('/login');
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 管理者が出勤の打刻を送ると、EnsureUserIsGeneral の handle() が AttendanceController の store() より先に止め、勤怠を作らずに禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_cannot_stamp(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->post('/attendance', ['action' => 'clock_in']);

        $response->assertForbidden();
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * メール認証がまだの一般ユーザーが出勤の打刻を送ると、EnsureEmailIsVerified の handle() が AttendanceController の store() より先に止め、勤怠を作らずにメール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_cannot_stamp(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/attendance', ['action' => 'clock_in']);

        $response->assertRedirect('/email/verify');
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * ログインしていない人が勤怠一覧の画面を開くと、AttendanceController の list() より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_attendance_list(): void
    {
        $response = $this->get('/attendance/list');

        $response->assertRedirect('/login');
    }

    /**
     * 管理者が勤怠一覧の画面を開くと、EnsureUserIsGeneral の handle() が AttendanceController の list() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_attendance_list(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance/list');

        $response->assertForbidden();
    }

    /**
     * メール認証がまだの一般ユーザーが勤怠一覧の画面を開くと、EnsureEmailIsVerified の handle() が AttendanceController の list() より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_attendance_list(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertRedirect('/email/verify');
    }

    /**
     * 一般ユーザーがない番号の勤怠を勤怠詳細の別名の URL で開くと、AttendanceController の show() を呼ぶ前のルートモデルバインディングが見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_alias(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/detail/999');

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が勤怠詳細の別名の URL を開くと、AttendanceController の show() より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_on_alias(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertRedirect('/login');
    }

    /**
     * 管理者が勤怠詳細の別名の URL を開くと、EnsureUserIsGeneral の handle() が AttendanceController の show() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_on_alias(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($admin)->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertForbidden();
    }

    /**
     * 一般ユーザーが勤怠詳細の別名の URL を開くと、AttendanceController の show() が共通の URL と同じ勤怠詳細の画面にその勤怠の値を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_alias_route_shows_same_page(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('value="09:00"', false);
        $response->assertSee('value="18:00"', false);
        $response->assertViewIs('user.user-detail');
    }

    /**
     * 管理者が番号が数字でない勤怠詳細の別名の URL を開くと、whereNumber() が EnsureUserIsGeneral の handle() より先にルートに当てず、見つからない応答を返すことを確かめる。
     * EnsureUserIsGeneral の handle() より先に止めることが分かるように、開く人を EnsureUserIsGeneral の handle() が止める管理者にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_not_found_for_non_numeric_alias(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance/detail/abc');

        $response->assertNotFound();
    }

    /**
     * メール認証がまだの一般ユーザーが勤怠詳細の別名の URL を開くと、EnsureEmailIsVerified の handle() が AttendanceController の show() より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_on_alias(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertRedirect('/email/verify');
    }

    /**
     * ログインしていない人が勤怠がない日の勤怠詳細を開くと、AttendanceController の showDate() より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_on_date(): void
    {
        $response = $this->get('/attendance/date/2026-06-02');

        $response->assertRedirect('/login');
    }

    /**
     * 管理者が勤怠がない日の勤怠詳細を開くと、EnsureUserIsGeneral の handle() が AttendanceController の showDate() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_on_date(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance/date/2026-06-02');

        $response->assertForbidden();
    }

    /**
     * メール認証がまだの一般ユーザーが勤怠がない日の勤怠詳細を開くと、EnsureEmailIsVerified の handle() が AttendanceController の showDate() より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_on_date(): void
    {
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-02');

        $response->assertRedirect('/email/verify');
    }

    /**
     * ログインしていない人が勤怠がない日の修正申請を送ると、AttendanceController の updateDate() より先に Authenticate が止め、申請を作らずに redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_submit_on_date(): void
    {
        $response = $this->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertRedirect('/login');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 管理者が勤怠がない日の修正申請を送ると、EnsureUserIsGeneral の handle() が AttendanceController の updateDate() より先に止め、申請を作らずに禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_cannot_submit_on_date(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * メール認証がまだの一般ユーザーが勤怠がない日の修正申請を送ると、EnsureEmailIsVerified の handle() が AttendanceController の updateDate() より先に止め、申請を作らずにメール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_cannot_submit_on_date(): void
    {
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/attendance/date/2026-06-02', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻漏れのため',
        ]);

        $response->assertRedirect('/email/verify');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーがない番号の申請の詳細を開くと、ApplicationController の show() を呼ぶ前のルートモデルバインディングが見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_application_returns_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/application/999');

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が申請の詳細を開くと、ApplicationController の show() より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_application_detail(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->get('/application/'.$application->id);

        $response->assertRedirect('/login');
    }

    /**
     * 管理者が申請の詳細を開くと、EnsureUserIsGeneral の handle() が ApplicationController の show() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_application_detail(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($admin)->get('/application/'.$application->id);

        $response->assertForbidden();
    }

    /**
     * 管理者が番号が数字でない申請の詳細を開くと、whereNumber() が EnsureUserIsGeneral の handle() より先にルートに当てず、見つからない応答を返すことを確かめる。
     * EnsureUserIsGeneral の handle() より先に止めることが分かるように、開く人を EnsureUserIsGeneral の handle() が止める管理者にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_not_found_for_non_numeric_application(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/application/abc');

        $response->assertNotFound();
    }

    /**
     * メール認証がまだの一般ユーザーが申請の詳細を開くと、EnsureEmailIsVerified の handle() が ApplicationController の show() より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_application_detail(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertRedirect('/email/verify');
    }

    /**
     * ログインしていない人がマイ勤怠レポートの画面を開くと、ReportController の index() より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_report(): void
    {
        $response = $this->get('/attendance/report');

        $response->assertRedirect('/login');
    }

    /**
     * メール認証がまだの一般ユーザーがマイ勤怠レポートの画面を開くと、EnsureEmailIsVerified の handle() が ReportController の index() より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_report(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertRedirect('/email/verify');
    }

    /**
     * 管理者がマイ勤怠レポートの画面を開くと、EnsureUserIsGeneral の handle() が ReportController の index() より先に止め、禁止の応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_gets_forbidden_report(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/attendance/report');

        $response->assertForbidden();
    }

    /**
     * 管理者が共通の勤怠詳細の URL を開くと、$callByRole が Admin\AttendanceController の show() を呼び、管理者の勤怠詳細の画面にその勤怠の値を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_detail_values_are_shown_for_admin(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '在宅勤務のため',
        ]);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertViewIs('admin.admin-detail');
        $response->assertSee('value="山田太郎"', false);
        $response->assertSee('value="2026年"', false);
        $response->assertSee('value="6月1日"', false);
        $response->assertSee('value="09:00"', false);
        $response->assertSee('value="18:00"', false);
        $response->assertSee('value="12:00"', false);
        $response->assertSee('value="13:00"', false);
        $response->assertSee('在宅勤務のため');
        $response->assertSee('action="'.url('/attendance/'.$attendanceRecord->id).'"', false);
    }

    /**
     * 管理者が共通の勤怠詳細の URL に修正を送ると、$callByRole が Admin\AttendanceController の update() を呼び、申請を作らずに勤怠を書き換えることを確かめる。
     * 勤怠が書き換わったことが分かるように、送る出勤を今の勤怠と違う時刻にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_updates_record_directly_on_shared_route(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($admin)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '08:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertRedirect('/attendance/'.$attendanceRecord->id);
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'clock_in' => '08:30:00']);
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * 一般ユーザーが共通の勤怠詳細の URL を開くと、$callByRole が AttendanceController の show() を呼び、一般ユーザーの勤怠詳細の画面を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_opens_user_detail_on_shared_route(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertViewIs('user.user-detail');
    }

    /**
     * 管理者が共通の申請一覧の URL を開くと、$callByRole が Admin\ApplicationController の index() を呼び、管理者の申請一覧の画面を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_opens_admin_application_list_on_shared_route(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewIs('admin.admin-application-list');
    }

    /**
     * 一般ユーザーがない番号の勤怠を共通の勤怠詳細の URL で開くと、$callByRole を呼ぶ前のルートモデルバインディングが見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/attendance/999');

        $response->assertNotFound();
    }

    /**
     * ログインしていない人が共通の勤怠詳細の URL を開くと、$callByRole より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_attendance_detail(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->get('/attendance/'.$attendanceRecord->id);

        $response->assertRedirect('/login');
    }

    /**
     * ログインしていない人が番号が数字でない共通の勤怠詳細の URL を開くと、whereNumber() が Authenticate より先にルートに当てず、見つからない応答を返すことを確かめる。
     * Authenticate より先に止めることが分かるように、開く人を Authenticate が止めるログインしていない人にする。
     *
     * @return void 返す値はない
     */
    public function test_guest_gets_not_found_for_non_numeric_attendance(): void
    {
        $response = $this->get('/attendance/abc');

        $response->assertNotFound();
    }

    /**
     * メール認証がまだの一般ユーザーが共通の勤怠詳細の URL を開くと、EnsureEmailIsVerified の handle() が $callByRole より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_attendance_detail(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertRedirect('/email/verify');
    }

    /**
     * 一般ユーザーがない番号の勤怠に共通の勤怠詳細の URL で修正申請を送ると、$callByRole を呼ぶ前のルートモデルバインディングが見つからない応答を返し、申請ができないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_record_returns_not_found_on_update(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/attendance/999', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * ログインしていない人が共通の勤怠詳細の URL に修正申請を送ると、$callByRole より先に Authenticate が止め、申請を作らずに redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_cannot_apply(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertRedirect('/login');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * ログインしていない人が番号が数字でない共通の勤怠詳細の URL に修正申請を送ると、whereNumber() が Authenticate より先にルートに当てず、見つからない応答を返し、申請ができないことを確かめる。
     * Authenticate より先に止めることが分かるように、送る人を Authenticate が止めるログインしていない人にする。
     *
     * @return void 返す値はない
     */
    public function test_guest_gets_not_found_for_non_numeric_attendance_post(): void
    {
        $response = $this->post('/attendance/abc', [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * メール認証がまだの一般ユーザーが共通の勤怠詳細の URL に修正申請を送ると、EnsureEmailIsVerified の handle() が $callByRole より先に止め、申請を作らずにメール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_cannot_apply(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post('/attendance/'.$attendanceRecord->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩の打刻漏れのため',
        ]);

        $response->assertRedirect('/email/verify');
        $this->assertDatabaseCount('applications', 0);
    }

    /**
     * ログインしていない人が共通の申請一覧の URL を開くと、$callByRole より先に Authenticate が止め、redirectTo() が返すログインの画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login_application_list(): void
    {
        $response = $this->get('/stamp_correction_request/list');

        $response->assertRedirect('/login');
    }

    /**
     * メール認証がまだの一般ユーザーが共通の申請一覧の URL を開くと、EnsureEmailIsVerified の handle() が $callByRole より先に止め、メール認証の画面に移ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_unverified_user_redirects_to_verify_application_list(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertRedirect('/email/verify');
    }
}
