<?php

use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ReportController;
use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', HomeController::class);
Route::get('/admin/login', [AuthenticatedSessionController::class, 'create'])->middleware('guest:web');
Route::post('/admin/login', [AuthenticatedSessionController::class, 'store'])->middleware(['guest:web', 'throttle:login']);
Route::post('/admin/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('admin');
Route::middleware('admin')->group(function (): void {
    Route::get('/admin/attendance/list', [AdminAttendanceController::class, 'index']);
    Route::get('/admin/attendance/staff/{id}', [AdminAttendanceController::class, 'staff'])->whereNumber('id');
    Route::get('/admin/attendance/staff/{id}/date/{date}', [AdminAttendanceController::class, 'showDate'])->whereNumber('id');
    Route::post('/admin/attendance/staff/{id}/date/{date}', [AdminAttendanceController::class, 'updateDate'])->whereNumber('id');
    Route::post('/export', [AdminAttendanceController::class, 'export']);
    Route::get('/admin/attendance/{attendanceRecord}', [AdminAttendanceController::class, 'show'])->whereNumber('attendanceRecord');
    Route::get('/admin/staff/list', [StaffController::class, 'index']);
    Route::get('/stamp_correction_request/approve/{attendance_correct_request_id}', [AdminApplicationController::class, 'show'])->whereNumber('attendance_correct_request_id');
    Route::post('/stamp_correction_request/approve/{attendance_correct_request_id}', [AdminApplicationController::class, 'approve'])->whereNumber('attendance_correct_request_id');
});
Route::middleware(['auth', 'general', 'verified'])->group(function (): void {
    Route::get('/attendance', [AttendanceController::class, 'index']);
    Route::post('/attendance', [AttendanceController::class, 'store']);
    Route::get('/attendance/list', [AttendanceController::class, 'list']);
    Route::get('/attendance/detail/{attendanceRecord}', [AttendanceController::class, 'show'])->whereNumber('attendanceRecord');
    Route::get('/attendance/date/{date}', [AttendanceController::class, 'showDate']);
    Route::post('/attendance/date/{date}', [AttendanceController::class, 'updateDate']);
    Route::get('/application/{application}', [ApplicationController::class, 'show'])->whereNumber('application');
    Route::get('/attendance/report', [ReportController::class, 'index']);
});
Route::middleware(['auth', 'verified'])->group(function (): void {
    // 提供された Blade が一般ユーザーと管理者で同じパスを使うため、ログインしている人の役割を見て呼ぶコントローラーを分ける。
    $callByRole = function (Request $request, string $generalController, string $adminController, string $method, array $parameters = []): mixed {
        $controller = $request->user()->admin_status ? $adminController : $generalController;

        return app()->call([app($controller), $method], $parameters);
    };

    Route::get('/attendance/{attendanceRecord}', function (Request $request, AttendanceRecord $attendanceRecord) use ($callByRole): mixed {
        return $callByRole($request, AttendanceController::class, AdminAttendanceController::class, 'show', ['attendanceRecord' => $attendanceRecord]);
    })->whereNumber('attendanceRecord');
    Route::post('/attendance/{attendanceRecord}', function (Request $request, AttendanceRecord $attendanceRecord) use ($callByRole): mixed {
        return $callByRole($request, AttendanceController::class, AdminAttendanceController::class, 'update', ['attendanceRecord' => $attendanceRecord]);
    })->whereNumber('attendanceRecord');
    Route::get('/stamp_correction_request/list', function (Request $request) use ($callByRole): mixed {
        return $callByRole($request, ApplicationController::class, AdminApplicationController::class, 'index');
    });
});
