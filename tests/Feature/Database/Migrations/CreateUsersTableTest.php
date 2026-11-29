<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateUsersTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * admin_status を渡さずにユーザーを作ると、up() が admin_status に既定の false を入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_admin_status_defaults_to_false(): void
    {
        $user = User::factory()->create();

        $user = $user->fresh();

        $this->assertFalse($user->admin_status);
    }
}
