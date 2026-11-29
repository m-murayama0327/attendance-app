<?php

namespace Tests\Feature\App\Http\Responses;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationNotificationSentResponseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証の一般ユーザーがメール認証誘導画面から認証メールを再送すると、toResponse() がメール認証誘導画面に移し、再送を知らせる文をセッションに入れることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_resend_returns_to_verify_page_with_message(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $this->actingAs($user)->get('/email/verify');

        $response = $this->actingAs($user)->post('/email/verification-notification');

        $response->assertRedirect('/email/verify');
        $response->assertSessionHas('message', '認証メールを再送しました');
        Notification::assertSentTo($user, VerifyEmail::class);
    }
}
