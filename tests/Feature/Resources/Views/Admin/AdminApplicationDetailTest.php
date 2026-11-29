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
     * 申請の休憩が1行（12:30〜13:30）なら、「〜」の数が出勤・退勤の行と休憩の行の2になることを確かめる。
     * 一般ユーザーの 2026-06-01 の承認待ちの申請の休憩が1行のときに、管理者が GET /stamp_correction_request/approve/{id} を送り、admin-application-detail.blade.php が追加用の空の休憩の行に「〜」を出さずに、200 で「〜」の数が2かを見る。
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
     * 申請の休憩が2行なら、見出しと項目名が並び、休憩の行の名前が「休憩」「休憩2」になり、追加用の行の名前が「休憩3」になることを確かめる。
     * 一般ユーザーの 2026-06-01 の承認待ちの申請の休憩が 12:00〜13:00 と 15:00〜15:15 のときに、管理者が GET /stamp_correction_request/approve/{id} を送り、admin-application-detail.blade.php が $index === 0 と count() === 0 で休憩の行と追加用の行の名前を分けて、200 で見出し「勤怠詳細」、「名前」「日付」「出勤・退勤」「休憩」、12:00、「休憩2」、15:00、「休憩3」、「備考」がこの順に出て、「〜」の数が3で、休憩の欄と備考の欄に readonly が付くかを見る。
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
     * 申請の休憩がないなら、追加用の行の名前が番号のない「休憩」になることを確かめる。
     * 一般ユーザーの 2026-06-01 の承認待ちの申請の休憩が0行のときに、管理者が GET /stamp_correction_request/approve/{id} を送り、admin-application-detail.blade.php が count() === 0 で追加用の行の名前を分けて、200 で「出勤・退勤」「休憩」「備考」がこの順に出て、「休憩2」が出ず、「〜」の数が1かを見る。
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
