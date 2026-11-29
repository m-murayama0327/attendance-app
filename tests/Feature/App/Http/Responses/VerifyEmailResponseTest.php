<?php

namespace Tests\Feature\App\Http\Responses;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class VerifyEmailResponseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 認証の前に開こうとした画面がないときに認証メールのリンクを開くと、toResponse() が勤怠登録画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_verification_redirects_to_attendance(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get($this->verificationUrl($user));

        $response->assertRedirect('/attendance');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    /**
     * 認証の前に他の画面を開こうとしていても、認証メールのリンクを開くと、toResponse() が勤怠登録画面に移すことを確かめる。
     * 開こうとした画面に移す誤りが移り先の違いで分かるように、認証の前に開こうとする画面を勤怠登録画面でない勤怠一覧にする。
     *
     * @return void 返す値はない
     */
    public function test_verification_ignores_intended_url(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $this->actingAs($user)->get('/attendance/list');

        $response = $this->actingAs($user)->get($this->verificationUrl($user));

        $response->assertRedirect('/attendance');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    /**
     * そのユーザーの認証メールの署名つきのリンク（60分で切れる）を作る。
     *
     * @param  User  $user  認証するユーザー
     * @return string 認証のリンクの URL
     */
    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);
    }
}
