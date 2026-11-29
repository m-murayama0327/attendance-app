<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    /**
     * view() などの判定より先に管理者を許す。
     * 管理者は全員の勤怠を確かめて直す役割のため、管理者にはどの勤怠でも許す。
     *
     * @param  User  $user  ログインしている人
     * @return bool|null 管理者なら true、管理者でなければ null
     */
    public function before(User $user): ?bool
    {
        return $user->admin_status ? true : null;
    }

    /**
     * 勤怠を見てよいかを返す。
     *
     * @param  User  $user  ログインしている人
     * @param  AttendanceRecord  $attendanceRecord  見ようとしている勤怠
     * @return bool 見てよいなら true
     */
    public function view(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $attendanceRecord->user_id === $user->id;
    }

    /**
     * 勤怠を直してよいか（一般ユーザーは修正申請、管理者は直接修正）を返す。
     *
     * @param  User  $user  ログインしている人
     * @param  AttendanceRecord  $attendanceRecord  直そうとしている勤怠
     * @return bool 直してよいなら true
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $attendanceRecord->user_id === $user->id;
    }

    /**
     * 勤怠を消してよいかを返す。
     *
     * @param  User  $user  ログインしている人
     * @param  AttendanceRecord  $attendanceRecord  消そうとしている勤怠
     * @return bool 消してよいなら true
     */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $attendanceRecord->user_id === $user->id;
    }
}
