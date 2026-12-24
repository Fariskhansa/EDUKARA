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
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\Teacher;
use App\Models\User;
use App\Models\ViolationCategory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

echo "====================================================================\n";
echo " UJI FILTER TINGKAT, TREN PERINGKAT, WATCHLIST & LOG AKTIVITAS ADMIN\n";
echo "====================================================================\n\n";

$results = [];

function runEnhTest(string $name, callable $callback): void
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

function sendEnhReq($kernel, $app, string $uri)
{
    $session = $app['session']->driver();
    if (!$session->isStarted()) {
        $session->start();
    }
    $req = Request::create($uri, 'GET');
    $req->setLaravelSession($session);
    return $kernel->handle($req);
}

$activeYear = AcademicYear::where('is_active', true)->firstOrFail();
$guruRoleId = Role::where('name', 'guru')->value('id');
$adminRoleId = Role::where('name', 'admin_sistem')->value('id');
$siswaRoleId = Role::where('name', 'siswa')->value('id');

$prevMonth = '2026-10';
$currMonth = '2026-11';
$prevDay = '2026-10-15';
$currDay = '2026-11-15';

$createdUserIds = [];
$createdStudentIds = [];
$createdTeacherIds = [];
$createdClassIds = [];
$createdViolationIds = [];
$createdSessionIds = [];
$createdLogIds = [];
$createdCategoryId = null;

