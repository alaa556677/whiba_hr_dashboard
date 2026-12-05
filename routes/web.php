<?php

use App\Http\Controllers\Dashboard\DownloadController;
use App\Http\Controllers\Dashboard\KioskController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('locale/{locale}', function (string $locale) {
    $locale = in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
    session(['locale' => $locale]);
    auth()->user()?->forceFill(['locale' => $locale])->save();

    return back();
})->name('dashboard.locale');

// Dashboard pages outside Filament (need the dashboard login).
Route::middleware('auth')->prefix('admin')->name('dashboard.')->group(function () {
    Route::get('sites/{site}/qr', [KioskController::class, 'show'])->name('sites.qr');
    Route::get('sites/{site}/qr/code', [KioskController::class, 'code'])->name('sites.qr.code');
    Route::get('sites/{site}/qr/static.png', [KioskController::class, 'staticPng'])->name('sites.qr.png');
    Route::get('sites/{site}/qr/static.pdf', [KioskController::class, 'staticPdf'])->name('sites.qr.pdf');

    Route::get('payslips/{payslip}/pdf/{locale}', [DownloadController::class, 'payslip'])->name('payslips.pdf');
    Route::get('payroll/{period}/payslips.zip', [DownloadController::class, 'payslipsZip'])->name('payroll.zip');
    Route::get('documents/{document}', [DownloadController::class, 'document'])->name('documents.download');
    Route::get('requests/{employeeRequest}/files/{index}', [DownloadController::class, 'requestFile'])->whereNumber('index')->name('requests.file');
    Route::get('requests/{employeeRequest}/result', [DownloadController::class, 'requestResult'])->name('requests.result');
});

// Public kiosk for a tablet at the door (signed URL, no login).
Route::middleware('signed')->prefix('kiosk')->name('kiosk.')->group(function () {
    Route::get('sites/{site:uuid}', [KioskController::class, 'publicShow'])->name('show');
    Route::get('sites/{site:uuid}/code', [KioskController::class, 'publicCode'])->name('code');
});
