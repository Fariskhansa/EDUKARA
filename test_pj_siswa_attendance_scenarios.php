<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

$bootReq = Illuminate\Http\Request::create('/login-siswa', 'GET');
$bootSession = $app['session']->driver();
$bootSession->start();
$bootReq->setLaravelSession($bootSession);
$kernel->handle($bootReq);

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\AttendanceSubmission;
use App\Models\AttendanceValidation;
use App\Models\ClassEnrollment;
use App\Models\ClassOfficer;
use App\Models\ClassQrCode;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

echo "====================================================================\n";
echo " PENGUJIAN ROLE PJ SISWA, ABSENSI KELAS & DASHBOARD MONITORING SISWA\n";
echo "====================================================================\n\n";

$results = [];

function runPjTest(string $name, callable $callback): void
{
    global $results;
    try {
        $msg = $callback();
        $results[] = ['name' => $name, 'status' => 'PASS', 'details' => $msg];
        echo " [PASS] {$name}\n        -> {$msg}\n";
    } catch (\Throwable $e) {
        $results[] = ['name' => $name, 'status' => 'FAIL', 'details' => $e->getMessage()];
        echo " [FAIL] {$name}\n        -> ERROR: " . $e->getMessage() . "\n";
    }
}

function sendPjReq($kernel, $app, string $method, string $uri, array $data = [], bool $json = false)
{
    $session = $app['session']->driver();
    if (!$session->isStarted()) {
        $session->start();
    }
    if (strtoupper($method) !== 'GET') {
        $data['_token'] = $session->token();
    }
    $req = Request::create($uri, $method, $data);
    if ($json) {
        $req->headers->set('Accept', 'application/json');
    }
    $req->setLaravelSession($session);
    return $kernel->handle($req);
}

$admin = User::where('username', 'admin')->firstOrFail();
$activeYear = AcademicYear::where('is_active', true)->firstOrFail();
$siswaRoleId = Role::where('name', 'siswa')->value('id');
$guruRoleId = Role::where('name', 'guru')->value('id');
$today = Carbon::now('Asia/Jakarta')->toDateString();

$beforeLogId = (int) (ActivityLog::max('id') ?? 0);
$createdUserIds = [];
$createdStudentIds = [];
$createdTeacherIds = [];
$createdClassIds = [];

