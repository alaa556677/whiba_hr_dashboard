<?php

use App\Http\Controllers\Api\V1\AppInfoController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustodyController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PolicyController;
use App\Http\Controllers\Api\V1\RequestController;
use App\Http\Controllers\Api\V1\SalaryController;
use Illuminate\Support\Facades\Route;

/*
| Mobile API (spec 6). Employees only; no register endpoint (admins create employees).
*/
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('app/info', AppInfoController::class)->name('app.info');

    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('login', 'login')->middleware('throttle:login')->name('login');
        Route::post('otp/send', 'otpSend')->middleware('throttle:otp')->name('otp.send');
        Route::post('otp/verify', 'otpVerify')->middleware('throttle:login')->name('otp.verify');
        Route::post('forgot-password', 'forgotPassword')->middleware('throttle:otp')->name('forgot-password');
        Route::post('forgot-password/verify', 'forgotPasswordVerify')->middleware('throttle:login')->name('forgot-password.verify');
        Route::post('reset-password', 'resetPassword')->middleware('throttle:login')->name('reset-password');

        Route::middleware(['auth:sanctum', 'employee.active'])->group(function () {
            Route::post('change-password', 'changePassword')->name('change-password');
            Route::post('logout', 'logout')->name('logout');
        });
    });

    Route::middleware(['auth:sanctum', 'employee.active', 'password.changed'])->group(function () {
        Route::get('me', [MeController::class, 'show'])->name('me');
        Route::patch('me/settings', [MeController::class, 'updateSettings'])->name('me.settings');

        Route::get('home', HomeController::class)->name('home');

        Route::prefix('attendance')->name('attendance.')->controller(AttendanceController::class)->group(function () {
            Route::get('sites', 'sites')->name('sites');
            Route::get('config', 'config')->name('config');
            Route::post('scan', 'scan')->middleware('throttle:scan')->name('scan');
            Route::get('today', 'today')->name('today');
            Route::get('month', 'month')->name('month');
        });

        Route::prefix('requests')->name('requests.')->controller(RequestController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('form-data', 'formData')->name('form-data');
            Route::get('{employeeRequest}', 'show')->whereNumber('employeeRequest')->name('show');
            Route::post('{employeeRequest}/cancel', 'cancel')->whereNumber('employeeRequest')->name('cancel');
            Route::get('{employeeRequest}/files/{index}', 'file')->whereNumber(['employeeRequest', 'index'])->name('files');
            Route::get('{employeeRequest}/result', 'result')->whereNumber('employeeRequest')->name('result');
        });

        Route::get('leaves/summary', [LeaveController::class, 'summary'])->name('leaves.summary');
        Route::get('leaves/requests', [LeaveController::class, 'requests'])->name('leaves.requests');
        Route::get('holidays/upcoming', [LeaveController::class, 'holidays'])->name('holidays.upcoming');

        Route::controller(SalaryController::class)->group(function () {
            Route::get('payslips', 'index')->name('payslips.index');
            Route::get('payslips/{year}/{month}', 'show')->whereNumber(['year', 'month'])->name('payslips.show');
            Route::get('payslips/{year}/{month}/pdf', 'pdf')->whereNumber(['year', 'month'])->name('payslips.pdf');
            Route::get('benefits', 'benefits')->name('benefits');
            Route::get('deductions', 'deductions')->name('deductions');
        });

        Route::get('loans/current', [LoanController::class, 'current'])->name('loans.current');
        Route::get('loans', [LoanController::class, 'index'])->name('loans.index');

        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('documents/{document}/download', [DocumentController::class, 'download'])->whereNumber('document')->name('documents.download');

        Route::get('policy', PolicyController::class)->name('policy');

        Route::get('custody', CustodyController::class)->name('custody');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');
    });
});
