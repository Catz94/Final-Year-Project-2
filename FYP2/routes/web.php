<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\StaffPasswordController;
use App\Http\Controllers\VoiceInterviewController;
use App\Http\Middleware\AdminSessionMiddleware;

// 1. 患者端：身份验证界面
Route::get('/patient-ui', [PatientController::class, 'showVerification'])->name('patient-ui');
Route::post('/patient/verify', [PatientController::class, 'verifyIdentity'])->name('patient.verify');
Route::post('/patient/scan-result', [PatientController::class, 'scanResult'])->middleware('throttle:20,1')->name('patient.scan-result');
Route::get('/patient-registration', [PatientController::class, 'showRegistration'])->name('patient.registration');
Route::get('/patient-registration-keyboard', [PatientController::class, 'showRegistrationWithKeyboard'])->name('patient.registration.keyboard');
Route::post('/patient-registration', [PatientController::class, 'register'])->name('patient.register');

Route::get('/patient/visit-choice', [PatientController::class, 'visitChoice'])->name('patient.visit-choice');
Route::get('/patient/follow-ups', [PatientController::class, 'followUps'])->name('patient.follow-ups');
Route::post('/patient/follow-ups/{summaryId}', [PatientController::class, 'checkInFollowUp'])->whereNumber('summaryId')->name('patient.follow-ups.check-in');

// Keep older kiosk links working while the canonical route uses kebab-case.
Route::get('/patientUI', fn () => redirect()->route('patient-ui'));

// 2. 患者端：语音症状采集界面
Route::get('/voice-sync', [VoiceInterviewController::class, 'page'])->name('voice-sync');
Route::post('/voice-sync/transcribe', [VoiceInterviewController::class, 'transcribe'])->middleware('throttle:30,1,voice-transcribe:')->name('voice-sync.transcribe');
Route::post('/voice-sync/interview', [VoiceInterviewController::class, 'interview'])->middleware('throttle:60,1,voice-interview:')->name('voice-sync.interview');
Route::post('/voice-sync/submit', [VoiceInterviewController::class, 'submit'])->middleware('throttle:10,1,voice-submit:')->name('voice-sync.submit');
Route::get('/voiceSync', fn () => redirect()->route('voice-sync'));

// 3. 患者端：队列凭证打印界面
Route::get('/ticket-printing', [VoiceInterviewController::class, 'ticket'])->name('ticket-printing');

// 4. 员工端：登录界面
Route::get('/staff-login', function () {
    return view('staffLogin');
})->name('staff-login');
Route::get('/staff/password/forgot', [StaffPasswordController::class, 'requestForm'])->name('staff.password.request');
Route::post('/staff/password/forgot', [StaffPasswordController::class, 'sendResetLink'])->middleware('throttle:8,1')->name('staff.password.email');
Route::get('/staff/password/reset', [StaffPasswordController::class, 'resetForm'])->middleware('throttle:30,1')->name('staff.password.reset.form');
Route::post('/staff/password/reset', [StaffPasswordController::class, 'resetPassword'])->middleware('throttle:8,1')->name('staff.password.reset');
Route::view('/staff/help', 'staffHelp')->name('staff.help');

// 医生工作台
Route::get('/doctor-dashboard', [DoctorController::class, 'index']);
Route::get('/doctor/queue', [DoctorController::class, 'queue'])->name('doctor.queue');
Route::post('/doctor/save-verify', [DoctorController::class, 'saveVerify']);
Route::post('/doctor/transfer', [DoctorController::class, 'transfer'])->name('doctor.transfer');

// 6. 管理员工作台及管理页面
Route::middleware(AdminSessionMiddleware::class)->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/search', [AdminController::class, 'search'])->name('search');
    Route::get('/patient-logs', [AdminController::class, 'patientLogs'])->name('patient-logs');
    Route::get('/patient-logs/{summaryId}', [AdminController::class, 'showPatientLog'])->whereNumber('summaryId')->name('patient-logs.show');
    Route::get('/staff', [AdminController::class, 'staffManagement'])->name('staff');
    Route::post('/staff/doctors', [AdminController::class, 'storeDoctor'])->name('staff.doctors.store');
    Route::put('/staff/doctors/{doctorId}', [AdminController::class, 'updateDoctor'])->name('staff.doctors.update');
    Route::post('/departments', [AdminController::class, 'storeDepartment'])->name('departments.store');
    Route::put('/departments/{departmentId}', [AdminController::class, 'updateDepartment'])->name('departments.update');
    Route::delete('/departments/{departmentId}', [AdminController::class, 'deleteDepartment'])->name('departments.delete');
    Route::get('/analytics', [AdminController::class, 'analytics'])->name('analytics');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::put('/settings/whisper', [AdminController::class, 'updateWhisperSettings'])->name('settings.whisper.update');
    Route::put('/settings/interview-timing', [AdminController::class, 'updateInterviewTiming'])->name('settings.interview-timing.update');
    Route::get('/logout', [AdminController::class, 'logout'])->name('logout');
});
Route::get('/admin-dashboard', fn () => redirect()->route('admin.dashboard'));

// 处理登录 POST 请求
Route::post('/login', [AuthController::class, 'login']);