try {
    // Siapkan 2 kelas, 1 guru wali kelas, 4 siswa kelas A, 1 siswa kelas B
    $teacherUser = User::create([
        'name' => 'Guru Uji PJ',
        'username' => 'guru_uji_pj_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $teacherUser->id;
    $teacherUser->roles()->attach($guruRoleId, ['assigned_by' => $admin->id, 'assigned_at' => now()]);

    $teacher = Teacher::create([
        'user_id' => $teacherUser->id,
        'nip' => '199012122020121999',
        'full_name' => 'Guru Uji PJ',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $teacher->id;

    $otherTeacherUser = User::create([
        'name' => 'Guru Lain Uji PJ',
        'username' => 'guru_lain_pj_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $otherTeacherUser->id;
    $otherTeacherUser->roles()->attach($guruRoleId, ['assigned_by' => $admin->id, 'assigned_at' => now()]);

    $otherTeacher = Teacher::create([
        'user_id' => $otherTeacherUser->id,
        'nip' => '199012122020121998',
        'full_name' => 'Guru Lain Uji PJ',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $otherTeacher->id;

    $classA = SchoolClass::create([
        'academic_year_id' => $activeYear->id,
        'name' => 'X-PJ-A',
        'grade_level' => 10,
        'program' => 'Umum',
        'homeroom_teacher_id' => $teacher->id,
        'is_active' => true,
    ]);
    $createdClassIds[] = $classA->id;

    $classB = SchoolClass::create([
        'academic_year_id' => $activeYear->id,
        'name' => 'X-PJ-B',
        'grade_level' => 10,
        'program' => 'Umum',
        'is_active' => true,
    ]);
    $createdClassIds[] = $classB->id;

    $mkStudent = function (string $nis, string $name, SchoolClass $cls) use (&$createdUserIds, &$createdStudentIds, $siswaRoleId, $activeYear) {
        $u = User::create([
            'name' => $name,
            'password' => null,
            'is_active' => true,
        ]);
        $createdUserIds[] = $u->id;
        $u->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

        $s = Student::create([
            'user_id' => $u->id,
            'nis' => $nis,
            'full_name' => $name,
            'gender' => 'L',
            'status' => 'aktif',
        ]);
        $createdStudentIds[] = $s->id;

        ClassEnrollment::create([
            'student_id' => $s->id,
            'class_id' => $cls->id,
            'academic_year_id' => $activeYear->id,
            'enrolled_at' => now()->toDateString(),
        ]);

        return $s->load('user');
    };

    $sPj = $mkStudent('7700101', 'Aldi PJ Uji', $classA);
    $s2 = $mkStudent('7700102', 'Bima Uji', $classA);
    $s3 = $mkStudent('7700103', 'Cici Uji', $classA);
    $s4 = $mkStudent('7700104', 'Deni Uji', $classA);
    $sOther = $mkStudent('7700201', 'Eko Kelas Lain', $classB);

    // 1. RBAC Migration Verification
    runPjTest('1. RBAC migration: role pj_siswa & siswa monitoring-only + GPS flag tersimpan', function () {
        $pjRole = Role::with('permissions')->where('name', 'pj_siswa')->first();
        if (!$pjRole) {
            throw new Exception('Role pj_siswa tidak ditemukan.');
        }
        $pjPerms = $pjRole->permissions->pluck('name')->sort()->values()->all();
        foreach (['attendance.class_submit', 'attendance.view_own', 'violation.view_own', 'master.students_class_import'] as $req) {
            if (!in_array($req, $pjPerms, true)) {
                throw new Exception("Permission '{$req}' tidak terpasang di role pj_siswa.");
            }
        }

        $siswaRole = Role::with('permissions')->where('name', 'siswa')->firstOrFail();
        $siswaPerms = $siswaRole->permissions->pluck('name')->sort()->values()->all();
        if ($siswaPerms !== ['attendance.view_own', 'violation.view_own']) {
            throw new Exception('Permission role siswa harus hanya attendance.view_own & violation.view_own, aktual: ' . implode(', ', $siswaPerms));
        }

        if (!Permission::where('name', 'attendance.submit')->exists()) {
            throw new Exception('Permission attendance.submit seharusnya tetap tersimpan di tabel permissions untuk diaktifkan kembali nanti.');
        }

        $selfCheckin = SchoolSetting::get('attendance.self_checkin_enabled', null);
        if ($selfCheckin === null || filter_var($selfCheckin, FILTER_VALIDATE_BOOLEAN) !== false) {
            throw new Exception('Setting attendance.self_checkin_enabled harus bernilai false secara default.');
        }

        return 'Role pj_siswa aktif, role siswa monitoring-only (tanpa attendance.submit), permission & flag GPS tetap tersimpan.';
    });

    // 2. Admin assigns & revokes PJ Siswa syncing role pj_siswa
    runPjTest('2. Admin menetapkan & mencabut PJ Siswa menyinkronkan role pj_siswa', function () use ($kernel, $app, $admin, $classA, $sPj, $s2) {
        Auth::login($admin);
        $rAssign = sendPjReq($kernel, $app, 'POST', '/admin/penugasan/pj-kelas', [
            'class_id' => $classA->id,
            'student_id' => $sPj->id,
        ], true);
        if ($rAssign->getStatusCode() !== 200) {
            throw new Exception('Gagal menetapkan PJ Siswa: ' . $rAssign->getContent());
        }

        $sPj->user->unsetRelation('roles');
        if (!$sPj->user->hasRole('pj_siswa')) {
            throw new Exception('Role pj_siswa tidak terpasang otomatis saat ditetapkan.');
        }

        // Ganti ke s2 -> sPj kehilangan role pj_siswa, s2 mendapatkannya
        $rSwap = sendPjReq($kernel, $app, 'POST', '/admin/penugasan/pj-kelas', [
            'class_id' => $classA->id,
            'student_id' => $s2->id,
        ], true);
        if ($rSwap->getStatusCode() !== 200) {
            throw new Exception('Gagal mengganti PJ Siswa: ' . $rSwap->getContent());
        }
        $sPj->user->unsetRelation('roles');
        $s2->user->unsetRelation('roles');
        if ($sPj->user->hasRole('pj_siswa') || !$s2->user->hasRole('pj_siswa')) {
            throw new Exception('Sinkronisasi role saat pergantian PJ Siswa gagal.');
        }

        // Kembalikan ke sPj untuk tes selanjutnya
        sendPjReq($kernel, $app, 'POST', '/admin/penugasan/pj-kelas', [
            'class_id' => $classA->id,
            'student_id' => $sPj->id,
        ], true);

        return 'Penetapan & pergantian PJ Siswa otomatis menyinkronkan role RBAC pj_siswa.';
    });

    // 3. Login redirect: siswa biasa -> /dashboard-siswa, PJ Siswa -> /dashboard-pj-siswa
    runPjTest('3. Login NIS mengarahkan siswa biasa ke /dashboard-siswa & PJ Siswa ke /dashboard-pj-siswa', function () use ($kernel, $app, $sPj, $s2) {
        Auth::logout();
        $app['session']->driver()->invalidate();
        $app['session']->driver()->regenerateToken();
        RateLimiter::clear('student-login:127.0.0.1');

        $rReg = sendPjReq($kernel, $app, 'POST', '/login-siswa', ['nis' => $s2->nis]);
        $locReg = (string) $rReg->headers->get('Location', '');
        if ($rReg->getStatusCode() !== 302 || !str_contains($locReg, '/dashboard-siswa')) {
            throw new Exception("Siswa biasa seharusnya diarahkan ke /dashboard-siswa, dapat {$rReg->getStatusCode()} -> {$locReg}");
        }

        Auth::logout();
        $app['session']->driver()->invalidate();
        $app['session']->driver()->regenerateToken();
        RateLimiter::clear('student-login:127.0.0.1');

        $rPj = sendPjReq($kernel, $app, 'POST', '/login-siswa', ['nis' => $sPj->nis]);
        $locPj = (string) $rPj->headers->get('Location', '');
        if ($rPj->getStatusCode() !== 302 || !str_contains($locPj, '/dashboard-pj-siswa')) {
            throw new Exception("PJ Siswa seharusnya diarahkan ke /dashboard-pj-siswa, dapat {$rPj->getStatusCode()} -> {$locPj}");
        }

        return 'Siswa biasa -> /dashboard-siswa; PJ Siswa -> /dashboard-pj-siswa.';
    });

    // 4. Dashboard Siswa monitoring-only & endpoint absensi/izin/PJ terblokir 403
    runPjTest('4. Dashboard Siswa hanya monitoring & endpoint absensi/izin/PJ diblokir 403', function () use ($kernel, $app, $s2, $today) {
        Auth::login($s2->user);

        $rDash = sendPjReq($kernel, $app, 'GET', '/dashboard-siswa');
        if ($rDash->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-siswa gagal: HTTP ' . $rDash->getStatusCode());
        }
        $html = $rDash->getContent();
        if (!str_contains($html, 'Monitoring Kehadiran') || !str_contains($html, 'Monitoring Pelanggaran')) {
            throw new Exception('Dashboard Siswa tidak menampilkan kartu Monitoring Kehadiran / Monitoring Pelanggaran.');
        }
        foreach (['modalAbsensi', 'modalIzin', 'bukaModalAbsensi', 'bukaModalIzin', 'Pengajuan Izin', 'Dispensasi Lomba', 'navigator.geolocation'] as $forbidden) {
            if (str_contains($html, $forbidden)) {
                throw new Exception("Dashboard Siswa masih memuat elemen yang harus dihapus: '{$forbidden}'.");
            }
        }

        $rSelf = sendPjReq($kernel, $app, 'POST', '/absensi-siswa', [
            'latitude' => -6.8409,
            'longitude' => 108.0172,
        ], true);
        if ($rSelf->getStatusCode() !== 403) {
            throw new Exception('POST /absensi-siswa seharusnya 403, dapat ' . $rSelf->getStatusCode());
        }

        $rPerm = sendPjReq($kernel, $app, 'POST', '/izin-siswa', [
            'permission_type' => 'sakit',
            'date' => $today,
            'notes' => 'Demam',
        ], true);
        if ($rPerm->getStatusCode() !== 403) {
            throw new Exception('POST /izin-siswa seharusnya 403, dapat ' . $rPerm->getStatusCode());
        }

        $rPjView = sendPjReq($kernel, $app, 'GET', '/dashboard-pj-siswa');
        if ($rPjView->getStatusCode() !== 403) {
            throw new Exception('Siswa biasa seharusnya 403 di /dashboard-pj-siswa, dapat ' . $rPjView->getStatusCode());
        }

        $rPjPost = sendPjReq($kernel, $app, 'POST', '/pj-siswa/absensi-kelas', [
            'date' => $today,
            'students' => [$s2->id => ['attendance_type' => 'hadir']],
        ], true);
        if ($rPjPost->getStatusCode() !== 403) {
            throw new Exception('Siswa biasa seharusnya 403 di POST /pj-siswa/absensi-kelas, dapat ' . $rPjPost->getStatusCode());
        }

        return 'Dashboard Siswa bersih (monitoring-only), tanpa GPS/batas waktu/izin; seluruh endpoint terlarang mengembalikan 403.';
    });

    // 5. Dashboard PJ Siswa default semua hadir & simpan absensi (termasuk proteksi lintas kelas)
    runPjTest('5. Dashboard PJ Siswa default Hadir, simpan absensi kelas, & abaikan siswa kelas lain', function () use ($kernel, $app, $sPj, $s2, $s3, $s4, $sOther, $today) {
        Auth::login($sPj->user);

        $rView = sendPjReq($kernel, $app, 'GET', '/dashboard-pj-siswa?date=' . $today);
        if ($rView->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-pj-siswa gagal: HTTP ' . $rView->getStatusCode());
        }
        $html = $rView->getContent();
        foreach ([$sPj->full_name, $s2->full_name, $s3->full_name, $s4->full_name] as $name) {
            if (!str_contains($html, $name)) {
                throw new Exception("Siswa '{$name}' tidak tampil di daftar absensi PJ Siswa.");
            }
        }
        if (str_contains($html, $sOther->full_name)) {
            throw new Exception('Siswa dari kelas lain ikut tampil di Dashboard PJ Siswa!');
        }
        foreach (['navigator.geolocation', '06.30', '06:30', 'Batas Tepat Waktu'] as $forbidden) {
            if (str_contains($html, $forbidden)) {
                throw new Exception("Dashboard PJ Siswa masih menampilkan elemen GPS/batas waktu: '{$forbidden}'.");
            }
        }

        $rSave = sendPjReq($kernel, $app, 'POST', '/pj-siswa/absensi-kelas', [
            'date' => $today,
            'students' => [
                $sPj->id => ['attendance_type' => 'hadir', 'notes' => ''],
                $s2->id => ['attendance_type' => 'sakit', 'notes' => 'Demam tinggi'],
                $s3->id => ['attendance_type' => 'alpa', 'notes' => ''],
                $s4->id => ['attendance_type' => 'hadir', 'notes' => ''],
                $sOther->id => ['attendance_type' => 'alpa', 'notes' => 'Coba lintas kelas'],
            ],
        ], true);

        if ($rSave->getStatusCode() !== 200) {
            throw new Exception('POST /pj-siswa/absensi-kelas gagal: HTTP ' . $rSave->getStatusCode() . ' ' . $rSave->getContent());
        }

        $subS2 = AttendanceSubmission::where('student_id', $s2->id)->whereDate('submitted_at', $today)->first();
        $subS3 = AttendanceSubmission::where('student_id', $s3->id)->whereDate('submitted_at', $today)->first();
        $subOther = AttendanceSubmission::where('student_id', $sOther->id)->whereDate('submitted_at', $today)->first();

        if (!$subS2 || $subS2->attendance_type !== 'sakit' || $subS2->status !== 'pending' || $subS2->notes !== 'Demam tinggi') {
            throw new Exception('Data sakit siswa s2 seharusnya tersimpan dengan status pending menunggu verifikasi Wali Kelas.');
        }
        if (!$subS3 || $subS3->attendance_type !== 'alpa' || $subS3->status !== 'pending') {
            throw new Exception('Data alpa siswa s3 seharusnya tersimpan dengan status pending menunggu verifikasi Wali Kelas.');
        }
        if ($subOther !== null) {
            throw new Exception('Keamanan lintas kelas gagal: siswa kelas lain ikut tersimpan!');
        }
        if (AttendanceValidation::where('attendance_submission_id', $subS2->id)->exists()) {
            throw new Exception('AttendanceValidation tidak boleh dibuat sebelum Wali Kelas memverifikasi!');
        }

        return 'Absensi 4 siswa tersimpan sebagai pending (menunggu verifikasi Wali Kelas); siswa kelas lain diabaikan.';
    });

    // 6. Verifikasi Wali Kelas menjadi gerbang sebelum tampil di Monitoring Siswa & Orang Tua
    runPjTest('6. Absensi PJ tersembunyi sebelum diverifikasi, ditolak bagi guru bukan wali kelas, dan tampil setelah diverifikasi Wali Kelas', function () use ($kernel, $app, $sPj, $s2, $s3, $s4, $teacherUser, $otherTeacherUser, $classA, $today) {
        // 6a. Sebelum diverifikasi: Monitoring Siswa menampilkan status menunggu, bukan Sakit/Demam tinggi
        Auth::login($s2->user);
        $beforeStudentHtml = sendPjReq($kernel, $app, 'GET', '/dashboard-siswa')->getContent();
        if (str_contains($beforeStudentHtml, 'Status Kehadiran Hari Ini: Sakit') || str_contains($beforeStudentHtml, 'Demam tinggi')) {
            throw new Exception('Monitoring Siswa s2 seharusnya belum menampilkan hasil absensi sebelum diverifikasi Wali Kelas.');
        }
        if (!str_contains($beforeStudentHtml, 'Menunggu Verifikasi Wali Kelas')) {
            throw new Exception('Monitoring Siswa s2 seharusnya menampilkan indikator Menunggu Verifikasi Wali Kelas.');
        }

        // 6b. Sebelum diverifikasi: Portal Orang Tua tidak menampilkan catatan pending
        Auth::logout();
        $app['session']->driver()->put('parent_student_id', $s2->id);
        $app['session']->driver()->put('parent_student_nis', $s2->nis);
        $beforeParentHtml = sendPjReq($kernel, $app, 'GET', '/dashboard-orang-tua')->getContent();
        if (str_contains($beforeParentHtml, 'Demam tinggi')) {
            throw new Exception('Portal Orang Tua seharusnya belum menampilkan catatan absensi pending.');
        }
        $app['session']->driver()->forget(['parent_student_id', 'parent_student_nis']);

        // 6c. Guru lain (bukan Wali Kelas classA) ditolak 403 saat mencoba memverifikasi classA
        Auth::login($otherTeacherUser);
        $denyRes = sendPjReq($kernel, $app, 'POST', '/guru/pemeriksaan-kelas', [
            'class_id' => $classA->id,
            'date' => $today,
            'students' => [
                $s2->id => ['attendance_type' => 'sakit', 'notes' => 'Demam tinggi'],
            ],
        ], true);
        if ($denyRes->getStatusCode() !== 403) {
            throw new Exception('Guru yang bukan Wali Kelas seharusnya ditolak 403, dapat HTTP ' . $denyRes->getStatusCode());
        }

        // 6d. Wali Kelas classA melihat status Menunggu Verifikasi & memverifikasi absensi
        Auth::login($teacherUser);
        $rTeacher = sendPjReq($kernel, $app, 'GET', '/dashboard-guru?class_id=' . $classA->id . '&date=' . $today);
        if ($rTeacher->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-guru gagal: HTTP ' . $rTeacher->getStatusCode());
        }
        $teacherHtml = $rTeacher->getContent();
        if (!str_contains($teacherHtml, 'Menunggu Verifikasi') || !str_contains($teacherHtml, 'Demam tinggi') || !str_contains($teacherHtml, 'Bima Uji')) {
            throw new Exception('Dashboard Wali Kelas belum menampilkan antrean Menunggu Verifikasi dari PJ Siswa.');
        }

        $verifyRes = sendPjReq($kernel, $app, 'POST', '/guru/pemeriksaan-kelas', [
            'class_id' => $classA->id,
            'date' => $today,
            'students' => [
                $sPj->id => ['attendance_type' => 'hadir', 'notes' => 'Terverifikasi'],
                $s2->id => ['attendance_type' => 'sakit', 'notes' => 'Demam tinggi'],
                $s3->id => ['attendance_type' => 'alpa', 'notes' => 'Tanpa keterangan'],
                $s4->id => ['attendance_type' => 'hadir', 'notes' => 'Terverifikasi'],
            ],
        ], true);
        if ($verifyRes->getStatusCode() !== 200) {
            throw new Exception('Verifikasi Wali Kelas gagal: HTTP ' . $verifyRes->getStatusCode() . ' ' . $verifyRes->getContent());
        }

        $subS2After = AttendanceSubmission::where('student_id', $s2->id)->whereDate('submitted_at', $today)->first();
        $subS3After = AttendanceSubmission::where('student_id', $s3->id)->whereDate('submitted_at', $today)->first();
        if ($subS2After?->status !== 'accepted' || $subS3After?->status !== 'rejected') {
            throw new Exception('Status DB setelah verifikasi Wali Kelas tidak sesuai (harus accepted/rejected).');
        }
        $valLog = AttendanceValidation::where('attendance_submission_id', $subS2After->id)->latest('decided_at')->first();
        if (!$valLog || $valLog->from_status !== 'pending' || $valLog->to_status !== 'accepted') {
            throw new Exception('Audit AttendanceValidation dari pending -> accepted tidak tercatat dengan benar.');
        }

        // 6e. Setelah diverifikasi: Monitoring Siswa menampilkan status Sakit + Demam tinggi
        Auth::login($s2->user);
        $afterStudentHtml = sendPjReq($kernel, $app, 'GET', '/dashboard-siswa')->getContent();
        if (!str_contains($afterStudentHtml, 'Status Kehadiran Hari Ini: Sakit') || !str_contains($afterStudentHtml, 'Demam tinggi')) {
            throw new Exception('Monitoring Siswa s2 belum menampilkan status Sakit + Demam tinggi setelah diverifikasi Wali Kelas.');
        }

        return 'Gerbang verifikasi Wali Kelas bekerja: pending tersembunyi di Siswa/Orang Tua, guru non-wali ditolak (403), setelah diverifikasi langsung tampil (accepted/rejected + audit pending->accepted).';
    });

    // 7. Navigasi 2 halaman khusus akun PJ Siswa yang juga punya role siswa
    runPjTest('7. Sub-navigasi 2 halaman tampil hanya jika PJ Siswa juga memiliki role siswa', function () use ($kernel, $app, $sPj, $s2, $siswaRoleId) {
        // A. PJ Siswa dengan role pj_siswa + siswa -> subnav 2 halaman tampil di kedua halaman
        Auth::login($sPj->user);
        $pjHtmlBoth = sendPjReq($kernel, $app, 'GET', '/dashboard-pj-siswa')->getContent();
        if (!str_contains($pjHtmlBoth, 'PJ Siswa — Absensi Kelas') || !str_contains($pjHtmlBoth, 'Siswa — Monitoring Absen &amp; Pelanggaran')) {
            throw new Exception('Sub-navigasi 2 halaman tidak tampil di /dashboard-pj-siswa saat PJ juga memiliki role siswa.');
        }
        $rMonBoth = sendPjReq($kernel, $app, 'GET', '/dashboard-siswa');
        if ($rMonBoth->getStatusCode() !== 200) {
            throw new Exception('PJ Siswa ber-role siswa gagal membuka /dashboard-siswa: HTTP ' . $rMonBoth->getStatusCode());
        }
        $monHtmlBoth = $rMonBoth->getContent();
        if (!str_contains($monHtmlBoth, 'PJ Siswa — Absensi Kelas') || !str_contains($monHtmlBoth, 'Siswa — Monitoring Absen &amp; Pelanggaran')) {
            throw new Exception('Sub-navigasi 2 halaman tidak tampil di /dashboard-siswa saat PJ juga memiliki role siswa.');
        }

        // B. PJ Siswa TANPA role siswa -> subnav disembunyikan & /dashboard-siswa redirect ke /dashboard-pj-siswa
        $sPj->user->roles()->detach($siswaRoleId);
        $sPj->user->unsetRelation('roles');
        try {
            $pjHtmlOnly = sendPjReq($kernel, $app, 'GET', '/dashboard-pj-siswa')->getContent();
            if (str_contains($pjHtmlOnly, 'Siswa — Monitoring Absen &amp; Pelanggaran')) {
                throw new Exception('Tab Monitoring Siswa seharusnya disembunyikan jika akun PJ tidak memiliki role siswa.');
            }
            $rMonDenied = sendPjReq($kernel, $app, 'GET', '/dashboard-siswa');
            $loc = (string) $rMonDenied->headers->get('Location', '');
            if ($rMonDenied->getStatusCode() !== 302 || !str_contains($loc, '/dashboard-pj-siswa')) {
                throw new Exception("PJ tanpa role siswa seharusnya redirect ke /dashboard-pj-siswa, dapat {$rMonDenied->getStatusCode()} -> {$loc}");
            }
        } finally {
            $sPj->user->roles()->syncWithoutDetaching([$siswaRoleId => ['assigned_by' => null, 'assigned_at' => now()]]);
            $sPj->user->unsetRelation('roles');
        }

        // C. Siswa biasa (tanpa PJ) -> tidak melihat subnav PJ Siswa
        Auth::login($s2->user);
        $regHtml = sendPjReq($kernel, $app, 'GET', '/dashboard-siswa')->getContent();
        if (str_contains($regHtml, 'PJ Siswa — Absensi Kelas')) {
            throw new Exception('Siswa biasa seharusnya tidak melihat tab navigasi PJ Siswa.');
        }

        return 'Subnav 2 halaman aktif untuk PJ+Siswa, tersembunyi & terproteksi untuk PJ saja maupun Siswa biasa.';
    });
} finally {
    if (!empty($createdStudentIds)) {
        $subIds = AttendanceSubmission::whereIn('student_id', $createdStudentIds)->pluck('id')->all();
        if (!empty($subIds)) {
            AttendanceValidation::whereIn('attendance_submission_id', $subIds)->delete();
            AttendanceSubmission::whereIn('id', $subIds)->delete();
        }
        ClassOfficer::whereIn('student_id', $createdStudentIds)->delete();
        ClassEnrollment::whereIn('student_id', $createdStudentIds)->delete();
        Student::withTrashed()->whereIn('id', $createdStudentIds)->forceDelete();
    }

    if (!empty($createdClassIds)) {
        ClassOfficer::whereIn('class_id', $createdClassIds)->delete();
        ClassQrCode::whereIn('class_id', $createdClassIds)->delete();
        SchoolClass::whereIn('id', $createdClassIds)->delete();
    }

    if (!empty($createdTeacherIds)) {
        Teacher::whereIn('id', $createdTeacherIds)->delete();
    }

    if (!empty($createdUserIds)) {
        DB::table('role_user')->whereIn('user_id', $createdUserIds)->delete();
        User::withTrashed()->whereIn('id', $createdUserIds)->forceDelete();
    }

    ActivityLog::where('id', '>', $beforeLogId)->delete();
    RateLimiter::clear('student-login:127.0.0.1');
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR PJ SISWA & MONITORING SISWA: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
