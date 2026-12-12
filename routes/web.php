<?php

use App\Http\Controllers\ParentAuthController;
use App\Http\Controllers\ParentDashboardController;
use App\Http\Controllers\StudentAuthController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Controllers\StudentViolationController;
use App\Http\Controllers\TeacherAuthController;
use App\Http\Controllers\TeacherDashboardController;
use App\Http\Controllers\ViolationCategoryController;
use App\Http\Controllers\ViolationDashboardController;
use App\Http\Controllers\ViolationReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — Sistem Informasi Kesiswaan SMA Negeri Situraja
|--------------------------------------------------------------------------
*/

// --- 1. Halaman Publik (Landing Page) ---
Route::get('/', function () {
    return view('landing');
})->name('home');

// --- 2. Autentikasi Siswa (Khusus NIS) & Guru (NIP + Password) ---
Route::middleware('guest')->group(function () {
    Route::get('/login-siswa', [StudentAuthController::class, 'showLoginForm'])->name('student.login');
    Route::get('/login', [StudentAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login-siswa', [StudentAuthController::class, 'login'])->name('student.login.post');

    Route::get('/login-guru', [TeacherAuthController::class, 'showLoginForm'])->name('teacher.login');
    Route::post('/login-guru', [TeacherAuthController::class, 'login'])->name('teacher.login.post');
});

// --- 3. Area Terproteksi Siswa ---
Route::middleware(['auth', 'student.auth'])->group(function () {
    Route::get('/dashboard-siswa', [StudentDashboardController::class, 'index'])->name('student.dashboard');
    Route::post('/absensi-siswa', [StudentDashboardController::class, 'submitAttendance'])->name('student.attendance.submit');
    Route::post('/izin-siswa', [StudentDashboardController::class, 'submitPermission'])->name('student.permission.submit');
    Route::post('/logout', [StudentAuthController::class, 'logout'])->name('student.logout');
});

// --- 4. Area Terproteksi Guru & Wali Kelas ---
Route::middleware(['auth', 'teacher.auth'])->group(function () {
    Route::get('/dashboard-guru', [TeacherDashboardController::class, 'index'])->name('teacher.dashboard');
    Route::post('/guru/pemeriksaan-kelas', [TeacherDashboardController::class, 'storeClassInspection'])->name('teacher.attendance.inspect');
    Route::get('/guru/pemeriksaan-kelas/export', [TeacherDashboardController::class, 'exportClassInspection'])->name('teacher.attendance.export');
});

Route::post('/logout-guru', [TeacherAuthController::class, 'logout'])
    ->middleware('auth')
    ->name('teacher.logout');

// --- 5. Modul Pelanggaran Siswa (EDUKARA) ---
Route::middleware(['auth'])->prefix('pelanggaran')->group(function () {
    // Halaman 3 — Dashboard Pelanggaran Siswa (FR-18)
    Route::get('/dashboard', [ViolationDashboardController::class, 'index'])
        ->middleware('violation.access:violation.view')
        ->name('violations.dashboard');

    // Halaman 2 — Laporan Pelanggaran Siswa (FR-16) & Ekspor Excel (FR-17)
    Route::get('/laporan', [ViolationReportController::class, 'index'])
        ->middleware('violation.access:report.view')
        ->name('violations.report');
    Route::get('/laporan/export', [ViolationReportController::class, 'export'])
        ->middleware('violation.access:report.export')
        ->name('violations.report.export');

    // Manajemen Jenis Pelanggaran (Khusus Wakasek & Admin)
    Route::get('/jenis', [ViolationCategoryController::class, 'index'])
        ->middleware('violation.access:violation.manage_categories')
        ->name('violation-categories.index');
    Route::post('/jenis', [ViolationCategoryController::class, 'store'])
        ->middleware('violation.access:violation.manage_categories')
        ->name('violation-categories.store');
    Route::put('/jenis/{category}', [ViolationCategoryController::class, 'update'])
        ->middleware('violation.access:violation.manage_categories')
        ->name('violation-categories.update');
    Route::patch('/jenis/{category}/toggle', [ViolationCategoryController::class, 'toggleActive'])
        ->middleware('violation.access:violation.manage_categories')
        ->name('violation-categories.toggle');
    Route::delete('/jenis/{category}', [ViolationCategoryController::class, 'destroy'])
        ->middleware('violation.access:violation.manage_categories')
        ->name('violation-categories.destroy');

    // Halaman 1 — Data & Pencatatan Pelanggaran Siswa
    Route::get('/', [StudentViolationController::class, 'index'])
        ->middleware('violation.access:violation.view')
        ->name('violations.index');
    Route::post('/', [StudentViolationController::class, 'store'])
        ->middleware('violation.access:violation.create')
        ->name('violations.store');
    Route::get('/{violation}', [StudentViolationController::class, 'show'])
        ->middleware('violation.access:violation.view')
        ->whereNumber('violation')
        ->name('violations.show');
    Route::put('/{violation}', [StudentViolationController::class, 'update'])
        ->middleware('violation.access:violation.create')
        ->whereNumber('violation')
        ->name('violations.update');
});

// --- 6. Portal Orang Tua (Login NIS Terisolasi & Dashboard Read-Only) ---
Route::get('/login-orang-tua', [ParentAuthController::class, 'showLoginForm'])->name('parent.login');
Route::post('/login-orang-tua', [ParentAuthController::class, 'login'])->name('parent.login.post');

Route::middleware(['parent.auth'])->group(function () {
    Route::get('/dashboard-orang-tua', [ParentDashboardController::class, 'index'])->name('parent.dashboard');
    Route::post('/logout-orang-tua', [ParentAuthController::class, 'logout'])->name('parent.logout');
});
