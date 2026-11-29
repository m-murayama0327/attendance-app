<?php

namespace Tests\Feature\App\Providers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteServiceProviderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者が修正申請の承認画面を申請のない番号で開くと、boot() が URL の番号を申請として探し、見つからない応答を返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_missing_application_returns_not_found(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/999');

        $response->assertNotFound();
    }
}
