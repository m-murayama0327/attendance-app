<?php

namespace Tests\Feature\App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RegisterRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 送る email のユーザーがすでにあるなら、rules() が email の unique で止め、重なりのエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        $response = $this->postRegister([]);

        $response->assertSessionHasErrors(['email' => 'このメールアドレスは既に登録されています']);
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * admin_status を足して送っても、rules() が admin_status を確かめた値に入れず、管理者でないユーザーができることを確かめる。
     * 管理者として登録できてしまう誤りが分かるように、admin_status を真の値の 1 にする。
     *
     * @return void 返す値はない
     */
    public function test_admin_status_cannot_be_sent(): void
    {
        $response = $this->postRegister(['admin_status' => 1]);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseHas('users', [
            'email' => 'yamada@example.com',
            'admin_status' => false,
        ]);
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * name が上限の文字数なら、rules() が name の max で止めずにユーザーを作らせることを確かめる。
     * 上限の境目の誤りが分かるように、name を上限ちょうどの255文字にする。
     *
     * @return void 返す値はない
     */
    public function test_name_of_max_length_is_accepted(): void
    {
        $response = $this->postRegister(['name' => str_repeat('あ', 255)]);

        $response->assertRedirect('/attendance');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * password が下限の文字数なら、rules() が password の min で止めずにユーザーを作らせることを確かめる。
     * 下限の境目の誤りが分かるように、password と password_confirmation を下限ちょうどの8文字にする。
     *
     * @return void 返す値はない
     */
    public function test_password_of_min_length_is_accepted(): void
    {
        $response = $this->postRegister(['password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh']);

        $response->assertRedirect('/attendance');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * email が上限の文字数なら、rules() が email の max で止めずにユーザーを作らせることを確かめる。
     * 上限の境目の誤りが分かるように、email を上限ちょうどの255文字にする。
     * メール形式のエラーにならないように、email を @ の前を伸ばして長くする。
     *
     * @return void 返す値はない
     */
    public function test_email_of_max_length_is_accepted(): void
    {
        $response = $this->postRegister(['email' => str_repeat('a', 243).'@example.com']);

        $response->assertRedirect('/attendance');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * name が空なら、rules() が name の required で止め、必須のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_name_is_required(): void
    {
        $response = $this->postRegister(['name' => '']);

        $response->assertSessionHasErrors(['name' => 'お名前を入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * name が上限の文字数を超えるなら、rules() が name の max で止め、文字数のエラーを出すことを確かめる。
     * 上限の境目の誤りが分かるように、name を上限より1文字多い256文字にする。
     *
     * @return void 返す値はない
     */
    public function test_name_max_length(): void
    {
        $response = $this->postRegister(['name' => str_repeat('あ', 256)]);

        $response->assertSessionHasErrors(['name' => 'お名前は255文字以内で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * name が配列なら、rules() が name の string で止め、文字のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_name_must_be_string(): void
    {
        $response = $this->postRegister(['name' => ['山田太郎']]);

        $response->assertSessionHasErrors(['name' => 'お名前は文字で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * email が空なら、rules() が email の required で止め、必須のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_email_is_required(): void
    {
        $response = $this->postRegister(['email' => '']);

        $response->assertSessionHasErrors(['email' => 'メールアドレスを入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * email がメール形式でないなら、rules() が email の email で止め、形式のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_email_format(): void
    {
        $response = $this->postRegister(['email' => 'abc']);

        $response->assertSessionHasErrors(['email' => 'メールアドレスはメール形式で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * email が上限の文字数を超えるなら、rules() が email の max で止め、文字数のエラーを出すことを確かめる。
     * 上限の境目の誤りが分かるように、email を上限より1文字多い256文字にする。
     * メール形式のエラーと分けて文字数のエラーだけが出るように、email を @ の前を伸ばして長くする。
     *
     * @return void 返す値はない
     */
    public function test_email_max_length(): void
    {
        $response = $this->postRegister(['email' => str_repeat('a', 244).'@example.com']);

        $response->assertSessionHasErrors(['email' => 'メールアドレスは255文字以内で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * password が空なら、rules() が password の required で止め、必須のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_password_is_required(): void
    {
        $response = $this->postRegister(['password' => '']);

        $response->assertSessionHasErrors(['password' => 'パスワードを入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * password が下限の文字数より短いなら、rules() が password の min で止め、文字数のエラーを出すことを確かめる。
     * 下限の境目の誤りが分かるように、password と password_confirmation を下限より1文字少ない7文字にする。
     *
     * @return void 返す値はない
     */
    public function test_password_min_length(): void
    {
        $response = $this->postRegister(['password' => 'abcdefg', 'password_confirmation' => 'abcdefg']);

        $response->assertSessionHasErrors(['password' => 'パスワードは8文字以上で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * password が配列なら、rules() が password の string で止め、文字のエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_password_must_be_string(): void
    {
        $response = $this->postRegister(['password' => ['password']]);

        $response->assertSessionHasErrors(['password' => 'パスワードは文字で入力してください']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * password_confirmation を送らないなら、rules() が password_confirmation の required で止め、一致しないエラーを出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_password_confirmation_must_be_sent(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => '山田太郎',
            'email' => 'yamada@example.com',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors(['password_confirmation' => 'パスワードと一致しません']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * password_confirmation が password と違うなら、rules() が password_confirmation の same で止め、一致しないエラーを出すことを確かめる。
     * 1文字の違いでも止まるかが分かるように、password_confirmation を password の後ろに1文字足した値にする。
     *
     * @return void 返す値はない
     */
    public function test_password_confirmation_must_match(): void
    {
        $response = $this->postRegister(['password_confirmation' => 'password1']);

        $response->assertSessionHasErrors(['password_confirmation' => 'パスワードと一致しません']);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * ログインしていない人として、会員登録の画面から登録の値を送る。
     * 各テストが確かめる項目のほかでエラーにならないように、変えない項目には正しい値を送る。
     *
     * @param  array<string, mixed>  $overrides  正しい値から変える項目と値
     * @return TestResponse 送った後の応答
     */
    private function postRegister(array $overrides): TestResponse
    {
        return $this->from('/register')->post('/register', array_merge([
            'name' => '山田太郎',
            'email' => 'yamada@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides));
    }
}
