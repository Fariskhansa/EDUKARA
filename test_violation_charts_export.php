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
use App\Models\ClassEnrollment;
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

echo "====================================================================\n";
echo " PENGUJIAN GRAFIK PELANGGARAN WEB & NATIVE EXCEL CHART (.XLSX)\n";
echo "====================================================================\n\n";

$results = [];

function runVioChartTest(string $name, callable $callback): void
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

function sendVioChartReq($kernel, $app, string $uri)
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
$beforeLogId = (int) (ActivityLog::max('id') ?? 0);

$createdUserIds = [];
$createdTeacherIds = [];
$createdStudentIds = [];
$createdClassIds = [];
$createdCatIds = [];
$createdViolationIds = [];
$tmpFiles = [];

try {
    $tUser = User::create([
        'name' => 'Guru Uji Pelanggaran Chart',
        'username' => 'guru_vio_chart_' . uniqid(),
        'password' => Hash::make('situraja123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $tUser->id;
    $tUser->roles()->attach($guruRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    $teacher = Teacher::create([
        'user_id' => $tUser->id,
        'nip' => '199202022022121777',
        'full_name' => 'Guru Uji Pelanggaran Chart',
        'is_active' => true,
    ]);
    $createdTeacherIds[] = $teacher->id;

    $class1 = SchoolClass::create(['academic_year_id' => $activeYear->id, 'name' => 'X-VIO-1', 'grade_level' => 10, 'program' => 'Umum', 'is_active' => true]);
    $class2 = SchoolClass::create(['academic_year_id' => $activeYear->id, 'name' => 'X-VIO-2', 'grade_level' => 10, 'program' => 'Umum', 'is_active' => true]);
    $createdClassIds = [$class1->id, $class2->id];

    $mkStudent = function (string $nis, string $name, SchoolClass $cls) use (&$createdUserIds, &$createdStudentIds, $siswaRoleId, $activeYear) {
        $u = User::create(['name' => $name, 'password' => null, 'is_active' => true]);
        $createdUserIds[] = $u->id;
        $u->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);
        $s = Student::create(['user_id' => $u->id, 'nis' => $nis, 'full_name' => $name, 'gender' => 'L', 'status' => 'aktif']);
        $createdStudentIds[] = $s->id;
        ClassEnrollment::create(['student_id' => $s->id, 'class_id' => $cls->id, 'academic_year_id' => $activeYear->id, 'enrolled_at' => now()->toDateString()]);
        return $s;
    };

    $s1 = $mkStudent('5500101', 'Rizal Vio Uji', $class1);
    $s2 = $mkStudent('5500201', 'Sari Vio Uji 2', $class2);

    $cat1 = ViolationCategory::create(['code' => 'UVC1', 'name' => 'Atribut Uji Tidak Lengkap', 'default_points' => 5, 'severity' => 'ringan', 'is_active' => true]);
    $cat2 = ViolationCategory::create(['code' => 'UVC2', 'name' => 'Terlambat Uji Apel', 'default_points' => 10, 'severity' => 'ringan', 'is_active' => true]);
    $createdCatIds = [$cat1->id, $cat2->id];

    $v1 = StudentViolation::create([
        'student_id' => $s1->id, 'class_id' => $class1->id, 'violation_category_id' => $cat1->id,
        'reported_by' => $tUser->id, 'occurred_at' => Carbon::parse('2026-12-10 08:00:00', 'Asia/Jakarta'),
        'points' => 5, 'description' => 'Tidak pakai dasi', 'status' => 'recorded',
    ]);
    $v2 = StudentViolation::create([
        'student_id' => $s1->id, 'class_id' => $class1->id, 'violation_category_id' => $cat1->id,
        'reported_by' => $tUser->id, 'occurred_at' => Carbon::parse('2026-12-11 08:00:00', 'Asia/Jakarta'),
        'points' => 5, 'description' => 'Tidak pakai topi', 'status' => 'recorded',
    ]);
    $v3 = StudentViolation::create([
        'student_id' => $s1->id, 'class_id' => $class1->id, 'violation_category_id' => $cat2->id,
        'reported_by' => $tUser->id, 'occurred_at' => Carbon::parse('2026-12-12 07:15:00', 'Asia/Jakarta'),
        'points' => 10, 'description' => 'Datang terlambat apel', 'status' => 'recorded',
    ]);
    $v4 = StudentViolation::create([
        'student_id' => $s2->id, 'class_id' => $class2->id, 'violation_category_id' => $cat2->id,
        'reported_by' => $tUser->id, 'occurred_at' => Carbon::parse('2026-12-12 07:20:00', 'Asia/Jakarta'),
        'points' => 10, 'description' => 'Kelas lain', 'status' => 'recorded',
    ]);
    $createdViolationIds = [$v1->id, $v2->id, $v3->id, $v4->id];

    // 1. Halaman Pelanggaran Guru menampilkan Grafik Batang & Grafik Pie terfilter kelas
    runVioChartTest('1. Grafik Batang & Pie di /dashboard-guru/pelanggaran terfilter akurat per kelas', function () use ($kernel, $app, $tUser, $class1) {
        Auth::login($tUser);
        $res = sendVioChartReq($kernel, $app, "/dashboard-guru/pelanggaran?v_class_id={$class1->id}");
        if ($res->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-guru/pelanggaran gagal: HTTP ' . $res->getStatusCode());
        }
        $html = $res->getContent();
        foreach (['id="modulGrafikPelanggaran"', 'id="violationQuickBarChart"', 'id="violationQuickPieChart"', 'chart-export.js', 'id="btnDownloadViolationBar"', 'id="btnDownloadViolationPie"', 'id="btnDownloadAllViolationCharts"', 'btn-download-v-chart', 'Atribut Uji Tidak Lengkap', 'Terlambat Uji Apel', 'Ekspor Excel + Grafik (.xlsx)'] as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Halaman Pelanggaran Guru tidak menemukan '{$needle}'.");
            }
        }
        if (!str_contains($html, '"counts":[2,1]') && !str_contains($html, '"counts":[2, 1]')) {
            throw new Exception('Jumlah kasus grafik kelas 1 seharusnya [2,1].');
        }
        return 'Panel grafik batang & pie tampil langsung di /dashboard-guru/pelanggaran dengan data kelas 1 [2,1].';
    });

    // 2. Export Excel Pelanggaran mengandung 3 sheet + XML valid + Native Bar Chart & Pie Chart
    runVioChartTest('2. Export Excel Pelanggaran memuat 3 sheet, seluruh XML valid, Bar Chart & Pie Chart native', function () use ($kernel, $app, $tUser, $class1, &$tmpFiles) {
        Auth::login($tUser);
        $res = sendVioChartReq($kernel, $app, "/pelanggaran/laporan/export?class_id={$class1->id}");
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Export Excel Pelanggaran gagal: HTTP ' . $res->getStatusCode());
        }
        $bin = $res->getContent();
        if (!str_starts_with($bin, "PK\x03\x04")) {
            throw new Exception('Output bukan file .xlsx valid.');
        }

        $xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_vio_chart_' . uniqid() . '.xlsx';
        file_put_contents($xlsxPath, $bin);
        $tmpFiles[] = $xlsxPath;

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new Exception('Gagal membuka ZIP .xlsx.');
        }

        $required = [
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
            'xl/worksheets/sheet1.xml',
            'xl/worksheets/sheet2.xml',
            'xl/worksheets/sheet3.xml',
            'xl/worksheets/_rels/sheet3.xml.rels',
            'xl/drawings/drawing1.xml',
            'xl/drawings/_rels/drawing1.xml.rels',
            'xl/charts/chart1.xml',
            'xl/charts/chart2.xml',
        ];

        $parts = [];
        foreach ($required as $entry) {
            $xml = $zip->getFromName($entry);
            if ($xml === false) {
                $zip->close();
                throw new Exception("Komponen OpenXML '{$entry}' tidak ditemukan.");
            }
            $dom = new DOMDocument();
            libxml_use_internal_errors(true);
            libxml_clear_errors();
            $ok = $dom->loadXML($xml);
            $errs = libxml_get_errors();
            libxml_use_internal_errors(false);
            if (!$ok || !empty($errs)) {
                $zip->close();
                throw new Exception("XML tidak valid pada '{$entry}': " . ($errs[0]->message ?? 'error'));
            }
            $parts[$entry] = $xml;
        }
        $zip->close();

        foreach (['Laporan Pelanggaran', 'Rekap Poin Siswa', 'Grafik Pelanggaran'] as $sheetName) {
            if (!str_contains($parts['xl/workbook.xml'], $sheetName)) {
                throw new Exception("Sheet '{$sheetName}' tidak ditemukan di workbook.xml.");
            }
        }

        $s3 = $parts['xl/worksheets/sheet3.xml'];
        if (strpos($s3, '<drawing r:id="rId1"/>') < strpos($s3, '</mergeCells>')) {
            throw new Exception('Urutan ECMA-376 sheet3.xml salah (<drawing> harus setelah </mergeCells>).');
        }
        if (!str_contains($s3, 't="n" s="3"><v>2</v>')) {
            throw new Exception('Sel numeric Jumlah Kasus=2 tidak ditemukan di sheet3.xml.');
        }

        $c1 = $parts['xl/charts/chart1.xml'];
        if (!str_contains($c1, '<c:barChart>') || !str_contains($c1, '<c:catAx>') || !str_contains($c1, '<c:pt idx="0"><c:v>2</c:v></c:pt>')) {
            throw new Exception('chart1.xml (Bar Chart) tidak lengkap.');
        }

        $c2 = $parts['xl/charts/chart2.xml'];
        if (!str_contains($c2, '<c:pieChart>') || !str_contains($c2, '<c:showPercent val="1"/>') || str_contains($c2, '<c:catAx>')) {
            throw new Exception('chart2.xml (Pie Chart) tidak sesuai.');
        }

        return 'File .xlsx valid (' . strlen($bin) . ' bytes), 3 sheet, 13 komponen OpenXML lulus DOMDocument, Bar Chart & Pie Chart native akurat.';
    });

    // 3. Export Excel kosong (0 pelanggaran) tetap menghasilkan .xlsx valid tanpa error XML
    runVioChartTest('3. Export Excel Pelanggaran kosong (0 data) tetap valid tanpa broken chart', function () use ($kernel, $app, $tUser, $class1, &$tmpFiles) {
        Auth::login($tUser);
        $res = sendVioChartReq($kernel, $app, "/pelanggaran/laporan/export?class_id={$class1->id}&start_date=2025-01-01&end_date=2025-01-05");
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Export kosong gagal: HTTP ' . $res->getStatusCode());
        }
        $xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_vio_empty_' . uniqid() . '.xlsx';
        file_put_contents($xlsxPath, $res->getContent());
        $tmpFiles[] = $xlsxPath;

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new Exception('ZIP kosong rusak.');
        }
        if ($zip->getFromName('xl/drawings/drawing1.xml') !== false) {
            $zip->close();
            throw new Exception('Export kosong seharusnya tidak menyisipkan drawing chart kosong.');
        }
        $s3 = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();

        $dom = new DOMDocument();
        if (!$dom->loadXML($s3) || !str_contains($s3, 'Belum ada data pelanggaran')) {
            throw new Exception('Sheet 3 kosong tidak valid atau pesan kosong hilang.');
        }
        return 'Export 0 data menghasilkan .xlsx valid 3 sheet tanpa broken chart.';
    });
} finally {
    if (!empty($createdViolationIds)) {
        StudentViolation::whereIn('id', $createdViolationIds)->delete();
    }
    if (!empty($createdCatIds)) {
        ViolationCategory::whereIn('id', $createdCatIds)->delete();
    }
    if (!empty($createdStudentIds)) {
        ClassEnrollment::whereIn('student_id', $createdStudentIds)->delete();
        Student::withTrashed()->whereIn('id', $createdStudentIds)->forceDelete();
    }
    if (!empty($createdClassIds)) {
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
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR GRAFIK PELANGGARAN & EXCEL CHART: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
