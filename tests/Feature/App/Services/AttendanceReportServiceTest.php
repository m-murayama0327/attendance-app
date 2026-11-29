<?php

namespace Tests\Feature\App\Services;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceReportServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 他の一般ユーザーの勤怠があっても、build() が渡されたユーザーの勤怠だけを集計することを確かめる。
     * 日付で除かれずに持ち主で除かれるかが分かるように、他の一般ユーザーの勤怠を自分の勤怠と同じ日にする。
     * 他の一般ユーザーの勤怠が混ざると合計と残業が変わって誤りが分かるように、他の一般ユーザーの勤怠を残業のある 09:00〜20:00 にする。
     *
     * @return void 返す値はない
     */
    public function test_other_users_records_are_excluded(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $otherUser = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-02', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($otherUser, '2026-11-02', '09:00:00', '20:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(480, $report['summary']['total_work_minutes']);
        $this->assertSame(0, $report['summary']['total_overtime_minutes']);
    }

    /**
     * 今日が月の末日でも、build() が範囲の初めの月の1日の勤怠を集計に入れることを確かめる。
     * 月をあふれさせると2月31日が3月3日になって2月が範囲から外れる誤りが分かるように、今日を7月31日にし、勤怠の日付を2月1日にする。
     *
     * @return void 返す値はない
     */
    public function test_range_does_not_overflow_on_month_end(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-02-01', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-07-31 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(480, $report['summary']['total_work_minutes']);
        $this->assertSame('2026-02', $report['monthlyTrend'][0]['month']);
    }

    /**
     * 範囲の初めの日の前日の勤怠があっても、build() がその勤怠を集計に入れないことを確かめる。
     * 範囲の初めの境目の誤りが分かるように、勤怠の日付を範囲の初めの6月1日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_day_before_range_is_excluded(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-05-31', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(0, $report['summary']['total_work_minutes']);
    }

    /**
     * 範囲の初めの日に勤怠があるとき、build() がその勤怠を集計に入れることを確かめる。
     * 範囲の初めの境目の誤りが分かるように、勤怠の日付を範囲の初めの6月1日にする。
     *
     * @return void 返す値はない
     */
    public function test_first_day_of_range_is_included(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-06-01', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(480, $report['summary']['total_work_minutes']);
    }

    /**
     * 今日より後の当月の末日の勤怠も、build() が集計に入れることを確かめる。
     * 範囲の終わりを今日にする誤りが分かるように、勤怠の日付を今日より後の当月の末日にする。
     *
     * @return void 返す値はない
     */
    public function test_last_day_of_month_is_included(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-30', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(480, $report['summary']['total_work_minutes']);
    }

    /**
     * 当月の翌月に勤怠があっても、build() がその勤怠を集計に入れないことを確かめる。
     * 範囲の終わりの境目の誤りが分かるように、勤怠の日付を当月の末日の翌日にする。
     *
     * @return void 返す値はない
     */
    public function test_next_month_is_excluded(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-12-01', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(0, $report['summary']['total_work_minutes']);
    }

    /**
     * 今日が年の最初の月の日でも、build() が前の年にある範囲の初めの月の1日の勤怠を集計に入れることを確かめる。
     * 年をまたがずに同じ年の月で数える誤りが分かるように、今日を1月にし、勤怠の日付を5か月前の8月の1日にする。
     *
     * @return void 返す値はない
     */
    public function test_range_crosses_year(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-08-01', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2027-01-15 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(480, $report['summary']['total_work_minutes']);
        $this->assertSame('2026-08', $report['monthlyTrend'][0]['month']);
    }

    /**
     * マイ勤怠レポートを開くと、build() が集計、月次推移、当月のフラグの数を要件の計算どおりに出すことを確かめる。
     * 範囲の外の勤怠を数える誤りが分かるように、範囲より前の4月と5月にも勤怠を作る。
     * 勤怠のない月を飛ばす誤りが分かるように、7月の勤怠を作らない。
     * 当月より前の遅刻を数える誤りが分かるように、9月にも遅刻の勤怠を作る。
     *
     * @return void 返す値はない
     */
    public function test_report_values_match_requirements(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-04-01', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-05-01', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-06-01', '09:00:00', '20:00:00');
        $this->createAttendanceRecord($user, '2026-08-03', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-08-04', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-09-01', '09:30:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-10-01', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-11-02', '09:30:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-11-03', '09:00:00', '17:00:00');
        $this->createAttendanceRecord($user, '2026-11-04', '08:00:00', '21:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $response->assertViewHas('summary', [
            'total_work_minutes' => 4080,
            'total_overtime_minutes' => 360,
            'avg_work_minutes' => 510,
        ]);
        $response->assertViewHas('monthlyTrend', [
            ['month' => '2026-06', 'work_minutes' => 600, 'overtime_minutes' => 120],
            ['month' => '2026-07', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-08', 'work_minutes' => 960, 'overtime_minutes' => 0],
            ['month' => '2026-09', 'work_minutes' => 450, 'overtime_minutes' => 0],
            ['month' => '2026-10', 'work_minutes' => 480, 'overtime_minutes' => 0],
            ['month' => '2026-11', 'work_minutes' => 1590, 'overtime_minutes' => 240],
        ]);
        $response->assertViewHas('anomalies', [
            'late_count' => 1,
            'early_leave_count' => 1,
            'long_work_count' => 1,
        ]);
        $response->assertViewIs('reports.index');
    }

    /**
     * 集計の途中で0時を過ぎて次の月になっても、build() が範囲、月次推移の月、当月の数を集計を始めた日の月で決めることを確かめる。
     * 今日の日付を2回取ると範囲と当月が翌月にずれて誤りが分かるように、11月30日に遅刻の勤怠を作り、12月1日にも勤怠を作る。
     *
     * @return void 返す値はない
     */
    public function test_report_keeps_month_across_midnight(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-30', '09:30:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-12-01', '09:00:00', '18:00:00');
        $isFirstRead = true;
        $this->travelTo(function () use (&$isFirstRead): Carbon {
            $now = Carbon::parse($isFirstRead ? '2026-11-30 23:59:59' : '2026-12-01 00:00:00');
            $isFirstRead = false;

            return $now;
        });

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(450, $report['summary']['total_work_minutes']);
        $this->assertSame(['month' => '2026-11', 'work_minutes' => 450, 'overtime_minutes' => 0], $report['monthlyTrend'][5]);
        $this->assertSame(1, $report['anomalies']['late_count']);
    }

    /**
     * 勤怠がないユーザーがマイ勤怠レポートを開くと、build() が集計の値を全部0にして出すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_report_is_zero_without_records(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $response->assertViewHas('summary', [
            'total_work_minutes' => 0,
            'total_overtime_minutes' => 0,
            'avg_work_minutes' => 0,
        ]);
        $response->assertViewIs('reports.index');
        $response->assertViewHas('monthlyTrend', [
            ['month' => '2026-06', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-07', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-08', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-09', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-10', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-11', 'work_minutes' => 0, 'overtime_minutes' => 0],
        ]);
        $response->assertViewHas('anomalies', [
            'late_count' => 0,
            'early_leave_count' => 0,
            'long_work_count' => 0,
        ]);
    }

    /**
     * 退勤がない日があるとき、summary() が平均の勤務時間を出す日数に退勤のない日を入れないことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_average_ignores_day_without_clock_out(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-02', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-11-03', '09:00:00', '19:00:00');
        $this->createAttendanceRecord($user, '2026-11-04', '09:00:00', null, false);
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(510, $report['summary']['avg_work_minutes']);
        $this->assertSame(1020, $report['summary']['total_work_minutes']);
        $this->assertSame(60, $report['summary']['total_overtime_minutes']);
    }

    /**
     * 平均の勤務時間に小数が出るとき、summary() が小数を切り捨てることを確かめる。
     * 四捨五入や切り上げにすると481分になって誤りが分かるように、2日目の退勤を1分遅い 18:01 にして平均を480.5分にする。
     *
     * @return void 返す値はない
     */
    public function test_average_is_truncated(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-02', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-11-03', '09:00:00', '18:01:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(480, $report['summary']['avg_work_minutes']);
        $this->assertSame(961, $report['summary']['total_work_minutes']);
        $this->assertSame(1, $report['summary']['total_overtime_minutes']);
    }

    /**
     * 勤怠がない月があっても、monthlyTrend() が6か月の全部の月を古い順に返すことを確かめる。
     * 勤怠のない月が勤怠のある月の前と後ろの両方にできるように、勤怠を8月だけに作る。
     *
     * @return void 返す値はない
     */
    public function test_monthly_trend_fills_empty_months(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-08-03', '09:00:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame([
            ['month' => '2026-06', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-07', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-08', 'work_minutes' => 480, 'overtime_minutes' => 0],
            ['month' => '2026-09', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-10', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-11', 'work_minutes' => 0, 'overtime_minutes' => 0],
        ], $report['monthlyTrend']);
    }

    /**
     * 同じ月に2日以上の勤怠があるとき、monthlyTrend() が勤務時間と残業時間を月ごとに足すことを確かめる。
     * 1日分だけを返す誤りが分かるように、残業のない日と残業のある日を同じ月に作る。
     *
     * @return void 返す値はない
     */
    public function test_monthly_trend_sums_same_month(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-08-03', '09:00:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-08-04', '09:00:00', '20:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $august = collect($report['monthlyTrend'])->firstWhere('month', '2026-08');
        $this->assertSame(1080, $august['work_minutes']);
        $this->assertSame(120, $august['overtime_minutes']);
    }

    /**
     * 今日が月の末日でも、monthlyTrend() が重ならない6か月の月を返すことを確かめる。
     * 月をあふれさせると31日がない月が次の月になって同じ月が2つ並ぶ誤りが分かるように、今日を7月31日にする。
     *
     * @return void 返す値はない
     */
    public function test_monthly_trend_does_not_overflow(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2026-07-31 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(
            ['2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07'],
            array_column($report['monthlyTrend'], 'month'),
        );
    }

    /**
     * 今日が年の最初の月の日でも、monthlyTrend() が前の年の月を返すことを確かめる。
     * 年をまたがずに同じ年の月を作る誤りが分かるように、今日を1月にする。
     *
     * @return void 返す値はない
     */
    public function test_monthly_trend_crosses_year(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->travelTo(Carbon::parse('2027-01-15 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(
            ['2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01'],
            array_column($report['monthlyTrend'], 'month'),
        );
    }

    /**
     * 当月に遅刻、早退、長時間労働の日があるとき、anomalies() がフラグごとに別々に数えることを確かめる。
     * フラグを取り違えて数える誤りが分かるように、遅刻の日を2日にして他のフラグの日の数と変える。
     *
     * @return void 返す値はない
     */
    public function test_anomalies_count_each_flag(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-02', '09:30:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-11-03', '09:30:00', '18:00:00');
        $this->createAttendanceRecord($user, '2026-11-04', '09:00:00', '17:00:00');
        $this->createAttendanceRecord($user, '2026-11-05', '08:00:00', '21:00:00');
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(2, $report['anomalies']['late_count']);
        $this->assertSame(1, $report['anomalies']['early_leave_count']);
        $this->assertSame(1, $report['anomalies']['long_work_count']);
    }

    /**
     * 今日が月の1日のとき、anomalies() が前の月の末日の遅刻を数えないことを確かめる。
     * 当月を日付の月で決めずに今日から日数で数える誤りが分かるように、遅刻の日を今日の前日にする。
     *
     * @return void 返す値はない
     */
    public function test_previous_month_anomaly_is_excluded(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-10-31', '09:30:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-01 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(0, $report['anomalies']['late_count']);
    }

    /**
     * 今日が月の1日のとき、anomalies() が当月の1日の遅刻を数えることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_first_day_anomaly_is_counted(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $this->createAttendanceRecord($user, '2026-11-01', '09:30:00', '18:00:00');
        $this->travelTo(Carbon::parse('2026-11-01 10:00:00'));

        $report = (new AttendanceReportService)->build($user);

        $this->assertSame(1, $report['anomalies']['late_count']);
    }

    /**
     * 渡したユーザーと日付の勤怠を渡した出勤と退勤で作り、休憩 12:00〜13:00 を1行付けて recalculate() で計算する。
     *
     * @param  User  $user  勤怠の持ち主の一般ユーザー
     * @param  string  $date  勤怠の日付（例：2026-11-02）
     * @param  string  $clockIn  出勤（例：09:00:00）
     * @param  string|null  $clockOut  退勤（退勤がないときは null）
     * @param  bool  $hasBreak  休憩 12:00〜13:00 を付けるなら true
     * @return void 返す値はない
     */
    private function createAttendanceRecord(User $user, string $date, string $clockIn, ?string $clockOut, bool $hasBreak = true): void
    {
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => $date,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
        ]);

        if ($hasBreak) {
            AttendanceBreak::factory()->create(['attendance_record_id' => $attendanceRecord->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']);
        }

        $attendanceRecord->recalculate();
    }
}
