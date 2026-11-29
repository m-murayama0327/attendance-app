<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAttendanceRecordRequest extends FormRequest
{
    /**
     * true を返す。
     * 入力の誤りを認可より先に 422 で返すため、勤怠を直してよい人かはここでは確かめずにコントローラーで確かめる。
     *
     * @return bool いつも true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 勤怠の更新の決まりを返す。
     * 一部の項目だけを直す更新も受けるように、送られた項目だけを確かめる。
     * 管理者が他の人の勤怠を直すときも正しく確かめられるように、日付の重複はログインしている人ではなく勤怠の持ち主の勤怠の中で直す勤怠そのものを除いて確かめる。
     * 片方だけ送られたときに今の勤怠の値と比べるため、出勤と退勤の前後は rules() ではなく withValidator() で確かめる。
     *
     * @return array<string, array<int, mixed>> 入力項目ごとの決まり
     */
    public function rules(): array
    {
        $attendanceRecord = $this->route('attendanceRecord');

        return [
            'date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                Rule::unique('attendance_records')->where('user_id', $attendanceRecord->user_id)->ignore($attendanceRecord->id),
            ],
            'clock_in' => ['sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['nullable', 'date_format:H:i:s'],
            'comment' => ['nullable', 'string', 'max:'.AttendanceRecord::COMMENT_MAX_LENGTH],
        ];
    }

    /**
     * 決まりに反したときの文言を返す。
     * 要件と同じ文言で返すように、要件にある決まりには要件の文言を使う。
     * 要件に文言がないため、他の決まりの文言は公開API の他の文言の形にそろえて決める。
     * rules() にない前後の決まりのエラーも同じ形の文言で返すように、withValidator() で付ける clock_out.after と breaks.outside_work の文言もここにまとめる。
     * 前後が逆のときは送った側のキーにエラーを付けるため、出勤のキーにも clock_out.after と breaks.outside_work の文言を使う。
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
            'breaks.outside_work' => '休憩時間が出勤時刻と退勤時刻の間に収まっていません。',
            'comment.string' => '備考は文字で指定してください。',
            'comment.max' => '備考は '.AttendanceRecord::COMMENT_MAX_LENGTH.' 文字以内で入力してください。',
        ];
    }

    /**
     * rules() で確かめた後に、出勤と退勤の前後と、今ある休憩が勤務の中に収まるかを確かめる。
     * 片方だけ送られた更新でも前後を確かめられるように、送られていない側は今の勤怠の値を使う。
     * 形の誤った値で比べて誤ったエラーを重ねないため、出勤か退勤にエラーがあるときは前後と休憩を比べない。
     * どちらも送られていない更新では勤務の時間が変わらないため、前後と休憩を比べない。
     * 退勤が空の勤怠はまだ勤務が終わっていないため、退勤との比べをしない。
     * 出勤と同時に休憩に入る打刻と退勤と同時に休憩から戻る打刻を誤りにしないため、休憩と勤務が接する同じ時刻は通す。
     *
     * @param  Validator  $validator  rules() で確かめた結果を持つバリデーター
     * @return void 返す値はない
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->has('clock_in') && ! $this->has('clock_out')) {
                return;
            }

            if ($validator->errors()->hasAny(['clock_in', 'clock_out'])) {
                return;
            }

            $attendanceRecord = $this->route('attendanceRecord');
            $clockIn = $this->has('clock_in') ? $this->input('clock_in') : $attendanceRecord->clock_in;
            $clockOut = $this->has('clock_out') ? $this->input('clock_out') : $attendanceRecord->clock_out;

            if ($clockOut !== null && $clockOut <= $clockIn) {
                $validator->errors()->add($this->has('clock_out') ? 'clock_out' : 'clock_in', $this->messages()['clock_out.after']);

                return;
            }

            $breaks = $attendanceRecord->breaks;

            if ($breaks->contains(fn (AttendanceBreak $break): bool => $break->break_in < $clockIn)) {
                $validator->errors()->add('clock_in', $this->messages()['breaks.outside_work']);
            }

            if ($clockOut !== null && $breaks->contains(fn (AttendanceBreak $break): bool => $break->break_out === null || $break->break_out > $clockOut)) {
                $validator->errors()->add('clock_out', $this->messages()['breaks.outside_work']);
            }
        });
    }
}
