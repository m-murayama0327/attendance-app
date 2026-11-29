<?php

namespace Tests\Feature\Resources\Views\Admin;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminApplicationListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 申請の date がその日の勤怠がない日（2026-06-01）でも、「2026/06/01」が出ることを確かめる。
     * 一般ユーザー「山田太郎」の勤怠がない 2026-06-01 の承認待ちの申請があるときに、管理者が GET /stamp_correction_request/list を送り、admin-application-list.blade.php が申請の date を「Y/m/d」で出して、200 で名前の後に「2026/06/01」が出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_application_for_day_without_record_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertSeeInOrder(['山田太郎', '2026/06/01']);
    }

    /**
     * 承認済みの申請の date がその日の勤怠がない日（2026-06-01）でも、承認済みの表に「2026/06/01」が出ることを確かめる。
     * 一般ユーザー「山田太郎」の勤怠がない 2026-06-01 の承認済みの申請があるときに、管理者が GET /stamp_correction_request/list を送り、admin-application-list.blade.php が申請の date を「Y/m/d」で出して、200 で承認済みの表で名前の後に「2026/06/01」が出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_approved_application_for_day_without_record_is_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01', 'is_approved' => true]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $approvedTable = Str::after($response->getContent(), 'id="content2"');
        $this->assertMatchesRegularExpression('#山田太郎.*2026/06/01#s', $approvedTable);
    }

    /**
     * 承認待ちの申請があるなら、見出し、タブ、2つの表の見出しが出て、承認待ちの表の全部の列と「詳細」のリンクが出ることを確かめる。
     * 一般ユーザー「山田太郎」の承認待ちの申請（2026-06-01、備考「打刻の時刻を誤ったため」、created_at 2026-06-02 10:00）があるときに、管理者が GET /stamp_correction_request/list を送り、admin-application-list.blade.php が見出し、タブ、2つの表の見出しと行を出して、200 で見出し「申請一覧」、タブの文字「承認待ち」「承認済み」（「承認待ち」の入力に checked）、2つの表の見出し「状態」「名前」「対象日時」「申請理由」「申請日時」「詳細」が出て、承認待ちの表に「承認待ち」、「山田太郎」、「2026/06/01」、「打刻の時刻を誤ったため」、「2026/06/02」、文字「詳細」の /stamp_correction_request/approve/{id} のリンクがこの順に出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_pending_row_values_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'comment' => '打刻の時刻を誤ったため',
            'created_at' => '2026-06-02 10:00:00',
        ]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertSee('<h1 class="content__header--item">申請一覧</h1>', false);
        $response->assertSeeInOrder(['for="tab1">承認待ち</label>', 'for="tab2">承認済み</label>'], false);
        $response->assertSee('id="tab1" type="radio" name="tab_item" checked>', false);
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
        $this->assertMatchesRegularExpression(
            '#承認待ち.*山田太郎.*2026/06/01.*打刻の時刻を誤ったため.*2026/06/02.*'.preg_quote('href="'.url('/stamp_correction_request/approve/'.$application->id).'">詳細</a>', '#').'#s',
            $pendingTable
        );
    }

    /**
     * 承認済みの申請があるなら、承認済みの表に状態、名前、対象日、申請理由、申請日、「詳細」のリンクがこの順に出ることを確かめる。
     * 一般ユーザー「山田太郎」の承認済みの申請（2026-06-01、備考「打刻の時刻を誤ったため」、created_at 2026-06-02 10:00）があるときに、管理者が GET /stamp_correction_request/list を送り、admin-application-list.blade.php が承認済みの表の行を出して、200 で承認済みの表に「承認済み」、「山田太郎」、「2026/06/01」、「打刻の時刻を誤ったため」、「2026/06/02」、文字「詳細」の /stamp_correction_request/approve/{id} のリンクがこの順に出るかを見る。
     *
     * @return void 返す値はない
     */
    public function test_approved_row_values_are_shown(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false, 'name' => '山田太郎']);
        $application = Application::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'comment' => '打刻の時刻を誤ったため',
            'is_approved' => true,
            'created_at' => '2026-06-02 10:00:00',
        ]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $approvedTable = Str::after($response->getContent(), 'id="content2"');
        $this->assertMatchesRegularExpression(
            '#承認済み.*山田太郎.*2026/06/01.*打刻の時刻を誤ったため.*2026/06/02.*'.preg_quote('href="'.url('/stamp_correction_request/approve/'.$application->id).'">詳細</a>', '#').'#s',
            $approvedTable
        );
    }
}
