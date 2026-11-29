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
     * その人の勤怠がない日の承認待ちの申請があるときに管理者が申請一覧を開くと、admin-application-list.blade.php が申請の日付を出すことを確かめる。
     * 勤怠がある日も同じ式で出るため、勤怠を読む誤りが分かるように、申請の日付をその人の勤怠がない日にする。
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
     * その人の勤怠がない日の承認済みの申請があるときに管理者が申請一覧を開くと、admin-application-list.blade.php が承認済みの表に申請の日付を出すことを確かめる。
     * 勤怠がある日も同じ式で出るため、勤怠を読む誤りが分かるように、申請の日付をその人の勤怠がない日にする。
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
     * 承認待ちの申請があるときに管理者が申請一覧を開くと、admin-application-list.blade.php が見出し、タブ、2つの表の見出し、承認待ちの表の全部の列と詳細のリンクを順に出すことを確かめる。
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
     * 承認済みの申請があるときに管理者が申請一覧を開くと、admin-application-list.blade.php が承認済みの表の全部の列と詳細のリンクを順に出すことを確かめる。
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
