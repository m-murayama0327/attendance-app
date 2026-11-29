<?php

namespace Tests\Feature\App\Http\Controllers\Api\V1;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class AttendanceRecordControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログインしていない人が API で勤怠の一覧を開くと、index() が持ち主の付いた勤怠をページに分けた形で返すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_index_returns_paginated_list(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $response->assertJsonCount(3, 'data');
        $response->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);
        $response->assertJsonStructure(['data' => ['*' => ['user' => ['id', 'name']]]]);
        collect($response->json('data'))->each(function (array $row): void {
            $this->assertArrayNotHasKey('breaks', $row);
            $this->assertArrayNotHasKey('applications', $row);
        });
        $response->assertJsonStructure(['links']);
    }

    /**
     * API で勤怠の一覧を開くと、index() が勤怠を日付の新しい順に並べ、同じ日の中では id の大きい順に並べることを確かめる。
     * id の順だけで並べる誤りが分かるように、日付の古い勤怠を最後に作って id を一番大きくする。
     *
     * @return void 返す値はない
     */
    public function test_index_orders_by_date_and_id(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $smallerIdRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);
        $largerIdRecord = AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-02']);
        $olderRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $this->assertSame(
            [$largerIdRecord->id, $smallerIdRecord->id, $olderRecord->id],
            $response->collect('data')->pluck('id')->all(),
        );
    }

    /**
     * user_id を送ると、index() が勤怠の一覧をその人の勤怠だけに絞ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_index_filters_by_user_id(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $firstRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $secondRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records?'.http_build_query(['user_id' => $user->id]));

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            [$firstRecord->id, $secondRecord->id],
            $response->collect('data')->pluck('id')->all(),
        );
    }

    /**
     * user_id に空とみなされやすい値を送っても、index() が勤怠の一覧を絞ることを確かめる。
     * 偽とみなされる値で絞り込みを飛ばす誤りが分かるように、送る user_id を0にする。
     *
     * @return void 返す値はない
     */
    public function test_index_filters_by_user_id_zero(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);
        AttendanceRecord::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records?'.http_build_query(['user_id' => 0]));

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    /**
     * date を送ると、index() が勤怠の一覧をその日の勤怠だけに絞ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_index_filters_by_date(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);

        $response = $this->getJson('/api/v1/attendance-records?'.http_build_query(['date' => '2026-06-01']));

        $response->assertOk();
        $this->assertSame(['2026-06-01'], $response->collect('data')->pluck('date')->all());
    }

    /**
     * month を送ると、index() が勤怠の一覧をその月の初めの日から終わりの日までの勤怠だけに絞ることを確かめる。
     * 月の初めと終わりの日を落とす誤りと前後の月の日を入れる誤りが分かるように、勤怠を月の境目の前後の4日に作る。
     *
     * @return void 返す値はない
     */
    public function test_index_filters_by_month(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-05-31']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-30']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-07-01']);

        $response = $this->getJson('/api/v1/attendance-records?'.http_build_query(['month' => '2026-06']));

        $response->assertOk();
        $this->assertSame(['2026-06-30', '2026-06-01'], $response->collect('data')->pluck('date')->all());
    }

    /**
     * date と month を両方送ると、index() が勤怠の一覧を両方の条件に合う勤怠だけに絞ることを確かめる。
     * 片方の条件だけで絞る誤りが分かるように、送る date を送る month に入らない日にする。
     *
     * @return void 返す値はない
     */
    public function test_index_filters_by_date_and_month(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);
        AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-07-01']);

        $response = $this->getJson('/api/v1/attendance-records?'.http_build_query(['date' => '2026-06-01', 'month' => '2026-07']));

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    /**
     * per_page を送らないと、index() が勤怠の一覧を決まった件数ずつに区切ることを確かめる。
     * 決まった件数で区切ったことが分かるように、勤怠を区切る件数より1件多く作る。
     *
     * @return void 返す値はない
     */
    public function test_index_defaults_to_twenty_per_page(): void
    {
        AttendanceRecord::factory()->count(21)->create();

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $response->assertJsonCount(20, 'data');
        $response->assertJsonPath('meta.per_page', 20);
        $response->assertJsonPath('meta.last_page', 2);
    }

    /**
     * per_page と page を送ると、index() が勤怠の一覧をその区切りで返し、前と次のページの URL に絞り込みの値を残すことを確かめる。
     * 前と次のページの URL が両方出るように、5件を2件ずつに区切った真ん中の2ページ目を開く。
     *
     * @return void 返す値はない
     */
    public function test_index_pages_keep_query(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        collect(['2026-06-01', '2026-06-02', '2026-06-03', '2026-06-04', '2026-06-05'])->each(function (string $date) use ($user): void {
            AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => $date]);
        });

        $response = $this->getJson('/api/v1/attendance-records?'.http_build_query(['user_id' => $user->id, 'per_page' => 2, 'page' => 2]));

        $response->assertOk();
        $this->assertSame(['2026-06-03', '2026-06-02'], $response->collect('data')->pluck('date')->all());
        $this->assertStringContainsString('user_id='.$user->id, $response->json('links.prev'));
        $this->assertStringContainsString('user_id='.$user->id, $response->json('links.next'));
    }

    /**
     * 一般ユーザーが API で勤怠を作ると、store() が自分の勤怠を作って働いた時間も計算することを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_store_creates_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '打刻漏れのため',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '打刻漏れのため',
            'work_minutes' => 540,
        ]);
        $response->assertJsonStructure(['data' => ['user', 'breaks']]);
    }

    /**
     * 一般ユーザーが API で他の人の user_id を送っても、store() が自分の勤怠を作ることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_store_ignores_sent_user_id(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'user_id' => $otherUser->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('attendance_records', ['user_id' => $user->id, 'date' => '2026-06-01']);
        $this->assertDatabaseMissing('attendance_records', ['user_id' => $otherUser->id]);
    }

    /**
     * ログインしていない人が API で勤怠を開くと、show() が持ち主、休憩、同じ人の同じ日の申請と一緒に返すことを確かめる。
     * 人だけや日付だけで申請を選ぶ誤りが分かるように、同じ人の別の日の申請と別の人の同じ日の申請も作る。
     *
     * @return void 返す値はない
     */
    public function test_show_returns_detail_with_relations(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceBreak::factory()->create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        ProposalBreak::factory()->create([
            'application_id' => $application->id,
            'break_in' => '12:30:00',
            'break_out' => '13:30:00',
        ]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-02']);
        Application::factory()->create(['user_id' => $otherUser->id, 'date' => '2026-06-01']);

        $response = $this->getJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonPath('data.user.name', $user->name);
        $response->assertJsonCount(1, 'data.breaks');
        $response->assertJsonCount(1, 'data.applications');
        $response->assertJsonPath('data.applications.0.id', $application->id);
        $response->assertJsonCount(1, 'data.applications.0.breaks');
    }

    /**
     * 承認待ちの申請がある勤怠でも、API では update() が勤怠を書き換えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_pending_record_can_be_updated_by_api(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, [
            'date' => '2026-06-01',
            'clock_in' => '08:30:00',
            'clock_out' => '18:00:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'clock_in' => '08:30:00']);
        $this->assertDatabaseHas('applications', ['id' => $application->id, 'is_approved' => false]);
    }

    /**
     * 勤怠の持ち主が API で書き換えると、update() が自分の勤怠を書き換えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_owner_can_update(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, [
            'date' => '2026-06-01',
            'clock_in' => '08:30:00',
            'clock_out' => '18:00:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'clock_in' => '08:30:00']);
    }

    /**
     * PUT で全部の項目を送ると、update() が勤怠を送った値に変えて働いた時間を計算し直すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_put_updates_record(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $attendanceRecord->recalculate();
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, [
            'date' => '2026-06-02',
            'clock_in' => '08:00:00',
            'clock_out' => '17:30:00',
            'comment' => '打刻の時刻を誤ったため',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'date' => '2026-06-02',
            'clock_in' => '08:00:00',
            'clock_out' => '17:30:00',
            'comment' => '打刻の時刻を誤ったため',
            'work_minutes' => 570,
        ]);
        $response->assertJsonStructure(['data' => ['user', 'breaks']]);
    }

    /**
     * PATCH で一部の項目だけを送ると、update() が送らなかった項目を変えないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_patch_keeps_other_fields(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '元の備考',
        ]);
        Sanctum::actingAs($user);

        $response = $this->patchJson('/api/v1/attendance-records/'.$attendanceRecord->id, ['comment' => '在宅勤務のため']);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '在宅勤務のため',
        ]);
    }

    /**
     * API で勤怠を書き換えるときに他の人の user_id を送っても、update() が勤怠の持ち主を変えないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_update_ignores_sent_user_id(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, [
            'user_id' => $otherUser->id,
            'date' => '2026-06-01',
            'clock_in' => '08:30:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, 'user_id' => $user->id]);
    }

    /**
     * 勤怠を消した後に処理が失敗したら、destroy() が同じ人と日付の申請の削除も元に戻すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_delete_rolls_back_applications_on_failure(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        AttendanceRecord::deleted(function (): void {
            throw new RuntimeException('勤怠を消した後の失敗');
        });
        Sanctum::actingAs($user);
        $this->withoutExceptionHandling();

        $this->assertThrows(
            fn () => $this->deleteJson('/api/v1/attendance-records/'.$attendanceRecord->id),
            RuntimeException::class,
            '勤怠を消した後の失敗'
        );
        $this->assertDatabaseHas('applications', ['id' => $application->id]);
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id]);
    }

    /**
     * 勤怠の持ち主が API で消すと、destroy() が自分の勤怠を消すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_owner_can_delete(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $attendanceRecord = AttendanceRecord::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $attendanceRecord->id]);
    }
}
