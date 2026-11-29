<?php

namespace Tests\Feature\Resources\Views\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyEmailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証の一般ユーザーがメール認証誘導画面を開くと、verify-email.blade.php がロゴのリンク、タイトル、案内の文、リンクとボタンを出し、再送の知らせを出さないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_page_texts_and_logo_link_are_shown(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertOk();
        $response->assertSee('<title>メール認証</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSeeInOrder([
            '登録していただいたメールアドレスに認証メールを送付しました。',
            'メール認証を完了してください。',
            'target="_blank" rel="noopener noreferrer">認証はこちらから</a>',
            '認証メールを再送する',
        ], false);
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertDontSee('verify__flash', false);
    }

    /**
     * 認証メールを再送した後にメール認証誘導画面を開くと、verify-email.blade.php が再送の知らせを案内の文より前に出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_resent_message_is_shown(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->withSession(['message' => '認証メールを再送しました'])->get('/email/verify');

        $response->assertOk();
        $response->assertSeeInOrder([
            '<div class="verify__flash">認証メールを再送しました</div>',
            '登録していただいたメールアドレスに認証メールを送付しました。',
        ], false);
    }
}
