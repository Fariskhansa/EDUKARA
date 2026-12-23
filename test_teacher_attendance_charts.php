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
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

echo "====================================================================\n";
echo " PENGUJIAN GRAFIK KEHADIRAN WEB & NATIVE EXCEL CHART (.XLSX) — EDUKARA\n";
echo "====================================================================\n\n";

$results = [];

function runChartTest(string $name, callable $callback): void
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

function sendChartReq($kernel, $app, string $uri)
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
$day1 = '2026-12-07';
$day2 = '2026-12-08';

$createdUserIds = [];
$createdStudentIds = [];
$createdTeacherIds = [];
$createdClassIds = [];
$tmpFiles = [];

try {
    $tUser = User::create([
        'name' => 'Guru Chart Uji',
        'username' => 'guru_chart_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $tUser->id;
    $tUser->roles()->attach($guruRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $teacher = Teacher::create([
        'user_id' => $tUser->id,
        'nip' => '199101012021121888',
        'full_name' => 'Guru Chart Uji',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $teacher->id;

    $class1 = SchoolClass::create([
        'academic_year_id' => $activeYear->id,
        'name' => 'X-CHART-1',
        'grade_level' => 10,
        'program' => 'Umum',
        'homeroom_teacher_id' => $teacher->id,
        'is_active' => true,
    ]);
    $createdClassIds[] = $class1->id;

    $class2 = SchoolClass::create([
        'academic_year_id' => $activeYear->id,
        'name' => 'X-CHART-2',
        'grade_level' => 10,
        'program' => 'Umum',
        'is_active' => true,
    ]);
    $createdClassIds[] = $class2->id;

    $mkStudent = function (string $nis, string $name, SchoolClass $cls) use (&$createdUserIds, &$createdStudentIds, $siswaRoleId, $activeYear) {
        $u = User::create(['name' => $name, 'password' => null, 'is_active' => true]);
        $createdUserIds[] = $u->id;
        $u->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);
        $s = Student::create(['user_id' => $u->id, 'nis' => $nis, 'full_name' => $name, 'gender' => 'L', 'status' => 'aktif']);
        $createdStudentIds[] = $s->id;
        ClassEnrollment::create(['student_id' => $s->id, 'class_id' => $cls->id, 'academic_year_id' => $activeYear->id, 'enrolled_at' => now()->toDateString()]);
        return $s;
    };

    $s1 = $mkStudent('6600101', 'Andi Chart', $class1);
    $s2 = $mkStudent('6600102', 'Bela Chart', $class1);
    $s3 = $mkStudent('6600103', 'Caca Chart', $class1);
    $sOther = $mkStudent('6600201', 'Dodi Chart 2', $class2);

    $period = AttendancePeriod::where('is_active', true)->first()
        ?? AttendancePeriod::firstOrCreate(['name' => 'Masuk'], ['opens_at' => '06:00:00', 'closes_at' => '12:00:00', 'late_after' => '06:30:00', 'active_days' => [1, 2, 3, 4, 5], 'is_active' => true]);

    $seedSub = function (Student $st, SchoolClass $cls, string $dateStr, string $type) use ($period, $tUser) {
        $session = AttendanceSession::firstOrCreate(
            ['attendance_period_id' => $period->id, 'session_date' => $dateStr],
            ['opens_at' => "{$dateStr} 06:00:00", 'closes_at' => "{$dateStr} 12:00:00", 'late_after' => "{$dateStr} 06:30:00", 'status' => 'open']
        );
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
            'submitted_at' => Carbon::parse("{$dateStr} 07:00:00", 'Asia/Jakarta'),
            'latitude' => -6.8409,
            'longitude' => 108.0172,
            'distance_from_school_m' => 0.0,
            'geofence_flag' => 'inside',
            'attendance_type' => $type,
            'is_late' => $type === 'terlambat',
            'status' => $type === 'alpa' ? 'rejected' : 'accepted',
            'notes' => 'Data uji grafik',
            'lock_version' => 0,
            'idempotency_key' => hash('sha256', $st->id . '|' . $dateStr . '|' . Str::uuid()),
        ]);
    };

    // Kelas 1: Hadir=2, Terlambat=1, Sakit=1, Izin=1, Alpa=1 (Total=6)
    $seedSub($s1, $class1, $day1, 'hadir');
    $seedSub($s2, $class1, $day1, 'terlambat');
    $seedSub($s3, $class1, $day1, 'sakit');
    $seedSub($s1, $class1, $day2, 'hadir');
    $seedSub($s2, $class1, $day2, 'izin');
    $seedSub($s3, $class1, $day2, 'alpa');

    // Kelas 2: Hadir=1 (Total=1)
    $seedSub($sOther, $class2, $day1, 'hadir');

    // 1. Web Chart Filter per Kelas & Bulan
    runChartTest('1. Grafik Batang & Pie di /dashboard-guru terfilter akurat sesuai kelas & bulan', function () use ($kernel, $app, $tUser, $class1, $class2, $month) {
        Auth::login($tUser);

        $r1 = sendChartReq($kernel, $app, "/dashboard-guru?chart_class_id={$class1->id}&chart_month={$month}");
        if ($r1->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-guru gagal: HTTP ' . $r1->getStatusCode());
        }
        $html1 = $r1->getContent();
        foreach (['id="modulGrafikKehadiran"', 'id="attendanceBarChart"', 'id="attendancePieChart"', 'chart-export.js', 'id="btnDownloadAttendanceBar"', 'id="btnDownloadAttendancePie"', 'id="btnDownloadAllAttendanceCharts"', '"values":[2,1,1,1,1]', '"total":6'] as $needle) {
            if (!str_contains($html1, $needle)) {
                throw new Exception("Konten grafik kelas 1 tidak menemukan '{$needle}'.");
            }
        }

        $r2 = sendChartReq($kernel, $app, "/dashboard-guru?chart_class_id={$class2->id}&chart_month={$month}");
        $html2 = $r2->getContent();
        foreach (['"values":[1,0,0,0,0]', '"total":1', 'Kelas X-CHART-2'] as $needle) {
            if (!str_contains($html2, $needle)) {
                throw new Exception("Filter kelas 2 tidak akurat, tidak menemukan '{$needle}'.");
            }
        }

        return 'Filter kelas 1 -> [2,1,1,1,1] (total 6); filter kelas 2 -> [1,0,0,0,0] (total 1) dengan grafik batang & pie.';
    });

    // 2. Export Excel (.xlsx) mengandung XML valid + Native Bar Chart & Pie Chart
    runChartTest('2. Export .xlsx berisi file ZIP valid, semua XML well-formed, numeric cells, Bar & Pie Chart', function () use ($kernel, $app, $tUser, $class1, $month, &$tmpFiles) {
        Auth::login($tUser);

        $res = sendChartReq($kernel, $app, "/guru/pemeriksaan-kelas/export?class_id={$class1->id}&month={$month}");
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Export Excel gagal: HTTP ' . $res->getStatusCode());
        }
        $bin = $res->getContent();
        if (!str_starts_with($bin, "PK\x03\x04")) {
            throw new Exception('Output export bukan file .xlsx (ZIP) yang valid.');
        }

        $xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_chart_export_' . uniqid() . '.xlsx';
        file_put_contents($xlsxPath, $bin);
        $tmpFiles[] = $xlsxPath;

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new Exception('Gagal membuka archive .xlsx hasil export.');
        }

        $requiredEntries = [
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
            'xl/worksheets/sheet1.xml',
            'xl/worksheets/_rels/sheet1.xml.rels',
            'xl/drawings/drawing1.xml',
            'xl/drawings/_rels/drawing1.xml.rels',
            'xl/charts/chart1.xml',
            'xl/charts/chart2.xml',
        ];

        $contents = [];
        foreach ($requiredEntries as $entry) {
            $xml = $zip->getFromName($entry);
            if ($xml === false) {
                $zip->close();
                throw new Exception("Komponen OpenXML wajib '{$entry}' tidak ditemukan di dalam .xlsx.");
            }
            $dom = new DOMDocument();
            libxml_use_internal_errors(true);
            libxml_clear_errors();
            $ok = $dom->loadXML($xml);
            $errs = libxml_get_errors();
            libxml_use_internal_errors(false);
            if (!$ok || !empty($errs)) {
                $zip->close();
                $firstErr = $errs[0]->message ?? 'Unknown XML error';
                throw new Exception("XML tidak valid pada '{$entry}': {$firstErr}");
            }
            $contents[$entry] = $xml;
        }
        $zip->close();

        // Verifikasi urutan <mergeCells> sebelum <drawing r:id="rId1"/> dan sel numerik <v>
        $sheetXml = $contents['xl/worksheets/sheet1.xml'];
        $mergePos = strpos($sheetXml, '</mergeCells>');
        $drawPos = strpos($sheetXml, '<drawing r:id="rId1"/>');
        if ($mergePos === false || $drawPos === false || $drawPos < $mergePos) {
            throw new Exception('Urutan elemen sheet1.xml tidak sesuai ECMA-376 (<drawing> harus setelah </mergeCells>).');
        }
        if (!preg_match('/<c r="B\d+" s="3"><v>2<\/v><\/c>/', $sheetXml)) {
            throw new Exception('Nilai Summary Hadir=2 tidak tersimpan sebagai sel numeric <v>.');
        }

        // Verifikasi Bar Chart (chart1.xml)
        $c1 = $contents['xl/charts/chart1.xml'];
        foreach (['<c:barChart>', '<c:catAx>', '<c:valAx>', 'Grafik Batang Kehadiran', '<c:pt idx="0"><c:v>2</c:v></c:pt>', '<c:pt idx="4"><c:v>1</c:v></c:pt>'] as $needle) {
            if (!str_contains($c1, $needle)) {
                throw new Exception("chart1.xml (Bar Chart) kurang elemen '{$needle}'.");
            }
        }

        // Verifikasi Pie Chart (chart2.xml) — wajib showPercent=1 dan TANPA catAx
        $c2 = $contents['xl/charts/chart2.xml'];
        foreach (['<c:pieChart>', '<c:showPercent val="1"/>', 'Proporsi Kehadiran', '<c:pt idx="0"><c:v>2</c:v></c:pt>'] as $needle) {
            if (!str_contains($c2, $needle)) {
                throw new Exception("chart2.xml (Pie Chart) kurang elemen '{$needle}'.");
            }
        }
        if (str_contains($c2, '<c:catAx>') || str_contains($c2, '<c:valAx>')) {
            throw new Exception('chart2.xml (Pie Chart) tidak boleh memiliki elemen axis.');
        }

        return 'File .xlsx valid (' . strlen($bin) . ' bytes), 11 komponen OpenXML lulus DOMDocument, Bar Chart & Pie Chart native tersemat akurat.';
    });
} finally {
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
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR GRAFIK WEB & EXCEL CHART: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
