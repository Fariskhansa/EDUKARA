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
echo " PENGUJIAN PERINGKAT & GRAFIK AKUMULASI SEMUA KELAS — EDUKARA\n";
echo "====================================================================\n\n";

$results = [];

function runRankTest(string $name, callable $callback): void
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

function sendRankReq($kernel, $app, string $uri)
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
$siswaRoleId = Role::where('name', 'siswa')->value('id');
$month = '2026-12';
$day = '2026-12-10';

$createdUserIds = [];
$createdStudentIds = [];
$createdTeacherIds = [];
$createdClassIds = [];
$createdViolationIds = [];
$createdCategoryId = null;

try {
    $tUser = User::create([
        'name' => 'Guru Ranking Uji',
        'username' => 'guru_rank_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $tUser->id;
    $tUser->roles()->attach($guruRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $teacher = Teacher::create([
        'user_id' => $tUser->id,
        'nip' => '199202022021121777',
        'full_name' => 'Guru Ranking Uji',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $teacher->id;

    $mkClass = function (string $name) use ($activeYear, $teacher, &$createdClassIds) {
        $cls = SchoolClass::create([
            'academic_year_id' => $activeYear->id,
            'name' => $name,
            'grade_level' => 10,
            'program' => 'Umum',
            'homeroom_teacher_id' => $teacher->id,
            'is_active' => true,
        ]);
        $createdClassIds[] = $cls->id;
        return $cls;
    };

    $classA = $mkClass('X-RANK-A');
    $classB = $mkClass('X-RANK-B');
    $classC = $mkClass('X-RANK-C');

    $mkStudent = function (string $nis, string $name, SchoolClass $cls) use (&$createdUserIds, &$createdStudentIds, $siswaRoleId, $activeYear) {
        $u = User::create(['name' => $name, 'password' => null, 'is_active' => true]);
        $createdUserIds[] = $u->id;
        $u->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);
        $s = Student::create(['user_id' => $u->id, 'nis' => $nis, 'full_name' => $name, 'gender' => 'L', 'status' => 'aktif']);
        $createdStudentIds[] = $s->id;
        ClassEnrollment::create(['student_id' => $s->id, 'class_id' => $cls->id, 'academic_year_id' => $activeYear->id, 'enrolled_at' => now()->toDateString()]);
        return $s;
    };

    $sA1 = $mkStudent('7700101', 'Rank A1', $classA);
    $sA2 = $mkStudent('7700102', 'Rank A2', $classA);
    $sA3 = $mkStudent('7700103', 'Rank A3', $classA);

    $sB1 = $mkStudent('7700201', 'Rank B1', $classB);
    $sB2 = $mkStudent('7700202', 'Rank B2', $classB);
    $sB3 = $mkStudent('7700203', 'Rank B3', $classB);

    $sC1 = $mkStudent('7700301', 'Rank C1', $classC);
    $sC2 = $mkStudent('7700302', 'Rank C2', $classC);
    $sC3 = $mkStudent('7700303', 'Rank C3', $classC);

    $period = AttendancePeriod::where('is_active', true)->first()
        ?? AttendancePeriod::firstOrCreate(['name' => 'Masuk'], ['opens_at' => '06:00:00', 'closes_at' => '12:00:00', 'late_after' => '06:30:00', 'active_days' => [1, 2, 3, 4, 5], 'is_active' => true]);

    $session = AttendanceSession::firstOrCreate(
        ['attendance_period_id' => $period->id, 'session_date' => $day],
        ['opens_at' => "{$day} 06:00:00", 'closes_at' => "{$day} 12:00:00", 'late_after' => "{$day} 06:30:00", 'status' => 'open']
    );

    $seedSub = function (Student $st, SchoolClass $cls, string $type) use ($session, $tUser, $day) {
        $qr = ClassQrCode::firstOrCreate(
            ['class_id' => $cls->id, 'is_active' => true],
            ['token' => Str::random(32), 'generated_by' => $tUser->id, 'generated_at' => now()]
        );
        AttendanceSubmission::create([
            'uuid' => (string) Str::uuid(),
            'student_id' => $st->id,
            'class_id' => $cls->id,
            'attendance_session_id' => $session->id,
            'class_qr_code_id' => $qr->id,
            'submitted_at' => Carbon::parse("{$day} 06:45:00", 'Asia/Jakarta'),
            'latitude' => -6.8409,
            'longitude' => 108.0172,
            'distance_from_school_m' => 0.0,
            'geofence_flag' => 'inside',
            'attendance_type' => $type,
            'is_late' => $type === 'terlambat',
            'status' => $type === 'alpa' ? 'rejected' : 'accepted',
            'notes' => 'Data uji peringkat kelas',
            'lock_version' => 0,
            'idempotency_key' => hash('sha256', $st->id . '|' . $day . '|' . Str::uuid()),
        ]);
    };

    // X-RANK-A: 3 hadir (100%, 0 poin) -> Skor 100.0
    $seedSub($sA1, $classA, 'hadir');
    $seedSub($sA2, $classA, 'hadir');
    $seedSub($sA3, $classA, 'hadir');

    // X-RANK-B: 2 hadir, 1 alpa (66.7%, 10 poin) -> Skor 60.0
    $seedSub($sB1, $classB, 'hadir');
    $seedSub($sB2, $classB, 'hadir');
    $seedSub($sB3, $classB, 'alpa');

    // X-RANK-C: 1 hadir, 1 sakit, 1 alpa (33.3%, 25 poin) -> Skor 16.6
    $seedSub($sC1, $classC, 'hadir');
    $seedSub($sC2, $classC, 'sakit');
    $seedSub($sC3, $classC, 'alpa');

    $category = ViolationCategory::create([
        'code' => 'RANK_TEST_' . strtoupper(Str::random(5)),
        'name' => 'Pelanggaran Uji Peringkat',
        'description' => 'Sementara untuk pengujian peringkat kelas',
        'default_points' => 10,
        'severity' => 'ringan',
        'is_active' => true,
    ]);
    $createdCategoryId = $category->id;

    $v1 = StudentViolation::create([
        'student_id' => $sB3->id,
        'class_id' => $classB->id,
        'violation_category_id' => $category->id,
        'points' => 10,
        'occurred_at' => Carbon::parse("{$day} 09:00:00", 'Asia/Jakarta'),
        'description' => 'Uji poin kelas B',
        'reported_by' => $tUser->id,
        'status' => 'recorded',
    ]);
    $createdViolationIds[] = $v1->id;

    $v2 = StudentViolation::create([
        'student_id' => $sC3->id,
        'class_id' => $classC->id,
        'violation_category_id' => $category->id,
        'points' => 25,
        'occurred_at' => Carbon::parse("{$day} 09:30:00", 'Asia/Jakarta'),
        'description' => 'Uji poin kelas C',
        'reported_by' => $tUser->id,
        'status' => 'recorded',
    ]);
    $createdViolationIds[] = $v2->id;

    // 1. Verifikasi halaman peringkat untuk bulan 2026-12
    runRankTest('1. GET /dashboard-guru/peringkat-kelas?month=2026-12 merender 4 grafik, export PNG, & urutan X-RANK-A -> B -> C', function () use ($kernel, $app, $tUser, $month) {
        Auth::login($tUser);

        $res = sendRankReq($kernel, $app, "/dashboard-guru/peringkat-kelas?month={$month}");
        if ($res->getStatusCode() !== 200) {
            throw new Exception('HTTP status bukan 200: ' . $res->getStatusCode());
        }

        $html = $res->getContent();
        $requiredNeedles = [
            'id="rankingScoreBarChart"',
            'id="rankingAttendanceBarChart"',
            'id="rankingAttendancePieChart"',
            'id="rankingViolationBarChart"',
            'chart-export.js',
            'id="btnDownloadAllRankingCharts"',
            'id="btnDownloadRankingScore"',
            'id="btnDownloadRankingAttendanceBar"',
            'id="btnDownloadRankingAttendancePie"',
            'id="btnDownloadRankingViolation"',
            'ranking-hero-card',
            'color:#ffffff',
            'Kelas Terbaik #1',
            'X-RANK-A',
            'X-RANK-B',
            'X-RANK-C',
        ];
        foreach ($requiredNeedles as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Elemen wajib '{$needle}' tidak ditemukan di HTML.");
            }
        }

        // Pastikan X-RANK-A disorot di dalam hero banner Kelas Terbaik
        $heroPos = strpos($html, 'class="ranking-hero-card"');
        $heroSnippet = substr($html, $heroPos, 1500);
        if ($heroPos === false || !str_contains($heroSnippet, 'Kelas X-RANK-A')) {
            throw new Exception('Kelas X-RANK-A tidak tampil sebagai Kelas Terbaik #1 pada hero banner.');
        }

        // Pastikan urutan tabel peringkat: X-RANK-A sebelum X-RANK-B sebelum X-RANK-C
        $tbodyStart = strpos($html, '<tbody>');
        $tbodyEnd = strpos($html, '</tbody>', $tbodyStart);
        $tbodyHtml = substr($html, $tbodyStart, $tbodyEnd - $tbodyStart);

        $posA = strpos($tbodyHtml, 'Kelas X-RANK-A');
        $posB = strpos($tbodyHtml, 'Kelas X-RANK-B');
        $posC = strpos($tbodyHtml, 'Kelas X-RANK-C');
        if ($posA === false || $posB === false || $posC === false) {
            throw new Exception('Salah satu kelas uji tidak tampil di tabel peringkat.');
        }
        if (!($posA < $posB && $posB < $posC)) {
            throw new Exception("Urutan tabel salah: posA={$posA}, posB={$posB}, posC={$posC}.");
        }

        return 'HTTP 200, 4 canvas grafik + chart-export.js tersedia, X-RANK-A menjadi Juara #1, urutan tabel akurat (A -> B -> C).';
    });

    // 2. Verifikasi filter Semua Periode
    runRankTest('2. GET /dashboard-guru/peringkat-kelas?month=all merender HTTP 200 dengan label Semua Periode', function () use ($kernel, $app, $tUser) {
        Auth::login($tUser);

        $res = sendRankReq($kernel, $app, '/dashboard-guru/peringkat-kelas?month=all');
        if ($res->getStatusCode() !== 200) {
            throw new Exception('HTTP status bukan 200: ' . $res->getStatusCode());
        }
        $html = $res->getContent();
        if (!str_contains($html, 'Semua Periode') || !str_contains($html, 'X-RANK-A')) {
            throw new Exception('Label Semua Periode atau data kelas uji tidak ditemukan.');
        }

        return 'Filter Semua Periode berjalan normal (HTTP 200).';
    });

    // 3. Verifikasi tab navigasi pada /dashboard-guru
    runRankTest('3. Navbar Portal Guru di /dashboard-guru memuat tautan /dashboard-guru/peringkat-kelas', function () use ($kernel, $app, $tUser) {
        Auth::login($tUser);

        $res = sendRankReq($kernel, $app, '/dashboard-guru');
        if ($res->getStatusCode() !== 200) {
            throw new Exception('HTTP status /dashboard-guru bukan 200: ' . $res->getStatusCode());
        }
        $html = $res->getContent();
        if (!str_contains($html, '/dashboard-guru/peringkat-kelas') || !str_contains($html, 'Peringkat &amp; Grafik Kelas')) {
            throw new Exception('Tab Peringkat & Grafik Kelas tidak ditemukan di navbar /dashboard-guru.');
        }

        return 'Tab Peringkat & Grafik Kelas terpasang di navbar Portal Guru.';
    });
} finally {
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
echo " HASIL AKHIR PERINGKAT & GRAFIK KELAS: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
