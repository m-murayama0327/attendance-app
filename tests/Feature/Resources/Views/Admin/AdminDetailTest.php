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
     * 管理者が保存した勤怠の詳細を開くと、admin-detail.blade.php がフォームの送り先をその勤怠の URL にし、見出し、項目名、ボタン、追加用の行の名前と欄の属性を出すことを確かめる。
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
     * 管理者が勤怠がない日の詳細を開くと、admin-detail.blade.php がフォームの送り先をその人とその日の URL にすることを確かめる。
     * 勤怠がない日の詳細は昨日までしか開けないため、開く日を表示する日の翌日にする。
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
     * 管理者が休憩のある勤怠の詳細を開くと、admin-detail.blade.php が追加用の空の休憩の行に入りと戻りの間の区切りの記号を出さないことを確かめる。
     * 追加用の行にも「〜」を出す誤りが「〜」の数で分かるように、休憩を1行だけ置く。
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
     * 出勤・退勤と備考を空にして送ってエラーで戻ると、admin-detail.blade.php が出勤・退勤と備考のエラーの文言をそれぞれの欄の後に出すことを確かめる。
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
     * 休憩の戻りを退勤より後にして送ってエラーで戻ると、admin-detail.blade.php が休憩の戻りのエラーの文言をその休憩の欄の後に出すことを確かめる。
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
     * 管理者が休憩が複数ある勤怠の詳細を開くと、admin-detail.blade.php が休憩の行と追加用の行の名前に2行目から番号を付けて出すことを確かめる。
     * 2行目の名前と追加用の行の番号が分かるように、休憩を2行置く。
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
