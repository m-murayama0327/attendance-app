<?php

namespace Tests\Feature\Resources\Views\User;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserDetailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザーが保存した勤怠の勤怠詳細画面を開くと、user-detail.blade.php がフォームの送り先を勤怠の番号の URL にし、見出し、項目名、ボタン、休憩の追加用の行、読み取りだけの名前と日付の欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_form_posts_to_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder(['勤怠詳細', '名前', '日付', '出勤・退勤', '休憩', '備考', '修正']);
        $response->assertSee('action="'.url('/attendance/'.$attendanceRecord->id).'"', false);
        $this->assertMatchesRegularExpression('#name="name" value="[^"]*"\s+readonly>#', $response->getContent());
        $response->assertSee('type="text" value="2026年" readonly>', false);
        $response->assertSee('name="new_date" value="6月1日" readonly>', false);
        $this->assertMatchesRegularExpression('#<label class="form__header">休憩</label>\s*<div class="form__input-group">\s*<input class="form__input" type="text" name="new_break_in\[0\]" value="">#', $response->getContent());
        $response->assertDontSee('休憩2');
        $response->assertViewIs('user.user-detail');
    }

    /**
     * 一般ユーザーが勤怠がない日の勤怠詳細画面を開くと、user-detail.blade.php がフォームの送り先を日付の URL にし、休憩の行を追加用の空の行だけにすることを確かめる。
     * 勤怠がない日の勤怠詳細画面は今日より前の日しか開けないため、今の日時を開く日の翌日にする。
     *
     * @return void 返す値はない
     */
    public function test_form_posts_to_date(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/date/2026-06-02');

        $response->assertOk();
        $response->assertSee('action="'.url('/attendance/date/2026-06-02').'"', false);
        $this->assertMatchesRegularExpression('#<label class="form__header">休憩</label>\s*<div class="form__input-group">\s*<input class="form__input" type="text" name="new_break_in\[0\]" value="">#', $response->getContent());
        $response->assertSee('name="new_break_out[0]" value=""', false);
        $response->assertDontSee('name="new_break_in[1]"', false);
        $response->assertViewIs('user.user-detail');
    }

    /**
     * 一般ユーザーが承認待ちの申請を開くと、user-detail.blade.php が承認待ちの文を出して承認済みの文を出さず、閲覧のみの見出し、項目名、読み取りだけの欄を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_pending_application_message_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertOk();
        $response->assertSeeInOrder(['勤怠詳細', '名前', '日付', '出勤・退勤', '備考']);
        $response->assertDontSee('<label class="form__header">休憩</label>', false);
        $this->assertMatchesRegularExpression('#form__input--name readonly" type="text" value="[^"]*"\s+readonly>#', $response->getContent());
        $response->assertSee('class="form__input readonly" type="text" value="2026年" readonly>', false);
        $response->assertSee('class="form__input readonly" type="text" value="6月1日" readonly>', false);
        $response->assertSee('class="form__input readonly" type="text" value="08:30" readonly>', false);
        $response->assertSee('class="form__input readonly" type="text" value="18:30" readonly>', false);
        $response->assertSee('<textarea class="form__textarea readonly" readonly>', false);
        $response->assertSee('承認待ちのため修正はできません。');
        $response->assertDontSee('承認済みの申請です。');
    }

    /**
     * 一般ユーザーが承認済みの申請を開くと、user-detail.blade.php が承認済みの文を出して承認待ちの文を出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_approved_application_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'is_approved' => true]);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertOk();
        $response->assertSee('承認済みの申請です。');
        $response->assertDontSee('承認待ちのため修正はできません。');
    }

    /**
     * 休憩がある勤怠の勤怠詳細画面を開くと、user-detail.blade.php が追加用の空の休憩の行に入りと戻りの間の区切りの記号を出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_tilde_is_not_shown_in_empty_break_row(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $this->assertSame(2, substr_count($response->getContent(), '〜'));
    }

    /**
     * 出勤・退勤と備考を空にして送ってエラーで戻ると、user-detail.blade.php が出勤・退勤と備考のエラーの文言をそれぞれの欄の後に出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_clock_and_comment_errors_are_shown_under_rows(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, ['new_clock_in' => '', 'new_clock_out' => '', 'comment' => '']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder([
            'name="new_clock_out"',
            '出勤時間を入力してください',
            '退勤時間を入力してください',
            'name="new_break_in[0]"',
            'name="comment"',
            '備考を記入してください',
        ], false);
    }

    /**
     * 休憩の入りを出勤より前にして送ってエラーで戻ると、user-detail.blade.php が休憩の入りのエラーの文言をその休憩の欄の後に出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_in_error_is_shown_under_break_row(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['08:00'],
                'new_break_out' => ['13:00'],
                'comment' => '打刻の時刻を誤ったため',
            ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder(['name="new_break_out[0]"', '休憩時間が不適切な値です', 'name="new_break_in[1]"'], false);
    }

    /**
     * 休憩の戻りを退勤より後にして送ってエラーで戻ると、user-detail.blade.php が休憩の戻りのエラーの文言をその休憩の欄の後に出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_out_error_is_shown_under_break_row(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($user)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['19:00'],
                'comment' => '打刻の時刻を誤ったため',
            ]);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder(['name="new_break_out[0]"', '休憩時間もしくは退勤時間が不適切な値です', 'name="new_break_in[1]"'], false);
    }

    /**
     * 閲覧のみの画面で申請の休憩が2行あると、user-detail.blade.php が2行目からの休憩の行の名前に番号を付け、追加用の行を出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_break_labels_are_numbered_in_read_only_form(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertOk();
        $response->assertSeeInOrder([
            '<label class="form__header">休憩</label>',
            'value="12:00"',
            '<label class="form__header">休憩2</label>',
            'value="15:00"',
            '<label class="form__header">備考</label>',
        ], false);
        $response->assertDontSee('休憩3');
    }

    /**
     * 保存した勤怠の勤怠詳細画面を開くと、user-detail.blade.php が保存した備考を直せる備考の欄の中身に出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_saved_comment_is_shown_in_textarea(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'comment' => '在宅勤務のため']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('<textarea class="form__textarea" id="comment" name="comment">在宅勤務のため</textarea>', false);
    }

    /**
     * 申請を開くと、user-detail.blade.php が申請の備考を読み取りだけの備考の欄の中身に出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_comment_is_shown_in_readonly_textarea(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'comment' => '打刻の時刻を誤ったため']);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertOk();
        $response->assertSee('<textarea class="form__textarea readonly" readonly>打刻の時刻を誤ったため</textarea>', false);
    }
}
