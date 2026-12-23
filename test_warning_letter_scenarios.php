<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

$bootReq = Illuminate\Http\Request::create('/login-guru', 'GET');
$bootSession = $app['session']->driver();
$bootSession->start();
$bootReq->setLaravelSession($bootSession);
$kernel->handle($bootReq);

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\AttendancePeriod;
use App\Models\AttendanceSession;
use App\Models\AttendanceSubmission;
use App\Models\ClassEnrollment;
use App\Models\ClassQrCode;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentWarningLetter;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

echo "====================================================================\n";
echo " PENGUJIAN SURAT PERINGATAN (SP), BUKTI & WARNING PEMANGGILAN\n";
echo "====================================================================\n\n";

$results = [];

function runSpTest(string $name, callable $callback): void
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

function sendSpReq($kernel, $app, string $method, string $uri, array $data = [], array $files = [], bool $json = false)
{
    $session = $app['session']->driver();
    if (!$session->isStarted()) {
        $session->start();
    }
    if (strtoupper($method) !== 'GET') {
        $data['_token'] = $session->token();
    }
    $req = Request::create($uri, $method, $data, [], $files);
    if ($json) {
        $req->headers->set('Accept', 'application/json');
    }
    $req->setLaravelSession($session);
    return $kernel->handle($req);
}

$activeYear = AcademicYear::where('is_active', true)->firstOrFail();
$guruRoleId = Role::where('name', 'guru')->value('id');
$siswaRoleId = Role::where('name', 'siswa')->value('id');
$ortuRoleId = Role::where('name', 'orang_tua')->value('id');
$beforeLogId = (int) (ActivityLog::max('id') ?? 0);

$createdUserIds = [];
$createdTeacherIds = [];
$createdStudentIds = [];
$createdGuardianIds = [];
$createdClassIds = [];
$createdWarningIds = [];
$tmpFiles = [];
$uploadedRelPaths = [];

