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
     * 開いた勤怠が保存した勤怠（自分の 2026-06-01）なら、フォームの送り先が /attendance/{id} になり、見出し、項目名、ボタン、休憩の追加用の行の名前、名前と日付の欄の属性が出ることを確かめる。
     * 自分の 2026-06-01 の休憩のない勤怠があるときに、一般ユーザーが GET /attendance/{id} を送り、user-detail.blade.php が $data['id'] があるかで action を分けて、200 で user.user-detail のフォームの送り先が /attendance/{id} で、見出し「勤怠詳細」と、項目名「名前」「日付」「出勤・退勤」「休憩」「備考」とボタン「修正」がこの順に出て、追加用の空の行の名前が「休憩」で、「休憩2」が出ず、名前と日付の欄に readonly が付くかを見る。
     *
     * @return void 返す値はない
     */
    public function test_form_posts_to_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSee('action="'.url('/attendance/'.$attendanceRecord->id).'"', false);
        $response->assertSeeInOrder(['勤怠詳細', '名前', '日付', '出勤・退勤', '休憩', '備考', '修正']);
        $this->assertMatchesRegularExpression('#<label class="form__header">休憩</label>\s*<div class="form__input-group">\s*<input class="form__input" type="text" name="new_break_in\[0\]" value="">#', $response->getContent());
        $response->assertDontSee('休憩2');
        $this->assertMatchesRegularExpression('#name="name" value="[^"]*"\s+readonly>#', $response->getContent());
        $response->assertSee('type="text" value="2026年" readonly>', false);
        $response->assertSee('name="new_date" value="6月1日" readonly>', false);
        $response->assertViewIs('user.user-detail');
    }

    /**
     * 開いた勤怠が勤怠がない日の空の勤怠（自分の 2026-06-02）なら、フォームの送り先が /attendance/date/2026-06-02 になり、休憩の行が追加用の空の行だけになることを確かめる。
     * 自分の 2026-06-02 の勤怠がないときに、一般ユーザーが 2026-06-03 に GET /attendance/date/2026-06-02 を送り、user-detail.blade.php が $data['id'] があるかで action を分けて、200 で user.user-detail のフォームの送り先が同じ URL で、名前「休憩」の new_break_in[0] と new_break_out[0] が空で出て、new_break_in[1] が出ないかを見る。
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
     * 申請の is_approved が false なら、「承認待ちのため修正はできません。」が出て「承認済みの申請です。」が出ず、閲覧のみの見出し、項目名、欄の属性が出ることを確かめる。
     * 自分の 2026-06-01 の休憩のない承認待ちの申請（出勤 08:30、退勤 18:30）があるときに、一般ユーザーが GET /application/{id} を送り、user-detail.blade.php が is_approved で文を分けて、200 で「承認待ちのため修正はできません。」が出て、「承認済みの申請です。」が出ず、見出し「勤怠詳細」と、項目名「名前」「日付」「出勤・退勤」「備考」がこの順に出て、「休憩」の行が出ず、名前、日付、時刻の欄と備考の欄に readonly が付くかを見る。
     *
     * @return void 返す値はない
     */
    public function test_pending_application_message_is_shown(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($user)->get('/application/'.$application->id);

        $response->assertOk();
        $response->assertSee('承認待ちのため修正はできません。');
        $response->assertDontSee('承認済みの申請です。');
        $response->assertSeeInOrder(['勤怠詳細', '名前', '日付', '出勤・退勤', '備考']);
        $response->assertDontSee('<label class="form__header">休憩</label>', false);
        $this->assertMatchesRegularExpression('#form__input--name readonly" type="text" value="[^"]*"\s+readonly>#', $response->getContent());
        $response->assertSee('class="form__input readonly" type="text" value="2026年" readonly>', false);
        $response->assertSee('class="form__input readonly" type="text" value="6月1日" readonly>', false);
        $response->assertSee('class="form__input readonly" type="text" value="08:30" readonly>', false);
        $response->assertSee('class="form__input readonly" type="text" value="18:30" readonly>', false);
        $response->assertSee('<textarea class="form__textarea readonly" readonly>', false);
    }

    /**
     * 申請の is_approved が true なら、「承認済みの申請です。」が出て「承認待ちのため修正はできません。」が出ないことを確かめる。
     * 自分の 2026-06-01 の承認済みの申請があるときに、一般ユーザーが GET /application/{id} を送り、user-detail.blade.php が is_approved で文を分けて、200 で「承認済みの申請です。」が出て、「承認待ちのため修正はできません。」が出ないかを見る。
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
     * 勤怠の休憩が1行（12:00〜13:00）なら、「〜」の数が出勤・退勤の行と休憩の行の2になることを確かめる。
     * 自分の 2026-06-01 の勤怠の休憩が1行のときに、一般ユーザーが GET /attendance/{id} を送り、user-detail.blade.php が追加用の空の休憩の行に「〜」を出さずに、200 で「〜」の数が2かを見る。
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
     * 出勤・退勤と備考を空にして送ってエラーで戻ったなら、出勤・退勤と備考のエラーの文言がそれぞれの欄の後に出ることを確かめる。
     * 一般ユーザーが自分の 2026-06-01 の勤怠に POST /attendance/{id} で出勤・退勤と備考を空にして送ってエラーで戻った後に GET /attendance/{id} を送り、user-detail.blade.php が @error('new_clock_in')、@error('new_clock_out')、@error('comment') の文言を出して、200 で出勤・退勤の欄の後に「出勤時間を入力してください」「退勤時間を入力してください」、休憩の欄の後に備考の欄、その後に「備考を記入してください」がこの順に出るかを見る。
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
     * 休憩の入りを出勤より前にして送ってエラーで戻ったなら、休憩の入りのエラーの文言がその休憩の欄の後に出ることを確かめる。
     * 一般ユーザーが自分の 2026-06-01 の勤怠に POST /attendance/{id} で出勤 09:00、退勤 18:00、休憩 08:00〜13:00 を送ってエラーで戻った後に GET /attendance/{id} を送り、user-detail.blade.php が @error('new_break_in.n') の文言を出して、200 で1行目の休憩の欄の後に「休憩時間が不適切な値です」が出るかを見る。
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
     * 休憩の戻りを退勤より後にして送ってエラーで戻ったなら、休憩の戻りのエラーの文言がその休憩の欄の後に出ることを確かめる。
     * 一般ユーザーが自分の 2026-06-01 の勤怠に POST /attendance/{id} で出勤 09:00、退勤 18:00、休憩 12:00〜19:00 を送ってエラーで戻った後に GET /attendance/{id} を送り、user-detail.blade.php が @error('new_break_out.n') の文言を出して、200 で1行目の休憩の欄の後に「休憩時間もしくは退勤時間が不適切な値です」が出るかを見る。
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
     * 閲覧のみの画面で申請の休憩が2行なら、休憩の行の名前が「休憩」「休憩2」になり、追加用の行が出ないことを確かめる。
     * 自分の 2026-06-01 の承認待ちの申請の休憩が 12:00〜13:00 と 15:00〜15:15 のときに、一般ユーザーが GET /application/{id} を送り、user-detail.blade.php が $index === 0 で閲覧のみの休憩の行の名前を分けて、200 で「休憩」、12:00、「休憩2」、15:00、「備考」がこの順に出て、「休憩3」が出ないかを見る。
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
     * 保存した備考は、直せる備考の欄の中身に出ることを確かめる。
     * 自分の 2026-06-01 の勤怠の備考が「在宅勤務のため」のときに、一般ユーザーが GET /attendance/{id} を送り、user-detail.blade.php が備考を textarea の中身に置いて、200 で直せる備考の欄の中身が「在宅勤務のため」かを見る。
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
     * 申請の備考は、読み取りの備考の欄の中身に出ることを確かめる。
     * 自分の 2026-06-01 の承認待ちの申請の備考が「打刻の時刻を誤ったため」のときに、一般ユーザーが GET /application/{id} を送り、user-detail.blade.php が申請の備考を読み取りの textarea の中身に置いて、200 で読み取りの備考の欄の中身が「打刻の時刻を誤ったため」かを見る。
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
