<?php

namespace Tests\Feature\Config;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FortifyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * メールアドレスを配列にして会員登録を送ると、fortify.php の lowercase_usernames が小文字にする処理を止め、入力の確かめがメール形式のエラーを出すことを確かめる。
     * lowercase_usernames が true なら Str::lower() が配列で止まってエラーの画面になるため、送るメールアドレスを配列にする。
     *
     * @return void 返す値はない
     */
    public function test_email_array_is_rejected(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => '山田太郎',
            'email' => ['yamada@example.com'],
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['email' => 'メールアドレスはメール形式で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * パスワードの再設定の画面を開くと、fortify.php の features がそのルートを置かずに見つからないと返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_password_reset_page_is_not_found(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertNotFound();
    }

    /**
     * 一般ユーザーがプロフィールの更新を送ると、fortify.php の features がそのルートを置かずに見つからないと返し、名前とメールアドレスが変わらないことを確かめる。
     * 書き換わったら分かるように、送る名前とメールアドレスを今の値と違う値にする。
     *
     * @return void 返す値はない
     */
    public function test_profile_update_is_not_found(): void
    {
        $user = User::factory()->create(['name' => '山田太郎', 'email' => 'yamada@example.com', 'admin_status' => false]);

        $response = $this->actingAs($user)->put('/user/profile-information', [
            'name' => '山田花子',
            'email' => 'hanako@example.com',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => '山田太郎', 'email' => 'yamada@example.com']);
    }

    /**
     * 一般ユーザーがパスワードの変更を送ると、fortify.php の features がそのルートを置かずに見つからないと返し、パスワードが変わらないことを確かめる。
     * 書き換わったら分かるように、送る新しいパスワードを今のパスワードと違う値にする。
     *
     * @return void 返す値はない
     */
    public function test_password_update_is_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->put('/user/password', [
            'current_password' => 'password',
            'password' => 'newpassword',
            'password_confirmation' => 'newpassword',
        ]);

        $response->assertNotFound();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /**
     * 一般ユーザーが二要素認証を有効にしようとすると、fortify.php の features がそのルートを置かずに見つからないと返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_two_factor_enable_is_not_found(): void
    {
        $user = User::factory()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->post('/user/two-factor-authentication');

        $response->assertNotFound();
    }

    /**
     * 未認証の一般ユーザーがメール認証誘導画面を開くと、fortify.php の features が置いたルートで画面を出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_verify_email_route_exists(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertOk();
        $response->assertViewIs('auth.verify-email');
    }

    /**
     * 未認証の一般ユーザーが認証メールのリンクを開くと、fortify.php の features が置いたルートでメール認証を済ませることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_verify_link_route_marks_email_verified(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);
        $verificationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $response = $this->actingAs($user)->get($verificationUrl);

        $response->assertRedirect('/attendance');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    /**
     * 未認証の一般ユーザーが認証メールの再送を頼むと、fortify.php の features が置いたルートで認証メールを1通送ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_verification_notification_route_sends_mail(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->from('/email/verify')->post('/email/verification-notification');

        $response->assertRedirect('/email/verify');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $response->assertSessionHas('message', '認証メールを再送しました');
    }
}
