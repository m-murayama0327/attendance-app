<?php

namespace Tests\Feature\Database\Factories;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ApplicationFactoryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * user_id と date を渡して申請を作ると、definition() が渡した値で既定の値を置き換え、既定の退勤を入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_factory_sets_user_date_and_clock_out(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'new_clock_out' => '18:30:00',
        ]);
    }

    /**
     * user_id だけを渡して申請を作ると、definition() が今日より前の決まった範囲の日付を入れ、範囲の両端の日も入れることを確かめる。
     * 範囲を1日ずらす誤りが分かるように、申請を50行作り、日付の一番前と一番後も確かめる。
     *
     * @return void 返す値はない
     */
    public function test_application_factory_date_is_before_today(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        $user = User::factory()->create(['admin_status' => false]);
        // 種を決めると毎回同じ日付の並びになる。種の 1 は、50行の中に範囲の両端の日が入る並びになるものを選んだ。
        fake()->seed(1);

        $applications = Application::factory()->count(50)->make(['user_id' => $user->id]);

        $this->assertTrue($applications->every(fn (Application $application): bool => $application->date >= '2026-05-16' && $application->date <= '2026-06-14'));
        $this->assertSame('2026-05-16', $applications->min('date'));
        $this->assertSame('2026-06-14', $applications->max('date'));
    }
}
