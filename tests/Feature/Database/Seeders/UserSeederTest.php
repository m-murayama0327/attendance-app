<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 空のデータベースで UserSeeder を流すと、run() が要件のログインの情報と役割でユーザーを作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_seeder_creates_required_users(): void
    {
        $this->seed(UserSeeder::class);

        $users = User::orderBy('id')->get();
        $this->assertSame(
            ['user1@example.com', 'user2@example.com', 'user3@example.com', 'user4@example.com', 'user5@example.com', 'user6@example.com', 'user7@example.com'],
            $users->pluck('email')->all()
        );
        $this->assertTrue($users->every(fn (User $user): bool => $user->email_verified_at !== null));
        $this->assertTrue($users->every(fn (User $user): bool => Hash::check('password', $user->password)));
        $this->assertSame(['user3@example.com'], $users->where('admin_status', true)->pluck('email')->values()->all());
        $this->assertSame(
            ['西 伶奈', '山田 太郎', '増田 一世', '山本 敬吉', '秋田 朋美', '中西 教夫'],
            $users->where('admin_status', false)->pluck('name')->values()->all()
        );
    }

    /**
     * UserSeeder を流した後に管理者がスタッフ一覧を開くと、run() が一般ユーザーをスタッフ一覧の画面に出す順で作ったことを確かめる。
     * スタッフ一覧はユーザーを作った順で並べるため、一般ユーザーの順をスタッフ一覧の画面で確かめる。
     *
     * @return void 返す値はない
     */
    public function test_seeded_users_are_listed(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('email', 'user3@example.com')->firstOrFail();

        $response = $this->actingAs($admin)->get('/admin/staff/list');

        $response->assertOk();
        $response->assertSeeInOrder(['西 伶奈', '山田 太郎', '増田 一世', '山本 敬吉', '秋田 朋美', '中西 教夫']);
    }
}