try {
    // Akun Guru Uji
    $tUser = User::create([
        'name' => 'Guru Enh Uji',
        'username' => 'guru_enh_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $tUser->id;
    $tUser->roles()->attach($guruRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $teacher = Teacher::create([
        'user_id' => $tUser->id,
        'nip' => '199303032021121666',
        'full_name' => 'Guru Enh Uji',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $teacher->id;

    // Akun Admin Uji
    $aUser = User::create([
        'name' => 'Admin Audit Uji',
        'username' => 'admin_audit_' . uniqid(),
        'password' => Hash::make('admin123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $aUser->id;
    $aUser->roles()->attach($adminRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $mkClass = function (string $name, int $grade) use ($activeYear, $teacher, &$createdClassIds) {
        $cls = SchoolClass::create([
            'academic_year_id' => $activeYear->id,
            'name' => $name,
            'grade_level' => $grade,
            'program' => 'Umum',
            'homeroom_teacher_id' => $teacher->id,
            'is_active' => true,
        ]);
        $createdClassIds[] = $cls->id;
        return $cls;
    };

    // 3 kelas di grade 10 (TREND-UP, TREND-DOWN, TREND-NEW) + 1 kelas di grade 11 (GRADE11-ONLY)
    $clsUp = $mkClass('X-TREND-UP', 10);
    $clsDown = $mkClass('X-TREND-DOWN', 10);
    $clsNew = $mkClass('X-TREND-NEW', 10);
    $clsG11 = $mkClass('XI-GRADE11-ONLY', 11);

    $mkStudent = function (string $nis, string $name, SchoolClass $cls) use (&$createdUserIds, &$createdStudentIds, $siswaRoleId, $activeYear) {
        $u = User::create(['name' => $name, 'password' => null, 'is_active' => true]);
        $createdUserIds[] = $u->id;
        $u->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);
        $s = Student::create(['user_id' => $u->id, 'nis' => $nis, 'full_name' => $name, 'gender' => 'L', 'status' => 'aktif']);
        $createdStudentIds[] = $s->id;
        ClassEnrollment::create(['student_id' => $s->id, 'class_id' => $cls->id, 'academic_year_id' => $activeYear->id, 'enrolled_at' => '2026-07-13']);
        return $s;
    };

    $sUp = $mkStudent('8800101', 'Siswa Naik Clean', $clsUp);
    $sDown = $mkStudent('8800201', 'Siswa Prioritas Alpha', $clsDown);
    $sNew = $mkStudent('8800301', 'Siswa Baru Netral', $clsNew);
    $sG11 = $mkStudent('8800401', 'Siswa Kelas Sebelas', $clsG11);

    $period = AttendancePeriod::where('is_active', true)->firstOrFail();

    $getOrCreateSession = function (string $dateStr) use ($period, &$createdSessionIds) {
        $existing = AttendanceSession::where('attendance_period_id', $period->id)->where('session_date', $dateStr)->first();
        if ($existing) {
            return $existing;
        }
        $s = AttendanceSession::create([
            'attendance_period_id' => $period->id,
            'session_date' => $dateStr,
            'opens_at' => "{$dateStr} 06:00:00",
            'closes_at' => "{$dateStr} 12:00:00",
            'late_after' => "{$dateStr} 06:30:00",
            'status' => 'open',
        ]);
        $createdSessionIds[] = $s->id;
        return $s;
    };

    $prevSession = $getOrCreateSession($prevDay);
    $currSession = $getOrCreateSession($currDay);

    $seedSub = function (Student $st, SchoolClass $cls, AttendanceSession $sess, string $dateStr, string $type) use ($tUser) {
        $qr = ClassQrCode::firstOrCreate(
            ['class_id' => $cls->id, 'is_active' => true],
            ['token' => Str::random(32), 'generated_by' => $tUser->id, 'generated_at' => now()]
        );
        AttendanceSubmission::create([
            'uuid' => (string) Str::uuid(),
            'student_id' => $st->id,
            'class_id' => $cls->id,
            'attendance_session_id' => $sess->id,
            'class_qr_code_id' => $qr->id,
            'submitted_at' => Carbon::parse("{$dateStr} 06:40:00", 'Asia/Jakarta'),
            'latitude' => -6.8409,
            'longitude' => 108.0172,
            'distance_from_school_m' => 0.0,
            'geofence_flag' => 'inside',
            'attendance_type' => $type,
            'is_late' => $type === 'terlambat',
            'status' => $type === 'alpa' ? 'rejected' : 'accepted',
            'notes' => 'Data uji enh',
            'lock_version' => 0,
            'idempotency_key' => hash('sha256', "enh|{$st->id}|{$dateStr}|" . Str::uuid()),
        ]);
    };

    // Bulan lalu (2026-10): X-TREND-DOWN #1 (hadir), X-TREND-UP #2 (alpa), X-TREND-NEW tanpa data
    $seedSub($sDown, $clsDown, $prevSession, $prevDay, 'hadir');
    $seedSub($sUp, $clsUp, $prevSession, $prevDay, 'alpa');

    // Bulan ini (2026-11): X-TREND-UP #1 (hadir), X-TREND-NEW #2 (hadir tapi terlambat), X-TREND-DOWN #3 (alpa + 35 poin pelanggaran!)
    $seedSub($sUp, $clsUp, $currSession, $currDay, 'hadir');
    $seedSub($sNew, $clsNew, $currSession, $currDay, 'terlambat');
    $seedSub($sDown, $clsDown, $currSession, $currDay, 'alpa');
    $seedSub($sG11, $clsG11, $currSession, $currDay, 'hadir');

    $category = ViolationCategory::create([
        'code' => 'ENH_TEST_' . strtoupper(Str::random(5)),
        'name' => 'Pelanggaran Uji Watchlist',
        'description' => 'Sementara',
        'default_points' => 35,
        'severity' => 'berat',
        'is_active' => true,
    ]);
    $createdCategoryId = $category->id;

    $v = StudentViolation::create([
        'student_id' => $sDown->id,
        'class_id' => $clsDown->id,
        'violation_category_id' => $category->id,
        'points' => 35,
        'occurred_at' => Carbon::parse("{$currDay} 09:00:00", 'Asia/Jakarta'),
        'description' => 'Pelanggaran tinggi uji watchlist',
        'reported_by' => $tUser->id,
        'status' => 'recorded',
    ]);
    $createdViolationIds[] = $v->id;

    // Seed unique audit log entry
    $markerIp = '203.0.113.77';
    $logAdmin = ActivityLog::create([
        'user_id' => $aUser->id,
        'action' => 'admin.student.created',
        'subject_type' => Student::class,
        'subject_id' => $sDown->id,
        'properties' => ['nis' => '8800201', 'catatan_uji' => 'AUDIT_MARKER_XYZ'],
        'ip_address' => $markerIp,
        'user_agent' => 'PHPUnit-Test',
        'created_at' => now(),
    ]);
    $createdLogIds[] = $logAdmin->id;

    // TEST 1: Filter Tingkat
    runEnhTest('1. Filter tingkat (?grade=10 vs ?grade=11) memisahkan kelas & label dengan tepat', function () use ($kernel, $app, $tUser, $currMonth) {
        Auth::login($tUser);

        $r10 = sendEnhReq($kernel, $app, "/dashboard-guru/peringkat-kelas?month={$currMonth}&grade=10");
        if ($r10->getStatusCode() !== 200) {
            throw new Exception('grade=10 HTTP ' . $r10->getStatusCode());
        }
        $html10 = $r10->getContent();
        if (!str_contains($html10, 'Kelas X') || !str_contains($html10, 'X-TREND-UP') || str_contains($html10, 'XI-GRADE11-ONLY')) {
            throw new Exception('Filter grade=10 bocor atau tidak memuat kelas tingkat 10.');
        }

        $r11 = sendEnhReq($kernel, $app, "/dashboard-guru/peringkat-kelas?month={$currMonth}&grade=11");
        if ($r11->getStatusCode() !== 200) {
            throw new Exception('grade=11 HTTP ' . $r11->getStatusCode());
        }
        $html11 = $r11->getContent();
        if (!str_contains($html11, 'Kelas XI') || !str_contains($html11, 'XI-GRADE11-ONLY') || str_contains($html11, 'X-TREND-UP')) {
            throw new Exception('Filter grade=11 bocor atau tidak memuat kelas tingkat 11.');
        }

        return 'Filter grade=10 hanya memuat kelas X; filter grade=11 hanya memuat kelas XI.';
    });

    // TEST 2: Indikator Naik/Turun Peringkat vs Bulan Lalu
    runEnhTest('2. Indikator naik/turun peringkat (2026-10 -> 2026-11) menampilkan naik, turun, & Baru', function () use ($kernel, $app, $tUser, $currMonth) {
        Auth::login($tUser);

        $res = sendEnhReq($kernel, $app, "/dashboard-guru/peringkat-kelas?month={$currMonth}&grade=10");
        $html = $res->getContent();

        $tbodyStart = strpos($html, '<tbody>');
        $tbodyEnd = strpos($html, '</tbody>', $tbodyStart);
        $tbodyHtml = substr($html, $tbodyStart, $tbodyEnd - $tbodyStart);

        // X-TREND-UP: #2 -> #1 => &#9650; +1
        if (!str_contains($tbodyHtml, '&#9650; +1')) {
            throw new Exception('Indikator naik (&#9650; +1) tidak ditemukan.');
        }
        // X-TREND-DOWN: #1 -> #3 => &#9660; -2
        if (!str_contains($tbodyHtml, '&#9660; -2')) {
            throw new Exception('Indikator turun (&#9660; -2) tidak ditemukan.');
        }
        // X-TREND-NEW: tanpa data bulan lalu => Baru
        if (!str_contains($tbodyHtml, '>Baru<') && !str_contains($tbodyHtml, "Baru\n")) {
            throw new Exception('Indikator Baru untuk kelas tanpa data bulan lalu tidak ditemukan.');
        }

        // Hero banner juga menyebut Naik +1 dari #2
        if (!str_contains($html, 'Naik +1 dari #2')) {
            throw new Exception('Hero banner tidak menampilkan chip kenaikan peringkat juara #1.');
        }

        return 'Indikator tren akurat: X-TREND-UP (▲ +1), X-TREND-NEW (Baru), X-TREND-DOWN (▼ -2).';
    });

    // TEST 3: Daftar Pantauan Siswa Prioritas (Watchlist)
    runEnhTest('3. Daftar Pantauan Siswa Prioritas menampilkan siswa berisiko tertinggi & mengecualikan siswa bersih', function () use ($kernel, $app, $tUser, $currMonth) {
        Auth::login($tUser);

        $res = sendEnhReq($kernel, $app, "/dashboard-guru/peringkat-kelas?month={$currMonth}&grade=10");
        $html = $res->getContent();

        $wlStart = strpos($html, 'id="modulSiswaPrioritas"');
        if ($wlStart === false) {
            throw new Exception('Section #modulSiswaPrioritas tidak ditemukan.');
        }
        $wlHtml = substr($html, $wlStart);

        foreach (['Siswa Prioritas Alpha', 'Prioritas Tinggi', '35 poin', '1x', 'Kelola SP', '8800201'] as $needle) {
            if (!str_contains($wlHtml, $needle)) {
                throw new Exception("Konten watchlist kurang '{$needle}'.");
            }
        }
        if (str_contains($wlHtml, 'Siswa Naik Clean')) {
            throw new Exception('Siswa bersih (tanpa pelanggaran/alpa/terlambat) tidak boleh masuk watchlist.');
        }
        if (str_contains($wlHtml, 'Siswa Baru Netral')) {
            throw new Exception('Siswa dengan terlambat hanya 1x tidak boleh masuk watchlist.');
        }

        return 'Siswa Prioritas Alpha muncul sebagai Prioritas Tinggi dengan link Kelola SP; siswa bersih dikecualikan.';
    });

    // TEST 4: Halaman Log Aktivitas Panel Admin
    runEnhTest('4. Panel Admin /admin/log-aktivitas mendukung filter, menampilkan label Indonesia, & tertaut dari /admin', function () use ($kernel, $app, $aUser, $markerIp) {
        Auth::login($aUser);

        $dashRes = sendEnhReq($kernel, $app, '/admin');
        if ($dashRes->getStatusCode() !== 200) {
            throw new Exception('/admin HTTP ' . $dashRes->getStatusCode());
        }
        if (!str_contains($dashRes->getContent(), '/admin/log-aktivitas')) {
            throw new Exception('Navbar/dashboard admin tidak memiliki tautan /admin/log-aktivitas.');
        }

        $res = sendEnhReq($kernel, $app, '/admin/log-aktivitas?category=admin&search=AUDIT_MARKER_XYZ');
        if ($res->getStatusCode() !== 200) {
            throw new Exception('/admin/log-aktivitas HTTP ' . $res->getStatusCode());
        }
        $html = $res->getContent();
        foreach (['Log Aktivitas Sistem', 'Tambah Siswa', 'admin.student.created', 'Admin Audit Uji', 'AUDIT_MARKER_XYZ', $markerIp] as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Halaman log aktivitas tidak memuat '{$needle}'.");
            }
        }

        return 'HTTP 200, filter category=admin & search bekerja, label Indonesia & properties JSON tampil rapi.';
    });

    // TEST 5: Smoke check data demo live Desember 2026
    runEnhTest('5. Smoke check data demo Desember 2026 (grade=all & grade=11)', function () use ($kernel, $app, $tUser) {
        Auth::login($tUser);

        $rAll = sendEnhReq($kernel, $app, '/dashboard-guru/peringkat-kelas?month=2026-12&grade=all');
        $r11 = sendEnhReq($kernel, $app, '/dashboard-guru/peringkat-kelas?month=2026-12&grade=11');
        if ($rAll->getStatusCode() !== 200 || $r11->getStatusCode() !== 200) {
            throw new Exception('Smoke check HTTP gagal: all=' . $rAll->getStatusCode() . ', g11=' . $r11->getStatusCode());
        }
        return 'Data demo Desember 2026 tampil bersih (grade=all & grade=11 HTTP 200).';
    });
} finally {
    if (!empty($createdLogIds)) {
        ActivityLog::whereIn('id', $createdLogIds)->delete();
    }
    if (!empty($createdViolationIds)) {
        StudentViolation::whereIn('id', $createdViolationIds)->delete();
    }
    if ($createdCategoryId !== null) {
        ViolationCategory::where('id', $createdCategoryId)->delete();
    }
    if (!empty($createdStudentIds)) {
        AttendanceSubmission::whereIn('student_id', $createdStudentIds)->delete();
        ClassEnrollment::whereIn('student_id', $createdStudentIds)->delete();
        Student::withTrashed()->whereIn('id', $createdStudentIds)->forceDelete();
    }
    if (!empty($createdClassIds)) {
        ClassQrCode::whereIn('class_id', $createdClassIds)->delete();
        SchoolClass::whereIn('id', $createdClassIds)->delete();
    }
    if (!empty($createdSessionIds)) {
        foreach ($createdSessionIds as $sid) {
            if (!AttendanceSubmission::where('attendance_session_id', $sid)->exists()) {
                AttendanceSession::where('id', $sid)->delete();
            }
        }
    }
    if (!empty($createdTeacherIds)) {
        Teacher::whereIn('id', $createdTeacherIds)->delete();
    }
    if (!empty($createdUserIds)) {
        DB::table('role_user')->whereIn('user_id', $createdUserIds)->delete();
        User::withTrashed()->whereIn('id', $createdUserIds)->forceDelete();
    }
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR ENHANCEMENT & AUDIT LOG: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
