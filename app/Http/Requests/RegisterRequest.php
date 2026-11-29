<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    // users の name のカラムに入らない名前を受けないため、名前の文字数の上限をカラムの長さと同じにする。
    private const NAME_MAX_LENGTH = 255;

    // users の email のカラムに入らないメールアドレスを受けないため、メールアドレスの文字数の上限をカラムの長さと同じにする。
    private const EMAIL_MAX_LENGTH = 255;

    // パスワードの文字数の下限は、要件で決まっている。
    private const PASSWORD_MIN_LENGTH = 8;

    /**
     * true を返す。
     * 会員登録はログインしていない人が行うため、送った人を確かめずに true を返す。
     *
     * @return bool 常に true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 会員登録の入力の決まりを返す。
     *
     * @return array<string, array<int, string>> 入力項目ごとの決まり
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'email' => ['required', 'email', 'max:'.self::EMAIL_MAX_LENGTH, 'unique:users'],
            'password' => ['required', 'string', 'min:'.self::PASSWORD_MIN_LENGTH],
            'password_confirmation' => ['required', 'same:password'],
        ];
    }

    /**
     * 会員登録の入力が決まりに合わないときの文を返す。
     *
     * @return array<string, string> 決まりごとの文
     */
    public function messages(): array
    {
        return [
            'name.required' => 'お名前を入力してください',
            'name.string' => 'お名前は文字で入力してください',
            'name.max' => 'お名前は'.self::NAME_MAX_LENGTH.'文字以内で入力してください',
            'email.required' => 'メールアドレスを入力してください',
            'email.email' => 'メールアドレスはメール形式で入力してください',
            'email.max' => 'メールアドレスは'.self::EMAIL_MAX_LENGTH.'文字以内で入力してください',
            'email.unique' => 'このメールアドレスは既に登録されています',
            'password.required' => 'パスワードを入力してください',
            'password.string' => 'パスワードは文字で入力してください',
            'password.min' => 'パスワードは'.self::PASSWORD_MIN_LENGTH.'文字以上で入力してください',
            'password_confirmation.required' => 'パスワードと一致しません',
            'password_confirmation.same' => 'パスワードと一致しません',
        ];
    }
}
