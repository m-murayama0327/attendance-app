<?php

namespace Tests\Feature\Resources\Views\Admin;

use App\Models\Application;
use App\Models\ProposalBreak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminApplicationDetailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者が休憩のある申請の詳細を開くと、admin-application-detail.blade.php が追加用の空の休憩の行に入りと戻りの間の区切りの記号を出さないことを確かめる。
     * 追加用の行にも「〜」を出す誤りが「〜」の数で分かるように、休憩を1行だけ置く。
     *
     * @return void 返す値はない
     */
    public function test_tilde_is_not_shown_in_empty_break_row(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:30:00', 'break_out' => '13:30:00']);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $this->assertSame(2, substr_count($response->getContent(), '〜'));
    }

    /**
     * 管理者が休憩が複数ある申請の詳細を開くと、admin-application-detail.blade.php が休憩の行と追加用の行の名前に2行目から番号を付けて出すことを確かめる。
     * 2行目の名前と追加用の行の番号が分かるように、休憩を2行置く。
     *
     * @return void 返す値はない
     */
    public function test_break_labels_are_numbered(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '15:00:00', 'break_out' => '15:15:00']);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $response->assertSeeInOrder([
            '勤怠詳細',
            '名前',
            '日付',
            '出勤・退勤',
            '<label class="applied-form__header">休憩</label>',
            'value="12:00"',
            '<label class="applied-form__header">休憩2</label>',
            'value="15:00"',
            '<label class="applied-form__header">休憩3</label>',
            '<label class="applied-form__header">備考</label>',
        ], false);
        $this->assertSame(3, substr_count($response->getContent(), '〜'));
        $response->assertSee('value="12:00" readonly', false);
        $response->assertSee('name="comment" readonly', false);
    }

    /**
     * 管理者が休憩のない申請の詳細を開くと、admin-application-detail.blade.php が追加用の行の名前を番号を付けずに出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_break_row_is_labeled_without_number(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $response->assertSeeInOrder([
            '<label class="applied-form__header">出勤・退勤</label>',
            '<label class="applied-form__header">休憩</label>',
            '<label class="applied-form__header">備考</label>',
        ], false);
        $response->assertDontSee('休憩2');
        $this->assertSame(1, substr_count($response->getContent(), '〜'));
    }
}