try {
    $tUser = User::create([
        'name' => 'Guru Uji SP',
        'username' => 'guru_sp_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $tUser->id;
    $tUser->roles()->attach($guruRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $teacher = Teacher::create([
        'user_id' => $tUser->id,
        'nip' => '199303032023121666',
        'full_name' => 'Guru Uji SP',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $teacher->id;

    $cls = SchoolClass::create(['academic_year_id' => $activeYear->id, 'name' => 'X-SP-1', 'grade_level' => 10, 'program' => 'Umum', 'is_active' => true]);
    $createdClassIds[] = $cls->id;

    $sUser = User::create(['name' => 'Raka SP Uji', 'password' => null, 'is_active' => true]);
    $createdUserIds[] = $sUser->id;
    $sUser->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $student = Student::create(['user_id' => $sUser->id, 'nis' => '4400101', 'full_name' => 'Raka SP Uji', 'gender' => 'L', 'status' => 'aktif']);
    $createdStudentIds[] = $student->id;

    ClassEnrollment::create(['student_id' => $student->id, 'class_id' => $cls->id, 'academic_year_id' => $activeYear->id, 'enrolled_at' => now()->toDateString()]);

    $gUser = User::create(['name' => 'Bapak Raka SP', 'username' => 'ortu_sp_' . uniqid(), 'password' => Hash::make('situraja123'), 'is_active' => true]);
    $createdUserIds[] = $gUser->id;
    $gUser->roles()->attach($ortuRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $guardian = Guardian::create(['user_id' => $gUser->id, 'full_name' => 'Bapak Raka SP', 'phone' => '081277778888', 'is_active' => true]);
    $createdGuardianIds[] = $guardian->id;
    $student->guardians()->attach($guardian->id, ['relationship' => 'ayah', 'is_primary_contact' => true, 'verification_status' => 'verified', 'verified_at' => now()]);

    // Seed 4 keterlambatan (> 3 kali) untuk memicu pengingat SP di Portal Guru
    $period = AttendancePeriod::where('is_active', true)->first()
        ?? AttendancePeriod::firstOrCreate(['name' => 'Masuk'], ['opens_at' => '06:00:00', 'closes_at' => '12:00:00', 'late_after' => '06:30:00', 'active_days' => [1, 2, 3, 4, 5], 'is_active' => true]);
    $qr = ClassQrCode::firstOrCreate(['class_id' => $cls->id, 'is_active' => true], ['token' => Str::random(32), 'generated_by' => $tUser->id, 'generated_at' => now()]);

    foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $dStr) {
        $sess = AttendanceSession::firstOrCreate(['attendance_period_id' => $period->id, 'session_date' => $dStr], ['opens_at' => "{$dStr} 06:00:00", 'closes_at' => "{$dStr} 12:00:00", 'late_after' => "{$dStr} 06:30:00", 'status' => 'open']);
        AttendanceSubmission::create([
            'uuid' => (string) Str::uuid(),
            'student_id' => $student->id,
            'class_id' => $cls->id,
            'attendance_session_id' => $sess->id,
            'class_qr_code_id' => $qr->id,
            'submitted_at' => Carbon::parse("{$dStr} 07:10:00", 'Asia/Jakarta'),
            'latitude' => -6.8409,
            'longitude' => 108.0172,
            'distance_from_school_m' => 0,
            'geofence_flag' => 'inside',
            'attendance_type' => 'terlambat',
            'is_late' => true,
            'status' => 'accepted',
            'lock_version' => 0,
            'idempotency_key' => hash('sha256', $student->id . '|' . $dStr . '|' . Str::uuid()),
        ]);
    }

    // 1. Guru menerbitkan SP + upload file bukti PDF
    runSpTest('1. Guru menerbitkan SP Wali Kelas + upload bukti PDF & jadwal pemanggilan', function () use ($kernel, $app, $tUser, $student, &$createdWarningIds, &$tmpFiles, &$uploadedRelPaths) {
        Auth::login($tUser);

        $pdfPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bukti_sp_uji_' . uniqid() . '.pdf';
        file_put_contents($pdfPath, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $tmpFiles[] = $pdfPath;

        $file = new UploadedFile($pdfPath, 'bukti_sp_raka.pdf', 'application/pdf', null, true);

        $res = sendSpReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $student->id,
            'sp_type' => 'sp_wali_kelas',
            'letter_number' => '421/099/SP/2026',
            'issued_date' => '2026-12-23',
            'summons_date' => '2026-12-28',
            'summons_time' => '09:00 WIB',
            'summons_location' => 'Ruang BK SMAN Situraja',
            'reason' => 'Terlambat masuk sekolah lebih dari 3 kali (4 kali tercatat).',
        ], ['evidence_file' => $file], true);

        if ($res->getStatusCode() !== 201) {
            throw new Exception('Gagal menerbitkan SP: HTTP ' . $res->getStatusCode() . ' ' . $res->getContent());
        }

        $json = json_decode($res->getContent(), true);
        $wlId = (int) ($json['warning_letter']['id'] ?? 0);
        $wl = StudentWarningLetter::findOrFail($wlId);
        $createdWarningIds[] = $wl->id;

        if (!$wl->evidence_path || !is_file(public_path($wl->evidence_path))) {
            throw new Exception('File bukti SP tidak tersimpan di disk.');
        }
        $uploadedRelPaths[] = $wl->evidence_path;

        return "SP Wali Kelas #{$wl->id} tersimpan lengkap dengan bukti PDF ({$wl->evidence_path}) & tanggal pemanggilan 28 Des 2026.";
    });

    // 2. Pengingat terlambat > 3 kali & 4 jenis SP tampil di /dashboard-guru/sp
    runSpTest('2. Halaman /dashboard-guru/sp memuat 4 jenis SP & pengingat terlambat > 3 kali', function () use ($kernel, $app, $tUser) {
        Auth::login($tUser);
        $r = sendSpReq($kernel, $app, 'GET', '/dashboard-guru/sp');
        if ($r->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-guru/sp gagal: HTTP ' . $r->getStatusCode());
        }
        $html = $r->getContent();
        foreach (['SP Wali Kelas', 'SP BK', 'SP Kesiswaan', 'SP Kepala Sekolah', 'Pengingat Keterlambatan', 'Terlambat 4x'] as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Halaman SP Guru tidak memuat '{$needle}'.");
            }
        }
        return '4 jenis SP resmi dan pengingat siswa terlambat > 3 kali (Raka SP Uji, 4x) tampil akurat.';
    });

    // 3. Dashboard Siswa menampilkan banner warning pemanggilan, keterangan SP, & bukti
    runSpTest('3. Dashboard Siswa menampilkan warning pemanggilan, jenis SP, tanggal, & bukti surat', function () use ($kernel, $app, $sUser) {
        Auth::login($sUser);
        $r = sendSpReq($kernel, $app, 'GET', '/dashboard-siswa');
        if ($r->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-siswa gagal: HTTP ' . $r->getStatusCode());
        }
        $html = $r->getContent();
        foreach (['id="spWarningBanner"', 'SP Wali Kelas', 'Terlambat masuk sekolah lebih dari 3 kali', '28 Desember 2026', 'Ruang BK SMAN Situraja', 'Lihat Bukti SP'] as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Dashboard Siswa tidak menampilkan '{$needle}'.");
            }
        }
        return 'Banner Warning Pemanggilan, keterangan SP, tanggal pemanggilan, dan link Bukti SP tampil di Dashboard Siswa.';
    });

    // 4. Portal Orang Tua menampilkan banner warning pemanggilan & bukti SP
    runSpTest('4. Portal Orang Tua menampilkan warning pemanggilan, keterangan SP, & bukti surat', function () use ($kernel, $app, $student) {
        Auth::logout();
        RateLimiter::clear('parent-login:127.0.0.1');
        $login = sendSpReq($kernel, $app, 'POST', '/login-orang-tua', ['nis' => $student->nis]);
        if ($login->getStatusCode() !== 302) {
            throw new Exception('Login Orang Tua gagal: HTTP ' . $login->getStatusCode());
        }
        $r = sendSpReq($kernel, $app, 'GET', '/dashboard-orang-tua');
        if ($r->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-orang-tua gagal: HTTP ' . $r->getStatusCode());
        }
        $html = $r->getContent();
        foreach (['id="parentSpWarningBanner"', 'SP Wali Kelas', 'Terlambat masuk sekolah lebih dari 3 kali', '28 Desember 2026', 'Lihat Bukti SP'] as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Portal Orang Tua tidak menampilkan '{$needle}'.");
            }
        }
        sendSpReq($kernel, $app, 'POST', '/logout-orang-tua');
        return 'Warning Pemanggilan, keterangan SP, tanggal pemanggilan, dan Bukti SP tampil di Portal Orang Tua.';
    });

    // 5. Toggle selesai menyembunyikan banner aktif & hapus membersihkan file bukti
    runSpTest('5. Tandai SP Selesai menyembunyikan banner warning & hapus membersihkan file bukti', function () use ($kernel, $app, $tUser, $sUser, &$createdWarningIds, $uploadedRelPaths) {
        $wlId = $createdWarningIds[0];
        $evidencePath = $uploadedRelPaths[0];

        Auth::login($tUser);
        $rTog = sendSpReq($kernel, $app, 'PATCH', "/dashboard-guru/sp/{$wlId}/toggle", [], [], true);
        if ($rTog->getStatusCode() !== 200) {
            throw new Exception('Toggle SP gagal: ' . $rTog->getContent());
        }

        Auth::login($sUser);
        $studentHtml = sendSpReq($kernel, $app, 'GET', '/dashboard-siswa')->getContent();
        if (str_contains($studentHtml, 'id="spWarningBanner"')) {
            throw new Exception('Banner warning seharusnya hilang setelah SP ditandai Selesai.');
        }
        if (!str_contains($studentHtml, 'Selesai') || !str_contains($studentHtml, 'SP Wali Kelas')) {
            throw new Exception('Riwayat SP yang selesai seharusnya tetap tampil di tabel riwayat siswa.');
        }

        Auth::login($tUser);
        $rDel = sendSpReq($kernel, $app, 'DELETE', "/dashboard-guru/sp/{$wlId}", [], [], true);
        if ($rDel->getStatusCode() !== 200) {
            throw new Exception('Hapus SP gagal: ' . $rDel->getContent());
        }
        if (is_file(public_path($evidencePath))) {
            throw new Exception('File bukti SP seharusnya ikut terhapus dari disk.');
        }

        $createdWarningIds = [];
        return 'Toggle Selesai menghilangkan banner warning (riwayat tetap ada); Hapus SP membersihkan DB & file bukti.';
    });
} finally {
    if (!empty($createdWarningIds)) {
        StudentWarningLetter::whereIn('id', $createdWarningIds)->delete();
    }
    foreach ($uploadedRelPaths as $rel) {
        if (str_starts_with($rel, 'uploads/sp/') && is_file(public_path($rel))) {
            @unlink(public_path($rel));
        }
    }
    if (!empty($createdStudentIds)) {
        AttendanceSubmission::whereIn('student_id', $createdStudentIds)->delete();
        DB::table('guardian_student')->whereIn('student_id', $createdStudentIds)->delete();
        ClassEnrollment::whereIn('student_id', $createdStudentIds)->delete();
        Student::withTrashed()->whereIn('id', $createdStudentIds)->forceDelete();
    }
    if (!empty($createdGuardianIds)) {
        Guardian::whereIn('id', $createdGuardianIds)->delete();
    }
    if (!empty($createdClassIds)) {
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
    RateLimiter::clear('parent-login:127.0.0.1');
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR SURAT PERINGATAN (SP): {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
