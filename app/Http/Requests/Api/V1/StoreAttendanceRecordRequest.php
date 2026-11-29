<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAttendanceRecordRequest extends FormRequest
{
    /**
     * true を返す。
     * 勤怠の登録はログインしている人の勤怠を作るだけで他の人の勤怠を扱わないため、勤怠を扱ってよい人かを確かめない。
     * ログインはルートの auth:sanctum が確かめるため、ここではログインを確かめない。
     *
     * @return bool いつも true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 勤怠の登録の決まりを返す。
     * 同じ日の勤怠を2回登録したときに入力の誤りとして返すため、日付はログインしている人の同じ日の勤怠がないことも確かめる。
     * 形が誤っているときに出勤との前後まで比べてエラーを2つ出さないように、退勤の確かめを bail で最初のエラーで止める。
     *
     * @return array<string, array<int, mixed>> 入力項目ごとの決まり
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('attendance_records')->where('user_id', $this->user()->id)],
            'clock_in' => ['required', 'date_format:H:i:s'],
            'clock_out' => ['bail', 'nullable', 'date_format:H:i:s', 'after:clock_in'],
            'comment' => ['nullable', 'string', 'max:'.AttendanceRecord::COMMENT_MAX_LENGTH],
        ];
    }

    /**
     * 決まりに反したときの文言を返す。
     * 要件と同じ文言で返すように、要件にある決まりには要件の文言を使う。
     * 要件に文言がないため、文字の型の文言は自分で決めた文言にする。
     *
     * @return array<string, string> 決まりごとの文言
     */
    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
            'date.unique' => 'この日付の勤怠は既に登録されています。',
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.date_format' => '退勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.after' => '退勤時刻は出勤時刻より後の時刻を指定してください。',
            'comment.string' => '備考は文字で指定してください。',
            'comment.max' => '備考は '.AttendanceRecord::COMMENT_MAX_LENGTH.' 文字以内で入力してください。',
        ];
    }

    /**
     * rules() で確かめた後に、出勤にエラーがあるときの退勤の「出勤時刻より後」のエラーを消す。
     * 退勤が正しいのに退勤を直すように読めるエラーを出さないため、出勤の形が誤っていても比べる after:clock_in のエラーを消す。
     *
     * @param  Validator  $validator  rules() で確かめた結果を持つバリデーター
     * @return void 返す値はない
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('clock_in') && $validator->errors()->first('clock_out') === $this->messages()['clock_out.after']) {
                $validator->errors()->forget('clock_out');
            }
        });
    }
}
