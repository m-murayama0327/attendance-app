<?php

namespace Tests\Feature\App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IndexAttendanceRecordRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ユーザーIDが空なら、rules() が user_id の nullable で通し、勤怠一覧を返させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_user_id_is_accepted(): void
    {
        $response = $this->getIndex(['user_id' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonCount(1, 'data');
    }

    /**
     * 日付が空なら、rules() が date の nullable で通し、勤怠一覧を返させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_date_is_accepted(): void
    {
        $response = $this->getIndex(['date' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonCount(1, 'data');
    }

    /**
     * 年月が空なら、rules() が month の nullable で通し、勤怠一覧を返させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_month_is_accepted(): void
    {
        $response = $this->getIndex(['month' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonCount(1, 'data');
    }

    /**
     * ページ番号が空なら、rules() が page の nullable で通し、勤怠一覧を返させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_page_is_accepted(): void
    {
        $response = $this->getIndex(['page' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonCount(1, 'data');
    }

    /**
     * ページ番号が下限ちょうどなら、rules() が page の min で止めずに通すことを確かめる。
     * 下限の境目の誤りが分かるように、ページ番号を下限の1にする。
     *
     * @return void 返す値はない
     */
    public function test_page_one_is_accepted(): void
    {
        $response = $this->getIndex(['page' => 1]);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonPath('meta.current_page', 1);
    }

    /**
     * 1ページあたりの件数が空なら、rules() が per_page の nullable で通し、勤怠一覧を返させることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_empty_per_page_is_accepted(): void
    {
        $response = $this->getIndex(['per_page' => '']);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonCount(1, 'data');
    }

    /**
     * 1ページあたりの件数が下限ちょうどなら、rules() が per_page の min で止めずに通すことを確かめる。
     * 下限の境目の誤りが分かるように、1ページあたりの件数を下限の1にする。
     *
     * @return void 返す値はない
     */
    public function test_per_page_one_is_accepted(): void
    {
        $response = $this->getIndex(['per_page' => 1]);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonPath('meta.per_page', 1);
    }

    /**
     * 1ページあたりの件数が上限ちょうどなら、rules() が per_page の max で止めずに通すことを確かめる。
     * 上限の境目の誤りが分かるように、1ページあたりの件数を上限の100にする。
     *
     * @return void 返す値はない
     */
    public function test_per_page_max_is_accepted(): void
    {
        $response = $this->getIndex(['per_page' => 100]);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $response->assertJsonPath('meta.per_page', 100);
    }

    /**
     * ユーザーIDが整数でないなら、rules() が user_id の integer で止め、ユーザーIDのエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_user_id_must_be_integer(): void
    {
        $response = $this->getIndex(['user_id' => 'abc']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['user_id' => 'ユーザーIDは整数で指定してください。']);
    }

    /**
     * 日付の形が違うなら、rules() が date の date_format で止め、日付の形のエラーを返すことを確かめる。
     * 日付として読めても形の決まりで止まるかが分かるように、日付を区切りだけが違う 2026/05/01 にする。
     *
     * @return void 返す値はない
     */
    public function test_date_format(): void
    {
        $response = $this->getIndex(['date' => '2026/05/01']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['date' => '日付は YYYY-MM-DD 形式で指定してください。']);
    }

    /**
     * 年月の形が違うなら、rules() が month の date_format で止め、年月の形のエラーを返すことを確かめる。
     * 年月として読めても形の決まりで止まるかが分かるように、年月を区切りだけが違う 2026/05 にする。
     *
     * @return void 返す値はない
     */
    public function test_month_format(): void
    {
        $response = $this->getIndex(['month' => '2026/05']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['month' => '年月は YYYY-MM 形式で指定してください。']);
    }

    /**
     * ページ番号が下限を1つ下回るなら、rules() が page の min で止め、ページ番号のエラーを返すことを確かめる。
     * 下限の境目の誤りが分かるように、ページ番号を下限より1つ小さい0にする。
     *
     * @return void 返す値はない
     */
    public function test_page_zero_is_rejected(): void
    {
        $response = $this->getIndex(['page' => 0]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['page' => 'ページ番号は1以上の整数で指定してください。']);
    }

    /**
     * ページ番号が整数でないなら、rules() が page の integer で止め、ページ番号のエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_page_must_be_integer(): void
    {
        $response = $this->getIndex(['page' => 'abc']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['page' => 'ページ番号は1以上の整数で指定してください。']);
    }

    /**
     * 1ページあたりの件数が下限を1つ下回るなら、rules() が per_page の min で止め、1ページあたりの件数のエラーを返すことを確かめる。
     * 下限の境目の誤りが分かるように、1ページあたりの件数を下限より1つ小さい0にする。
     *
     * @return void 返す値はない
     */
    public function test_per_page_zero_is_rejected(): void
    {
        $response = $this->getIndex(['per_page' => 0]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['per_page' => '1ページあたりの件数は1以上100以下の整数で指定してください。']);
    }

    /**
     * 1ページあたりの件数が上限を1つ超えるなら、rules() が per_page の max で止め、1ページあたりの件数のエラーを返すことを確かめる。
     * 上限の境目の誤りが分かるように、1ページあたりの件数を上限より1つ大きい101にする。
     *
     * @return void 返す値はない
     */
    public function test_per_page_over_max_is_rejected(): void
    {
        $response = $this->getIndex(['per_page' => 101]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['per_page' => '1ページあたりの件数は1以上100以下の整数で指定してください。']);
    }

    /**
     * 1ページあたりの件数が整数でないなら、rules() が per_page の integer で止め、1ページあたりの件数のエラーを返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_per_page_must_be_integer(): void
    {
        $response = $this->getIndex(['per_page' => 'abc']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['per_page' => '1ページあたりの件数は1以上100以下の整数で指定してください。']);
    }

    /**
     * 一般ユーザーの勤怠を1行作り、ログインしていない人として勤怠一覧にクエリを付けて送る。
     * 空の値で絞り込んで勤怠を除く誤りが分かるように、勤怠を1行作る。
     *
     * @param  array<string, mixed>  $query  URL の ? の後に付けるクエリの名前と値
     * @return TestResponse 送った後の応答
     */
    private function getIndex(array $query): TestResponse
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        return $this->getJson('/api/v1/attendance-records?'.http_build_query($query));
    }
}
