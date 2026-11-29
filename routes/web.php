<?php

use App\Http\Controllers\StudentAuthController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Controllers\TeacherAuthController;
use App\Http\Controllers\TeacherDashboardController;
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
    Route::post('/logout-guru', [TeacherAuthController::class, 'logout'])->name('teacher.logout');
});
