<?php

namespace Tests\Feature\Resources\Views\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyEmailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証の一般ユーザーがメール認証誘導画面を開くと、ロゴのリンク、タイトル、ロゴの画像、案内の文、リンクとボタンの文字が出て、再送の知らせが出ないことを確かめる。
     * セッションの message がないときに、未認証の一般ユーザーが GET /email/verify を送り、verify-email.blade.php がロゴのリンクと文字を出して、200 でロゴの href="/" が出て、<title>メール認証</title> とロゴの画像（logo.svg、alt="logo"）が出て、案内の文「登録していただいたメールアドレスに認証メールを送付しました。」「メール認証を完了してください。」、リンク「認証はこちらから」（target="_blank" rel="noopener noreferrer"）、ボタン「認証メールを再送する」がこの順に出て、verify__flash が出ないかを見る。
     *
     * @return void 返す値はない
     */
    public function test_page_texts_and_logo_link_are_shown(): void
    {
        $user = User::factory()->unverified()->create(['admin_status' => false]);

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertOk();
        $response->assertSee('<a class="header__logo" href="/">', false);
        $response->assertSee('<title>メール認証</title>', false);
        $response->assertSee('src="'.asset('images/logo.svg').'" alt="logo"', false);
        $response->assertSeeInOrder([
            '登録していただいたメールアドレスに認証メールを送付しました。',
            'メール認証を完了してください。',
            'target="_blank" rel="noopener noreferrer">認証はこちらから</a>',
            '認証メールを再送する',
        ], false);
        $response->assertDontSee('verify__flash', false);
    }

    /**
     * 認証メールを再送した後のメール認証誘導画面では、再送の知らせが案内の文より前に出ることを確かめる。
     * セッションの message が「認証メールを再送しました」のときに、未認証の一般ユーザーが GET /email/verify を送り、verify-email.blade.php が @if (session('message')) の知らせを出して、200 で <div class="verify__flash">認証メールを再送しました</div> が案内の文より前に出るかを見る。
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
