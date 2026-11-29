<?php

namespace Tests\Feature\App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StampRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 打刻で action を空にして送ると、rules() が action を必須の文言で止め、勤怠を作らせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_action_is_required(): void
    {
        $response = $this->postStamp('');

        $response->assertRedirect('/attendance');
        $response->assertSessionHasErrors(['action' => __('validation.required', ['attribute' => 'action'])]);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 打刻で action を打刻の種類にない値にして送ると、rules() が action を止め、勤怠を作らせないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_action_must_be_known(): void
    {
        $response = $this->postStamp('delete');

        $response->assertRedirect('/attendance');
        $response->assertSessionHasErrors('action');
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 打刻で action を配列にして送ると、rules() が action を止め、勤怠を作らせないことを確かめる。
     * 配列の中身だけを見て通す誤りが分かるように、action を出勤の値を1つだけ入れた配列にする。
     *
     * @return void 返す値はない
     */
    public function test_action_array_is_rejected(): void
    {
        $response = $this->postStamp(['clock_in']);

        $response->assertRedirect('/attendance');
        $response->assertSessionHasErrors('action');
        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 今の日時を固定し、今日の勤怠がない一般ユーザーとして打刻の画面から action を送る。
     *
     * @param  mixed  $action  送る action の値
     * @return TestResponse 送った後の応答
     */
    private function postStamp(mixed $action): TestResponse
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-06-01 09:00:00'));

        return $this->actingAs($user)
            ->from('/attendance')
            ->post('/attendance', ['action' => $action]);
    }
}
