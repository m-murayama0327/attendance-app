<?php

namespace Tests\Feature\App\Http\Responses;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginResponseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログイン前に開こうとした画面があっても、一般ユーザーがログインすると、toResponse() が打刻画面に移すことを確かめる。
     * 開こうとした画面に移す誤りが移り先の違いで分かるように、ログイン前に開こうとする画面を打刻画面でない勤怠一覧にする。
     *
     * @return void 返す値はない
     */
    public function test_login_ignores_intended_url(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com', 'admin_status' => false]);
        $this->get('/attendance/list')
            ->assertRedirect('/login')
            ->assertSessionHas('url.intended', url('/attendance/list'));

        $response = $this->post('/login', ['email' => 'test@example.com', 'password' => 'password']);

        $response->assertRedirect('/attendance');
        $this->assertAuthenticatedAs($user);
    }
}
