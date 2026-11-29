<?php

namespace Tests\Feature\Resources\Views\Admin;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminDetailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 開いた勤怠が保存した勤怠（一般ユーザーの 2026-06-01）なら、フォームの送り先が /attendance/{id} になり、見出し、項目名、ボタン、休憩の追加用の行の名前、名前と日付の欄の属性が出ることを確かめる。
     * 一般ユーザーの 2026-06-01 の休憩のない勤怠があるときに、管理者が GET /attendance/{id} を送り、admin-detail.blade.php が $attendanceRecord['id'] があるかで action を分けて、200 で admin.admin-detail のフォームの送り先が /attendance/{id} で、見出し「勤怠詳細」と、項目名「名前」「日付」「出勤・退勤」「休憩」「備考」とボタン「修正」がこの順に出て、追加用の空の行の名前が「休憩」で、「休憩2」が出ず、名前と日付の欄に readonly が付くかを見る。
     *
     * @return void 返す値はない
     */
    public function test_form_posts_to_record(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder(['勤怠詳細', '名前', '日付', '出勤・退勤', '休憩', '備考', '修正']);
        $response->assertSee('action="'.url('/attendance/'.$attendanceRecord->id).'"', false);
        $this->assertMatchesRegularExpression('#name="name" value="[^"]*"\s+readonly>#', $response->getContent());
        $response->assertSee('type="text" value="2026年" readonly>', false);
        $response->assertSee('name="new_date" value="6月1日" readonly>', false);
        $this->assertMatchesRegularExpression('#<label class="form__header">休憩</label>\s*<div class="form__input-group">\s*<input class="form__input" type="text" name="new_break_in\[0\]" value="">#', $response->getContent());
        $response->assertDontSee('休憩2');
        $response->assertViewIs('admin.admin-detail');
    }

    /**
     * 開いた勤怠が勤怠がない日の空の勤怠（一般ユーザーの 2026-06-02）なら、フォームの送り先が /admin/attendance/staff/{id}/date/2026-06-02 になることを確かめる。
     * 一般ユーザーの 2026-06-02 の勤怠がないときに、管理者が 2026-06-03 に GET /admin/attendance/staff/{id}/date/2026-06-02 を送り、admin-detail.blade.php が $attendanceRecord['id'] があるかで action を分けて、200 で admin.admin-detail のフォームの送り先が同じ URL かを見る。
     *
     * @return void 返す値はない
     */
    public function test_form_posts_to_staff_date(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));

        $response = $this->actingAs($admin)->get('/admin/attendance/staff/'.$user->id.'/date/2026-06-02');

        $response->assertOk();
        $response->assertSee('action="'.url('/admin/attendance/staff/'.$user->id.'/date/2026-06-02').'"', false);
        $response->assertViewIs('admin.admin-detail');
    }

    /**
     * 勤怠の休憩が1行（12:00〜13:00）なら、「〜」の数が出勤・退勤の行と休憩の行の2になることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠の休憩が1行のときに、管理者が GET /attendance/{id} を送り、admin-detail.blade.php が追加用の空の休憩の行に「〜」を出さずに、200 で「〜」の数が2かを見る。
     *
     * @return void 返す値はない
     */
    public function test_tilde_is_not_shown_in_empty_break_row(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $this->assertSame(2, substr_count($response->getContent(), '〜'));
    }

    /**
     * 出勤・退勤と備考を空にして送ってエラーで戻ったなら、出勤・退勤と備考のエラーの文言がそれぞれの欄の後に出ることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠に、管理者が POST /attendance/{id} で出勤・退勤と備考を空にして送ってエラーで戻った後に GET /attendance/{id} を送り、admin-detail.blade.php が @error('new_clock_in')、@error('new_clock_out')、@error('comment') の文言を出して、200 で出勤・退勤の欄の後に「出勤時間を入力してください」「退勤時間を入力してください」、休憩の欄の後に備考の欄、その後に「備考を記入してください」がこの順に出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_clock_and_comment_errors_are_shown_under_rows(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($admin)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, ['new_clock_in' => '', 'new_clock_out' => '', 'comment' => '']);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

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
     * 休憩の戻りを退勤より後にして送ってエラーで戻ったなら、休憩の戻りのエラーの文言がその休憩の欄の後に出ることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠に、管理者が POST /attendance/{id} で出勤 09:00、退勤 18:00、休憩 12:00〜19:00 を送ってエラーで戻った後に GET /attendance/{id} を送り、admin-detail.blade.php が @error('new_break_out.n') の文言を出して、200 で1行目の休憩の欄の後に「休憩時間もしくは退勤時間が不適切な値です」が出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_break_out_error_is_shown_under_break_row(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->actingAs($admin)
            ->from('/attendance/'.$attendanceRecord->id)
            ->post('/attendance/'.$attendanceRecord->id, [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['19:00'],
                'comment' => '打刻の時刻を誤ったため',
            ]);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder(['name="new_break_out[0]"', '休憩時間もしくは退勤時間が不適切な値です', 'name="new_break_in[1]"'], false);
    }

    /**
     * 勤怠の休憩が2行なら、休憩の行の名前が「休憩」「休憩2」になり、追加用の行の名前が「休憩3」になることを確かめる。
     * 一般ユーザーの 2026-06-01 の勤怠の休憩が 12:00〜13:00 と 15:00〜15:15 のときに、管理者が GET /attendance/{id} を送り、admin-detail.blade.php が $index === 0 で休憩の行の名前を分けて、200 で「休憩」、new_break_in[0] の 12:00、「休憩2」、new_break_in[1] の 15:00、「休憩3」、空の new_break_in[2] がこの順に出て、「〜」の数が3かを見る。
     *
     * @return void 返す値はない
     */
    public function test_break_labels_are_numbered(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);

        $response = $this->actingAs($admin)->get('/attendance/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertSeeInOrder([
            '<label class="form__header">休憩</label>',
            'name="new_break_in[0]"',
            'value="12:00"',
            '<label class="form__header">休憩2</label>',
            'name="new_break_in[1]"',
            'value="15:00"',
            '<label class="form__header">休憩3</label>',
            'name="new_break_in[2]" value=""',
        ], false);
        $this->assertSame(3, substr_count($response->getContent(), '〜'));
    }
}
