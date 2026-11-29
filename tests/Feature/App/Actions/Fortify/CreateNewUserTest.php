<?php

namespace Tests\Feature\App\Actions\Fortify;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateNewUserTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が会員登録の値を送ると、create() が送った名前とメールでパスワードをハッシュ化した一般ユーザーを作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_is_created(): void
    {
        $response = $this->post('/register', [
            'name' => '山田太郎',
            'email' => 'yamada@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('users', 1);
        $user = User::where('email', 'yamada@example.com')->first();
        $this->assertSame('山田太郎', $user->name);
        $this->assertNotSame('password', $user->password);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertFalse($user->admin_status);
        $this->assertAuthenticatedAs($user);
    }
}
