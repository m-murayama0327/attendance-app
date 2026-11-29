<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceDetailRequest;
use App\Http\Requests\StampRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * 打刻の画面を出し、今の日付と時刻を表示用の文字にしてログインしているユーザーと一緒に渡す。
     * 0時をまたいでも日付と時刻が食い違わないように、日付と時刻を1回だけ取った今の日時から作る。
     *
     * @param  Request  $request  届いたリクエスト
     * @return View 打刻の画面
     */
    public function index(Request $request): View
    {
        $now = now();

        return view('user.attendance-register', [
            'user' => $request->user(),
            'formattedDate' => $now->isoFormat('YYYY年M月D日(ddd)'),
            'formattedTime' => $now->format('H:i'),
        ]);
    }

    /**
     * 勤怠一覧の画面を出し、?date= の値で決めた月の全部の日の行を渡す。
     *
     * @param  Request  $request  届いたリクエスト（?date= に表示する月）
     * @return View 勤怠一覧の画面
     */
    public function list(Request $request): View
    {
        $monthView = AttendanceRecord::resolveMonthView($request->query('date'));

        return view('user.user-attendance-list', [
            'date' => $monthView['date'],
            'previousMonth' => $monthView['previousMonth'],
            'nextMonth' => $monthView['nextMonth'],
            'formattedAttendanceRecords' => AttendanceRecord::monthlyRows($request->user(), $monthView['date']),
        ]);
    }

    /**
     * 押したボタンの打刻の時刻を書き、打刻の画面に戻す。
     * 二度押しでも画面が普通に見えるように、今の状態でできない打刻は何も書かずに打刻の画面に戻す。
     * 書き込みの片方だけが残らないように、状態を読むところから打刻を書くところまでを1つのトランザクションにまとめる。
     *
     * @param  StampRequest  $request  押したボタン（action）を確かめたリクエスト
     * @return RedirectResponse 打刻の画面への転送
     */
    public function store(StampRequest $request): RedirectResponse
    {
        $user = $request->user();
        $action = $request->validated('action');

        DB::transaction(function () use ($user, $action): void {
            $attendanceRecord = $user->findTodayAttendanceRecord();
            $status = User::resolveAttendanceStatus($attendanceRecord);

            if ($action === AttendanceRecord::ACTION_CLOCK_IN && $status === User::STATUS_OFF_DUTY) {
                AttendanceRecord::clockIn($user);
            } elseif ($action === AttendanceRecord::ACTION_CLOCK_OUT && $status === User::STATUS_WORKING) {
                $attendanceRecord->clockOut();
            } elseif ($action === AttendanceRecord::ACTION_BREAK_IN && $status === User::STATUS_WORKING) {
                $attendanceRecord->breakIn();
            } elseif ($action === AttendanceRecord::ACTION_BREAK_OUT && $status === User::STATUS_ON_BREAK) {
                $attendanceRecord->breakOut();
            }
        });

        return redirect('/attendance');
    }

    /**
     * 一般ユーザーの勤怠詳細の画面を出す。
     *
     * @param  Request  $request  届いたリクエスト（エラーで戻ったときは送った値を持つ）
     * @param  AttendanceRecord  $attendanceRecord  URL の id で読んだ勤怠
     * @return View 勤怠詳細の画面
     */
    public function show(Request $request, AttendanceRecord $attendanceRecord): View
    {
        $this->authorize('view', $attendanceRecord);

        return $this->renderDetail($request, $attendanceRecord);
    }

    /**
     * 勤怠がない日の勤怠詳細の画面か、その日の勤怠の勤怠詳細への転送を返す。
     * 同じ勤怠の詳細を開く URL を1つにそろえるように、その日の勤怠がもうあれば勤怠の id の勤怠詳細へ移す。
     *
     * @param  Request  $request  届いたリクエスト（エラーで戻ったときは送った値を持つ）
     * @param  string  $date  URL の日付（例：2026-11-03）
     * @return View|RedirectResponse 勤怠詳細の画面か、その日の勤怠の勤怠詳細への転送
     */
    public function showDate(Request $request, string $date): View|RedirectResponse
    {
        $attendanceRecord = $this->findOrNewForDate($request, $date);

        if ($attendanceRecord->exists) {
            return redirect('/attendance/'.$attendanceRecord->id);
        }

        return $this->renderDetail($request, $attendanceRecord);
    }

    /**
     * 修正申請を作り、勤怠詳細の画面へ戻す。
     * 承認待ちの申請がある勤怠には画面に修正のボタンが出なくても送られうるため、承認待ちの申請があるときは申請を作らない。
     *
     * @param  AttendanceDetailRequest  $request  勤怠を直してよい人と入力の決まりを確かめたリクエスト
     * @param  AttendanceRecord  $attendanceRecord  URL の id で読んだ勤怠
     * @return RedirectResponse 勤怠詳細の画面への転送
     */
    public function update(AttendanceDetailRequest $request, AttendanceRecord $attendanceRecord): RedirectResponse
    {
        if ($attendanceRecord->pendingApplication() === null) {
            Application::submit($attendanceRecord, $request->validated());
        }

        return redirect('/attendance/'.$attendanceRecord->id);
    }

    /**
     * 勤怠がない日の修正申請を作り、その日の勤怠詳細の画面へ戻す。
     * 承認待ちの申請がある日には画面に修正のボタンが出なくても送られうるため、承認待ちの申請があるときは申請を作らない。
     *
     * @param  AttendanceDetailRequest  $request  入力の決まりを確かめたリクエスト
     * @param  string  $date  URL の日付（例：2026-11-03）
     * @return RedirectResponse その日の勤怠詳細の画面への転送
     */
    public function updateDate(AttendanceDetailRequest $request, string $date): RedirectResponse
    {
        $attendanceRecord = $this->findOrNewForDate($request, $date);

        if ($attendanceRecord->exists) {
            return redirect('/attendance/'.$attendanceRecord->id);
        }

        if ($attendanceRecord->pendingApplication() === null) {
            Application::submit($attendanceRecord, $request->validated());
        }

        return redirect('/attendance/date/'.$date);
    }

    /**
     * 一般ユーザーの勤怠詳細の画面を作る。
     * 入力の誤りで戻ったときに時刻を打ち直さずに済むように、承認待ちの申請がなければ送った値で時刻、休憩、備考を置き換える。
     * 承認待ちの申請があるときは読み取り専用で出すため、送った値で時刻、休憩、備考を置き換えない。
     *
     * @param  Request  $request  届いたリクエスト（エラーで戻ったときは送った値を持つ）
     * @param  AttendanceRecord  $attendanceRecord  画面に出す勤怠（勤怠がない日は保存していない勤怠）
     * @return View 勤怠詳細の画面
     */
    private function renderDetail(Request $request, AttendanceRecord $attendanceRecord): View
    {
        $application = $attendanceRecord->pendingApplication();
        $detail = $attendanceRecord->toDetailData($application === null ? $request->old() : []);
        $detail['application'] = $application;

        // 勤怠の持ち主は、Policy（show()）と findOrNewForDate()（showDate()）でログインしている人に限られている。そのため、勤怠から人を読み直さずにログインしている人を渡す。
        return view('user.user-detail', [
            'data' => $detail,
            'user' => $request->user(),
        ]);
    }

    /**
     * URL の日付を読み、ログインしている人のその日の勤怠を返す。
     *
     * @param  Request  $request  届いたリクエスト
     * @param  string  $date  URL の日付（例：2026-11-03）
     * @return AttendanceRecord その日の勤怠（勤怠がなければ保存していない勤怠）
     */
    private function findOrNewForDate(Request $request, string $date): AttendanceRecord
    {
        $day = AttendanceRecord::parseDateParameter($date);

        // 今日はまだ出勤を打刻できる。今日より後の日はまだ来ていない。そのため、昨日までの日だけを開ける。
        abort_if($day === null || ! $day->isBefore(today()), 404);

        return AttendanceRecord::firstOrNew(['user_id' => $request->user()->id, 'date' => $day->toDateString()]);
    }
}
