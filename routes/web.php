<?php

use App\Http\Controllers\Admin\AdminActivityLogController;
use App\Http\Controllers\Admin\AdminAssignmentController;
use App\Http\Controllers\Admin\AdminClassController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminGuardianController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminSettingController;
use App\Http\Controllers\Admin\AdminStudentController;
use App\Http\Controllers\Admin\AdminTeacherController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\ParentAuthController;
use App\Http\Controllers\ParentDashboardController;
use App\Http\Controllers\PjStudentDashboardController;
use App\Http\Controllers\StudentAuthController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Controllers\StudentViolationController;
use App\Http\Controllers\TeacherAuthController;
use App\Http\Controllers\TeacherClassRankingController;
use App\Http\Controllers\TeacherDashboardController;
use App\Http\Controllers\TeacherProfileController;
use App\Http\Controllers\TeacherWarningLetterController;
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
Route::view('/', 'landing')->name('home');

// --- 2. Autentikasi Siswa (Khusus NIS) & Guru (NIP + Password) ---
Route::middleware('guest')->group(function () {
    Route::get('/login-siswa', [StudentAuthController::class, 'showLoginForm'])->name('student.login');
    Route::get('/login', [StudentAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login-siswa', [StudentAuthController::class, 'login'])->name('student.login.post');

    Route::get('/login-guru', [TeacherAuthController::class, 'showLoginForm'])->name('teacher.login');
    Route::post('/login-guru', [TeacherAuthController::class, 'login'])->name('teacher.login.post');
});

// --- 3. Area Terproteksi Siswa & PJ Siswa ---
Route::middleware(['auth', 'student.auth'])->group(function () {
    Route::get('/dashboard-siswa', [StudentDashboardController::class, 'index'])->name('student.dashboard');
    Route::get('/dashboard-pj-siswa', [PjStudentDashboardController::class, 'index'])->name('pj.dashboard');
    Route::post('/pj-siswa/absensi-kelas', [PjStudentDashboardController::class, 'storeClassAttendance'])->name('pj.attendance.store');
    Route::post('/absensi-siswa', [StudentDashboardController::class, 'submitAttendance'])->name('student.attendance.submit');
    Route::post('/izin-siswa', [StudentDashboardController::class, 'submitPermission'])->name('student.permission.submit');
    Route::get('/siswa/import-template', [StudentDashboardController::class, 'downloadClassImportTemplate'])->name('student.import.template');
    Route::post('/siswa/import-siswa', [StudentDashboardController::class, 'importClassStudents'])->name('student.import.store');
    Route::post('/logout', [StudentAuthController::class, 'logout'])->name('student.logout');
});

// --- 4. Area Terproteksi Guru & Wali Kelas ---
Route::middleware(['auth', 'teacher.auth'])->group(function () {
    Route::get('/dashboard-guru', [TeacherDashboardController::class, 'index'])->name('teacher.dashboard');
    Route::get('/dashboard-guru/peringkat-kelas', [TeacherClassRankingController::class, 'index'])->name('teacher.class-ranking');
    Route::get('/dashboard-guru/pelanggaran', [TeacherDashboardController::class, 'violations'])->name('teacher.violations');
    Route::get('/dashboard-guru/sp', [TeacherWarningLetterController::class, 'index'])->name('teacher.warnings.index');
    Route::post('/dashboard-guru/sp', [TeacherWarningLetterController::class, 'store'])->name('teacher.warnings.store');
    Route::put('/dashboard-guru/sp/{warningLetter}', [TeacherWarningLetterController::class, 'update'])->name('teacher.warnings.update');
    Route::patch('/dashboard-guru/sp/{warningLetter}/toggle', [TeacherWarningLetterController::class, 'toggleStatus'])->name('teacher.warnings.toggle');
    Route::delete('/dashboard-guru/sp/{warningLetter}', [TeacherWarningLetterController::class, 'destroy'])->name('teacher.warnings.destroy');
    Route::get('/dashboard-guru/profil', [TeacherProfileController::class, 'index'])->name('teacher.profile.index');
    Route::put('/dashboard-guru/profil', [TeacherProfileController::class, 'updateProfile'])->name('teacher.profile.update');
    Route::put('/dashboard-guru/profil/password', [TeacherProfileController::class, 'updatePassword'])->name('teacher.profile.password');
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

// --- 7. Area Terproteksi Administrator Sistem EDUKARA ---
Route::middleware(['auth', 'admin.auth'])->prefix('admin')->name('admin.')->group(function () {
    // A. Dashboard Administrasi Sistem
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/log-aktivitas', [AdminActivityLogController::class, 'index'])->name('activity-logs.index');

    // B. Manajemen Pengguna
    Route::middleware('admin.auth:user.manage')->group(function () {
        Route::get('/pengguna', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/pengguna', [AdminUserController::class, 'store'])->name('users.store');
        Route::put('/pengguna/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::patch('/pengguna/{user}/toggle', [AdminUserController::class, 'toggleStatus'])->name('users.toggle');
        Route::post('/pengguna/{user}/reset-kredensial', [AdminUserController::class, 'resetCredentials'])->name('users.reset');
        Route::delete('/pengguna/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
    });

    // C. Manajemen Data Siswa
    Route::middleware('admin.auth:master.students')->group(function () {
        Route::get('/siswa', [AdminStudentController::class, 'index'])->name('students.index');
        Route::get('/siswa/template-excel', [AdminStudentController::class, 'downloadTemplate'])->name('students.import-template');
        Route::post('/siswa/import-excel', [AdminStudentController::class, 'importExcel'])->name('students.import');
        Route::post('/siswa', [AdminStudentController::class, 'store'])->name('students.store');
        Route::put('/siswa/{student}', [AdminStudentController::class, 'update'])->name('students.update');
        Route::delete('/siswa/{student}', [AdminStudentController::class, 'destroy'])->name('students.destroy');
        Route::post('/siswa/{student}/kelas', [AdminStudentController::class, 'assignClass'])->name('students.assign-class');
    });

    // D. Manajemen Data Guru
    Route::middleware('admin.auth:master.teachers')->group(function () {
        Route::get('/guru', [AdminTeacherController::class, 'index'])->name('teachers.index');
        Route::get('/guru/template-excel', [AdminTeacherController::class, 'downloadTemplate'])->name('teachers.import-template');
        Route::post('/guru/import-excel', [AdminTeacherController::class, 'importExcel'])->name('teachers.import');
        Route::post('/guru', [AdminTeacherController::class, 'store'])->name('teachers.store');
        Route::put('/guru/{teacher}', [AdminTeacherController::class, 'update'])->name('teachers.update');
        Route::delete('/guru/{teacher}', [AdminTeacherController::class, 'destroy'])->name('teachers.destroy');
    });

    // E. Manajemen Data Orang Tua & Relasi Siswa
    Route::middleware('admin.auth:master.guardians')->group(function () {
        Route::get('/orang-tua', [AdminGuardianController::class, 'index'])->name('guardians.index');
        Route::post('/orang-tua', [AdminGuardianController::class, 'store'])->name('guardians.store');
        Route::put('/orang-tua/{guardian}', [AdminGuardianController::class, 'update'])->name('guardians.update');
        Route::delete('/orang-tua/{guardian}', [AdminGuardianController::class, 'destroy'])->name('guardians.destroy');
        Route::post('/orang-tua/{guardian}/hubungkan', [AdminGuardianController::class, 'attachStudent'])->name('guardians.attach');
        Route::delete('/orang-tua/{guardian}/putuskan/{student}', [AdminGuardianController::class, 'detachStudent'])->name('guardians.detach');
    });

    // F. Manajemen Data Kelas & Tahun Ajaran
    Route::middleware('admin.auth:master.academic')->group(function () {
        Route::get('/kelas', [AdminClassController::class, 'index'])->name('classes.index');
        Route::post('/kelas', [AdminClassController::class, 'store'])->name('classes.store');
        Route::put('/kelas/{schoolClass}', [AdminClassController::class, 'update'])->name('classes.update');
        Route::delete('/kelas/{schoolClass}', [AdminClassController::class, 'destroy'])->name('classes.destroy');
        Route::post('/tahun-ajaran', [AdminClassController::class, 'storeAcademicYear'])->name('academic-years.store');
        Route::patch('/tahun-ajaran/{academicYear}/aktifkan', [AdminClassController::class, 'activateAcademicYear'])->name('academic-years.activate');

        // G. Manajemen Penugasan (Wali Kelas & PJ Siswa)
        Route::get('/penugasan', [AdminAssignmentController::class, 'index'])->name('assignments.index');
        Route::post('/penugasan/wali-kelas', [AdminAssignmentController::class, 'assignHomeroom'])->name('assignments.homeroom');
        Route::post('/penugasan/pj-kelas', [AdminAssignmentController::class, 'assignClassOfficer'])->name('assignments.class-officer');
        Route::delete('/penugasan/pj-kelas/{schoolClass}', [AdminAssignmentController::class, 'removeClassOfficer'])->name('assignments.class-officer.destroy');
    });

    // I. Role dan Hak Akses (RBAC)
    Route::middleware('admin.auth:role.manage')->group(function () {
        Route::get('/role-akses', [AdminRoleController::class, 'index'])->name('roles.index');
        Route::put('/role-akses/{role}/izin', [AdminRoleController::class, 'updatePermissions'])->name('roles.permissions.update');
    });

    // J. Pengaturan Sistem
    Route::middleware('admin.auth:settings.manage')->group(function () {
        Route::get('/pengaturan', [AdminSettingController::class, 'index'])->name('settings.index');
        Route::put('/pengaturan/sekolah', [AdminSettingController::class, 'updateSchool'])->name('settings.school.update');
        Route::put('/pengaturan/profil', [AdminSettingController::class, 'updateProfile'])->name('settings.profile.update');
    });
});
