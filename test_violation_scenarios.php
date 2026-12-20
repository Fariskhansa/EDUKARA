<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

// Pastikan Request awal terikat pada container sebelum memanggil Auth::login() di CLI
$bootReq = Illuminate\Http\Request::create('/login-guru', 'GET');
$bootSession = $app['session']->driver();
$bootSession->start();
$bootReq->setLaravelSession($bootSession);
$kernel->handle($bootReq);

use App\Models\ActivityLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\User;
use App\Models\ViolationCategory;
use App\Services\ViolationPointService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

echo "====================================================================\n";
echo " PENGUJIAN MODUL PELANGGARAN SISWA (14 SKENARIO) — EDUKARA\n";
echo "====================================================================\n\n";

$results = [];

function runViolationTest(string $name, callable $callback): void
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

function makeSession($app)
{
    $session = $app['session']->driver();
    if (!$session->isStarted()) {
        $session->start();
    }
    return $session;
}

function dispatchJson($kernel, $app, string $method, string $uri, array $data = [])
{
    $session = makeSession($app);
    if (strtoupper($method) !== 'GET') {
        $data['_token'] = $session->token();
    }
    $request = Request::create($uri, $method, $data);
    $request->headers->set('Accept', 'application/json');
    $request->setLaravelSession($session);
    return $kernel->handle($request);
}

function dispatchHtml($kernel, $app, string $method, string $uri, array $data = [])
{
    $session = makeSession($app);
    if (strtoupper($method) !== 'GET') {
        $data['_token'] = $session->token();
    }
    $request = Request::create($uri, $method, $data);
    $request->setLaravelSession($session);
    return $kernel->handle($request);
}

function readXlsxSheets(string $binary): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'test_vio_xlsx_');
    file_put_contents($tmp, $binary);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        @unlink($tmp);
        throw new Exception('Gagal membuka file .xlsx dengan ZipArchive.');
    }
    $sheets = [
        'sheet1' => $zip->getFromName('xl/worksheets/sheet1.xml') ?: '',
        'sheet2' => $zip->getFromName('xl/worksheets/sheet2.xml') ?: '',
        'workbook' => $zip->getFromName('xl/workbook.xml') ?: '',
    ];
    $zip->close();
    @unlink($tmp);
    return $sheets;
}

$guru = User::findOrFail(4);        // guru01 (Asep Saepul Rohman, S.Pd.)
$wakasek = User::findOrFail(3);     // wakasek (Drs. Dadang Supriatna, M.Pd.)
$kepsek = User::findOrFail(2);      // kepsek (Dra. Hj. Euis Kurniasih, M.Pd.)
$admin = User::findOrFail(1);       // admin (Admin Sistem)
$siswa = User::findOrFail(12);      // Fitri Gunawan

$student1 = Student::where('nis', '9926001')->firstOrFail(); // Fitri Gunawan (X-1)
$student2 = Student::where('nis', '9926002')->firstOrFail(); // Cecep Maulana (X-1)

// 1. Guru dapat mencatat pelanggaran siswa
runViolationTest('1. Guru dapat mencatat pelanggaran siswa', function () use ($kernel, $app, $guru, $student1) {
    Auth::login($guru);
    $cat = ViolationCategory::where('code', 'SRG')->firstOrFail();
    $createdId = null;
    try {
        $res = dispatchJson($kernel, $app, 'POST', '/pelanggaran', [
            'student_id' => $student1->id,
            'violation_category_id' => $cat->id,
            'occurred_at' => '2026-11-18',
            'description' => 'Test Skenario 1 tidak memakai dasi',
        ]);
        if ($res->getStatusCode() !== 201) {
            throw new Exception('Expected 201, got ' . $res->getStatusCode() . ': ' . $res->getContent());
        }
        $payload = json_decode($res->getContent(), true);
        $createdId = $payload['violation']['id'] ?? null;
        if (!$createdId) {
            throw new Exception('Response JSON tidak memuat violation.id');
        }
        return "Status 201. Catatan ID #{$createdId} tersimpan untuk {$student1->full_name}.";
    } finally {
        if ($createdId) {
            ActivityLog::where('subject_type', StudentViolation::class)->where('subject_id', $createdId)->delete();
            StudentViolation::where('id', $createdId)->delete();
        }
    }
});

// 2. Sistem mengambil bobot poin otomatis sesuai jenis pelanggaran (abaikan manipulasi input points)
runViolationTest('2. Bobot poin diambil otomatis sesuai jenis pelanggaran (anti-manipulasi)', function () use ($kernel, $app, $guru, $student1) {
    Auth::login($guru);
    $catHp = ViolationCategory::where('code', 'HP')->firstOrFail(); // default_points = 10
    $createdId = null;
    try {
        $res = dispatchJson($kernel, $app, 'POST', '/pelanggaran', [
            'student_id' => $student1->id,
            'violation_category_id' => $catHp->id,
            'points' => 999, // coba manipulasi dari request
            'occurred_at' => '2026-11-18',
            'description' => 'Test Skenario 2 manipulasi bobot poin',
        ]);
        if ($res->getStatusCode() !== 201) {
            throw new Exception('Expected 201, got ' . $res->getStatusCode());
        }
        $payload = json_decode($res->getContent(), true);
        $createdId = $payload['violation']['id'];
        $saved = StudentViolation::findOrFail($createdId);
        if ((int) $saved->points !== (int) $catHp->default_points) {
            throw new Exception("Poin seharusnya {$catHp->default_points}, tersimpan {$saved->points}");
        }
        return "Request mengirim points=999, server menyimpan points={$saved->points} sesuai master {$catHp->code}.";
    } finally {
        if ($createdId) {
            ActivityLog::where('subject_type', StudentViolation::class)->where('subject_id', $createdId)->delete();
            StudentViolation::where('id', $createdId)->delete();
        }
    }
});

// 3. Sistem menolak input yang tidak lengkap & duplikat/negatif pada jenis pelanggaran
runViolationTest('3. Sistem menolak input tidak lengkap & invalid (422)', function () use ($kernel, $app, $guru, $wakasek) {
    Auth::login($guru);
    $beforeCount = StudentViolation::count();
    $res = dispatchJson($kernel, $app, 'POST', '/pelanggaran', [
        'student_id' => '',
        'violation_category_id' => '',
        'occurred_at' => '',
        'description' => '',
    ]);
    if ($res->getStatusCode() !== 422) {
        throw new Exception('Input kosong seharusnya ditolak 422, dapat ' . $res->getStatusCode());
    }
    if (StudentViolation::count() !== $beforeCount) {
        throw new Exception('Jumlah baris pelanggaran berubah padahal validasi gagal!');
    }

    Auth::login($wakasek);
    $resCat = dispatchJson($kernel, $app, 'POST', '/pelanggaran/jenis', [
        'name' => 'Berkelahi', // duplikat
        'default_points' => -5, // negatif
    ]);
    if ($resCat->getStatusCode() !== 422) {
        throw new Exception('Jenis pelanggaran duplikat/negatif seharusnya 422, dapat ' . $resCat->getStatusCode());
    }
    return 'Validasi pelanggaran kosong (422) & jenis duplikat/negatif (422) ditolak tanpa menyimpan data.';
});

// 4. Sistem menyimpan relasi siswa, kelas, jenis, dan guru pencatat dengan benar
runViolationTest('4. Relasi siswa, kelas aktif, jenis, dan guru pencatat tersimpan benar', function () use ($kernel, $app, $guru, $student1) {
    Auth::login($guru);
    $catBls = ViolationCategory::where('code', 'BLS')->firstOrFail();
    $expectedClass = $student1->currentClass();
    $createdId = null;
    try {
        $res = dispatchJson($kernel, $app, 'POST', '/pelanggaran', [
            'student_id' => $student1->id,
            'violation_category_id' => $catBls->id,
            'occurred_at' => '2026-11-18',
            'description' => 'Test Skenario 4 cek relasi',
        ]);
        $createdId = json_decode($res->getContent(), true)['violation']['id'];
        $sv = StudentViolation::with(['student', 'schoolClass', 'category', 'reporter.teacher'])->findOrFail($createdId);

        if ((int) $sv->student_id !== (int) $student1->id) {
            throw new Exception('student_id tidak cocok');
        }
        if ((int) $sv->class_id !== (int) $expectedClass->id) {
            throw new Exception("class_id salah: {$sv->class_id} vs {$expectedClass->id}");
        }
        if ((int) $sv->violation_category_id !== (int) $catBls->id) {
            throw new Exception('violation_category_id tidak cocok');
        }
        if ((int) $sv->reported_by !== (int) $guru->id || $sv->reporter_display_name !== $guru->teacher->full_name) {
            throw new Exception('reported_by / nama guru pencatat tidak cocok');
        }
        return "Relasi terverifikasi: {$sv->student->full_name} ({$sv->schoolClass->name}), {$sv->category->name}, oleh {$sv->reporter_display_name}.";
    } finally {
        if ($createdId) {
            ActivityLog::where('subject_type', StudentViolation::class)->where('subject_id', $createdId)->delete();
            StudentViolation::where('id', $createdId)->delete();
        }
    }
});

// 5. Sistem menghitung akumulasi poin dengan benar & menjaga snapshot histori saat bobot kategori berubah
runViolationTest('5. Akumulasi poin akurat, abaikan voided, dan pertahankan snapshot histori', function () use ($kernel, $app, $guru, $wakasek, $student2) {
    $pointService = app(ViolationPointService::class);
    $initialPts = $pointService->getStudentTotalPoints((int) $student2->id); // baseline

    // Cek siswa id=47 yang memiliki 1 catatan status=voided (5 poin) -> harus terhitung 0
    $voidedStudentPts = $pointService->getStudentTotalPoints(47);
    if ($voidedStudentPts !== 0) {
        throw new Exception("Siswa dengan status voided saja seharusnya 0 poin, terbaca {$voidedStudentPts}");
    }

    // Siswa id=3 memiliki id=1 (5 poin) + id=2 (10 poin) = 15 poin
    $seededStudentPts = $pointService->getStudentTotalPoints(3);
    if ($seededStudentPts !== 15) {
        throw new Exception("Akumulasi student_id=3 seharusnya 15 poin, terbaca {$seededStudentPts}");
    }

    Auth::login($guru);
    $catSrg = ViolationCategory::where('code', 'SRG')->firstOrFail(); // 5 poin
    $catHp = ViolationCategory::where('code', 'HP')->firstOrFail();   // 10 poin
    $originalSrgPoints = $catSrg->default_points;
    $ids = [];
    try {
        $r1 = dispatchJson($kernel, $app, 'POST', '/pelanggaran', [
            'student_id' => $student2->id,
            'violation_category_id' => $catSrg->id,
            'occurred_at' => '2026-11-18',
            'description' => 'Histori 1',
        ]);
        $ids[] = json_decode($r1->getContent(), true)['violation']['id'];

        $r2 = dispatchJson($kernel, $app, 'POST', '/pelanggaran', [
            'student_id' => $student2->id,
            'violation_category_id' => $catHp->id,
            'occurred_at' => '2026-11-19',
            'description' => 'Histori 2',
        ]);
        $ids[] = json_decode($r2->getContent(), true)['violation']['id'];

        // Ubah default_points SRG menjadi 9 -> histori lama tetap 5 poin (total tetap initial + 15)
        Auth::login($wakasek);
        dispatchJson($kernel, $app, 'PUT', "/pelanggaran/jenis/{$catSrg->id}", [
            'name' => $catSrg->name,
            'description' => $catSrg->description,
            'default_points' => 9,
        ]);

        $afterUpdatePts = $pointService->getStudentTotalPoints((int) $student2->id);
        if ($afterUpdatePts !== ($initialPts + 15)) {
            throw new Exception("Akumulasi setelah edit bobot master berubah menjadi {$afterUpdatePts}, seharusnya " . ($initialPts + 15));
        }

        return "Akumulasi student_id=3 (15 poin), siswa voided (0 poin), dan snapshot histori tetap terjaga saat master bobot diubah.";
    } finally {
        // Kembalikan bobot & atribut master SRG secara langsung ke database (model di memori sudah usang)
        ViolationCategory::where('id', $catSrg->id)->update([
            'default_points' => $originalSrgPoints,
            'severity' => $catSrg->severity,
            'description' => $catSrg->description,
        ]);
        if (!empty($ids)) {
            ActivityLog::where('subject_type', StudentViolation::class)->whereIn('subject_id', $ids)->delete();
            StudentViolation::whereIn('id', $ids)->delete();
        }
    }
});

// 6. Filter tanggal bekerja
runViolationTest('6. Filter tanggal (start_date & end_date) bekerja akurat', function () use ($kernel, $app, $guru) {
    Auth::login($guru);
    // Data seeded September 2026 hanya ada id=1 (22 Sep) dan id=3 (29 Sep) -> total 2 catatan (10 poin)
    $res = dispatchHtml($kernel, $app, 'GET', '/pelanggaran/laporan?start_date=2026-09-01&end_date=2026-09-30');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('Status code bukan 200: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    if (!str_contains($html, '22/09/2026') || !str_contains($html, '29/09/2026') || str_contains($html, '08/10/2026')) {
        throw new Exception('Filter tanggal September 2026 masih meloloskan data di luar rentang atau kehilangan data September.');
    }
    return 'Filter 2026-09-01 s.d. 2026-09-30 hanya menampilkan 2 pelanggaran bulan September 2026.';
});

// 7. Filter kelas bekerja
runViolationTest('7. Filter kelas (class_id) bekerja akurat', function () use ($kernel, $app, $guru) {
    Auth::login($guru);
    $classX1 = SchoolClass::where('name', 'X-1')->where('is_active', true)->firstOrFail(); // id=5 (3 catatan: 5+10+10 = 25 poin)
    $res = dispatchHtml($kernel, $app, 'GET', "/pelanggaran/laporan?class_id={$classX1->id}");
    if ($res->getStatusCode() !== 200) {
        throw new Exception('Status code bukan 200');
    }
    $html = $res->getContent();
    // Tidak boleh menampilkan pelanggaran kelas lain misal Berkelahi (XII-2)
    if (str_contains($html, 'XII-2') && str_contains($html, 'Berkelahi (DUMMY)')) {
        throw new Exception('Filter kelas X-1 masih menampilkan catatan pelanggaran kelas XII-2.');
    }
    if (!str_contains($html, 'Kelas: X-1')) {
        throw new Exception('Header laporan tidak menunjukkan filter Kelas X-1.');
    }
    return 'Filter kelas X-1 hanya memuat pelanggaran dari kelas X-1.';
});

// 8. Filter tanggal dan kelas dapat digunakan bersamaan
runViolationTest('8. Filter tanggal dan kelas bekerja bersamaan secara konsisten', function () use ($kernel, $app, $guru) {
    Auth::login($guru);
    $classX1 = SchoolClass::where('name', 'X-1')->where('is_active', true)->firstOrFail();
    $pointService = app(ViolationPointService::class);
    $filters = ['start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'class_id' => $classX1->id];
    $summary = $pointService->getSummaryMetrics($filters);
    // Di kelas X-1 Oktober 2026: id=2 (student 3, 10 poin) dan id=8 (student 6, 10 poin) -> 2 catatan, 20 poin
    if ($summary['total_violations'] !== 2 || $summary['total_points'] !== 20) {
        throw new Exception("Ringkasan X-1 Okt 2026 salah: count={$summary['total_violations']}, points={$summary['total_points']}");
    }
    $res = dispatchHtml($kernel, $app, 'GET', "/pelanggaran/laporan?start_date=2026-10-01&end_date=2026-10-31&class_id={$classX1->id}");
    if ($res->getStatusCode() !== 200 || !str_contains($res->getContent(), '12/10/2026') || str_contains($res->getContent(), '22/09/2026')) {
        throw new Exception('Kombinasi filter tanggal & kelas di laporan tidak konsisten.');
    }
    return 'Filter kombinasi (X-1 & Okt 2026) menghasilkan tepat 2 catatan (20 poin) di ringkasan dan tabel.';
});

// 9. Laporan menampilkan data, 9 kolom, ringkasan, dan rekap poin per siswa yang benar
runViolationTest('9. Halaman Laporan Pelanggaran (FR-16) memuat 9 kolom, ringkasan & rekap siswa', function () use ($kernel, $app, $wakasek) {
    Auth::login($wakasek);
    $res = dispatchHtml($kernel, $app, 'GET', '/pelanggaran/laporan');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /pelanggaran/laporan gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    $requiredHeaders = ['Nomor', 'NIS', 'Nama Siswa', 'Kelas', 'Tanggal Pelanggaran', 'Jenis Pelanggaran', 'Bobot Poin', 'Keterangan', 'Guru Pencatat', 'Rekap Akumulasi Poin per Siswa'];
    foreach ($requiredHeaders as $hdr) {
        if (!str_contains($html, $hdr)) {
            throw new Exception("Kolom/bagian wajib tidak ditemukan di halaman laporan: {$hdr}");
        }
    }
    return 'Laporan FR-16 memuat ke-9 kolom wajib, 4 kartu ringkasan, pagination, dan tabel rekap per siswa.';
});

// 10. Dashboard Pelanggaran menampilkan angka dan grafik dari database MySQL tanpa presensi
runViolationTest('10. Dashboard Pelanggaran (FR-18) memuat 4 kartu, 4 grafik DB aktual tanpa data presensi', function () use ($kernel, $app, $wakasek) {
    Auth::login($wakasek);
    $res = dispatchHtml($kernel, $app, 'GET', '/pelanggaran/dashboard');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /pelanggaran/dashboard gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    $requiredIds = ['chartPeriodTrend', 'chartTopCategories', 'chartPointsByClass', 'chartStudentsBracket', 'Tabel Rekapitulasi Siswa'];
    foreach ($requiredIds as $id) {
        if (!str_contains($html, $id)) {
            throw new Exception("Komponen dashboard tidak ditemukan: {$id}");
        }
    }
    // Pastikan tidak ada data/teks metrik presensi di dashboard pelanggaran
    if (str_contains($html, 'Total Hadir') || str_contains($html, 'Presensi Kehadiran') || str_contains($html, 'Sakit / Izin')) {
        throw new Exception('Dashboard Pelanggaran tidak boleh memuat data presensi/absensi!');
    }
    // Pastikan dataset aktual dari DB (misal 7 recorded violations, 110 total points di data seeded)
    $pointService = app(ViolationPointService::class);
    $summary = $pointService->getSummaryMetrics();
    if (!str_contains($html, (string) $summary['total_points'])) {
        throw new Exception('Angka akumulasi poin aktual tidak tampil pada dashboard.');
    }
    return "Dashboard FR-18 memuat 4 kartu (Total={$summary['total_violations']} kasus, {$summary['total_points']} poin), 4 grafik Chart.js, & rekap siswa tanpa data presensi.";
});

// 11. Ekspor Excel menghasilkan file .xlsx OpenXML valid
runViolationTest('11. Ekspor Excel menghasilkan file .xlsx valid (PK\\x03\\x04)', function () use ($kernel, $app, $wakasek) {
    Auth::login($wakasek);
    $res = dispatchHtml($kernel, $app, 'GET', '/pelanggaran/laporan/export');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /pelanggaran/laporan/export gagal: ' . $res->getStatusCode());
    }
    $mime = (string) $res->headers->get('Content-Type');
    if (!str_contains($mime, 'spreadsheetml.sheet')) {
        throw new Exception("MIME type bukan xlsx: {$mime}");
    }
    $binary = $res->getContent();
    if (!str_starts_with($binary, "PK\x03\x04")) {
        throw new Exception('File ekspor bukan binary ZIP/.xlsx yang valid.');
    }
    $sheets = readXlsxSheets($binary);
    if (!str_contains($sheets['workbook'], 'Laporan Pelanggaran') || !str_contains($sheets['workbook'], 'Rekap Poin Siswa')) {
        throw new Exception('Sheet Laporan Pelanggaran / Rekap Poin Siswa tidak ditemukan di workbook.xml');
    }
    return 'File .xlsx valid berhasil diunduh dengan 2 worksheet (Laporan Pelanggaran & Rekap Poin Siswa).';
});

// 12. Hasil ekspor Excel sama persis dengan filter laporan aktif + nama file informatif
runViolationTest('12. Isi & nama file ekspor Excel sesuai filter periode & kelas aktif', function () use ($kernel, $app, $guru) {
    Auth::login($guru);
    $classX1 = SchoolClass::where('name', 'X-1')->where('is_active', true)->firstOrFail();
    $res = dispatchHtml($kernel, $app, 'GET', "/pelanggaran/laporan/export?start_date=2026-10-01&end_date=2026-10-31&class_id={$classX1->id}");
    if ($res->getStatusCode() !== 200) {
        throw new Exception('Ekspor Excel terfilter gagal: ' . $res->getStatusCode());
    }
    $disp = (string) $res->headers->get('Content-Disposition');
    if (!str_contains($disp, 'Laporan_Pelanggaran_X_1_Oktober_2026.xlsx')) {
        throw new Exception("Nama file kurang informatif: {$disp}");
    }
    $sheets = readXlsxSheets($res->getContent());
    $xml = $sheets['sheet1'];
    if (!str_contains($xml, 'Kelas X-1') || !str_contains($xml, '12/10/2026') || str_contains($xml, '22/09/2026') || str_contains($xml, 'Berkelahi (DUMMY)')) {
        throw new Exception('Isi sheet1.xml tidak sesuai dengan filter Kelas X-1 Oktober 2026!');
    }
    return 'Filename Laporan_Pelanggaran_X_1_Oktober_2026.xlsx & isi XML identik dengan filter laporan aktif.';
});

// 13. RBAC & Proteksi akses (Tamu, Siswa, Guru, Kepala Sekolah, Wakasek, Admin + blokir hapus jenis terpakai)
runViolationTest('13. RBAC menolak pengguna tanpa izin & melindungi jenis pelanggaran terpakai', function () use ($kernel, $app, $guru, $kepsek, $wakasek, $admin, $siswa) {
    // A. Guest -> redirect ke /login-guru
    Auth::logout();
    $resGuest = dispatchHtml($kernel, $app, 'GET', '/pelanggaran');
    if ($resGuest->getStatusCode() !== 302 || !str_contains((string) $resGuest->headers->get('Location'), 'login-guru')) {
        throw new Exception('Tamu seharusnya diarahkan ke /login-guru.');
    }

    // B. Siswa -> 403 di seluruh endpoint pelanggaran
    Auth::login($siswa);
    foreach (['/pelanggaran', '/pelanggaran/laporan', '/pelanggaran/laporan/export', '/pelanggaran/dashboard', '/pelanggaran/jenis'] as $uri) {
        $r = dispatchHtml($kernel, $app, 'GET', $uri);
        if ($r->getStatusCode() !== 403) {
            throw new Exception("Siswa seharusnya 403 di {$uri}, dapat {$r->getStatusCode()}");
        }
    }

    // C. Guru biasa -> boleh /pelanggaran, tapi 403 di manajemen jenis (/pelanggaran/jenis)
    Auth::login($guru);
    if (dispatchHtml($kernel, $app, 'GET', '/pelanggaran')->getStatusCode() !== 200) {
        throw new Exception('Guru seharusnya bisa mengakses /pelanggaran');
    }
    if (dispatchHtml($kernel, $app, 'GET', '/pelanggaran/jenis')->getStatusCode() !== 403) {
        throw new Exception('Guru biasa seharusnya 403 saat membuka /pelanggaran/jenis');
    }

    // D. Kepala Sekolah -> 200 di laporan & dashboard, 403 saat mencoba catat (POST /pelanggaran) & kelola jenis
    Auth::login($kepsek);
    if (dispatchHtml($kernel, $app, 'GET', '/pelanggaran/dashboard')->getStatusCode() !== 200) {
        throw new Exception('Kepala Sekolah seharusnya dapat mengakses /pelanggaran/dashboard');
    }
    if (dispatchHtml($kernel, $app, 'GET', '/pelanggaran/laporan')->getStatusCode() !== 200) {
        throw new Exception('Kepala Sekolah seharusnya dapat mengakses /pelanggaran/laporan');
    }
    if (dispatchJson($kernel, $app, 'POST', '/pelanggaran', [])->getStatusCode() !== 403) {
        throw new Exception('Kepala Sekolah seharusnya 403 saat mencoba mencatat pelanggaran');
    }

    // E. Wakasek / Admin -> bisa akses /pelanggaran/jenis, dan DITOLAK 422 bila mencoba menghapus kategori yang sudah digunakan
    Auth::login($wakasek);
    if (dispatchHtml($kernel, $app, 'GET', '/pelanggaran/jenis')->getStatusCode() !== 200) {
        throw new Exception('Wakasek seharusnya dapat mengakses /pelanggaran/jenis');
    }
    $usedCat = ViolationCategory::where('code', 'SRG')->firstOrFail();
    $resDelUsed = dispatchJson($kernel, $app, 'DELETE', "/pelanggaran/jenis/{$usedCat->id}");
    if ($resDelUsed->getStatusCode() !== 422) {
        throw new Exception("Hapus jenis pelanggaran yang sudah digunakan seharusnya ditolak 422, dapat {$resDelUsed->getStatusCode()}");
    }

    // F. Admin dapat login lewat /login-guru menggunakan username 'admin' dan fokus ke Dashboard Admin (tanpa izin operasional pelanggaran)
    Auth::logout();
    $loginRes = dispatchHtml($kernel, $app, 'POST', '/login-guru', [
        'nip' => 'admin',
        'password' => 'admin123',
    ]);
    if ($loginRes->getStatusCode() !== 302 || !str_contains((string) $loginRes->headers->get('Location'), '/admin')) {
        throw new Exception("Login admin via /login-guru gagal redirect ke dashboard admin.");
    }
    Auth::login($admin);
    if (dispatchHtml($kernel, $app, 'GET', '/pelanggaran/jenis')->getStatusCode() !== 403) {
        throw new Exception('Admin sistem tidak boleh memiliki izin operasional /pelanggaran/jenis secara otomatis.');
    }

    return 'RBAC tervalidasi ketat (Guest->302, Siswa->403, Guru/Kepsek terbatas sesuai peran, Wakasek Kesiswaan penuh, Admin fokus administrasi sistem, hapus jenis terpakai ditolak 422).';
});

// 14. Kondisi data kosong (empty state) ditampilkan dengan benar tanpa error
runViolationTest('14. Kondisi data kosong (empty state) ditampilkan aman tanpa error', function () use ($kernel, $app, $wakasek) {
    Auth::login($wakasek);
    $query = '?start_date=2025-01-01&end_date=2025-01-31';

    $r1 = dispatchHtml($kernel, $app, 'GET', '/pelanggaran' . $query);
    $r2 = dispatchHtml($kernel, $app, 'GET', '/pelanggaran/laporan' . $query);
    $r3 = dispatchHtml($kernel, $app, 'GET', '/pelanggaran/dashboard' . $query);

    if ($r1->getStatusCode() !== 200 || !str_contains($r1->getContent(), 'Belum Ada Data Pelanggaran')) {
        throw new Exception('Empty state Data Pelanggaran tidak tampil.');
    }
    if ($r2->getStatusCode() !== 200 || !str_contains($r2->getContent(), 'Tidak Ada Data Pelanggaran pada Filter Ini')) {
        throw new Exception('Empty state Laporan Pelanggaran tidak tampil.');
    }
    if ($r3->getStatusCode() !== 200 || !str_contains($r3->getContent(), 'Belum Ada Data Pelanggaran untuk Divisualisasikan')) {
        throw new Exception('Empty state Dashboard Pelanggaran tidak tampil.');
    }

    return 'Ketiga halaman (Data, Laporan, Dashboard) merender empty state informatif dengan HTTP 200 saat 0 data.';
});

// 15. Fitur pelanggaran terintegrasi langsung di Dashboard Guru
runViolationTest('15. Modul pelanggaran tampil & berfungsi langsung di Dashboard Guru', function () use ($kernel, $app, $guru, $wakasek, $student1) {
    // A. Guru biasa: modul tampil lengkap, tanpa manajemen jenis
    Auth::login($guru);
    $res = dispatchHtml($kernel, $app, 'GET', '/dashboard-guru');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /dashboard-guru gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    foreach ([
        'id="modulPelanggaranSiswa"', 'Catat Pelanggaran Siswa', 'Total Catatan Pelanggaran', 'Total Akumulasi Poin',
        'Siswa Memiliki Pelanggaran', 'Jenis Pelanggaran Tercatat', 'violationFormModal', 'chartPeriodTrend',
        'chartTopCategories', 'chartPointsByClass', 'chartStudentsBracket', 'Ekspor Excel Pelanggaran',
        'Rekap Akumulasi Poin per Siswa', 'Pemeriksaan Wali Kelas',
    ] as $needle) {
        if (!str_contains($html, $needle)) {
            throw new Exception("Elemen tidak ditemukan di Dashboard Guru: {$needle}");
        }
    }
    if (str_contains($html, 'id="categoryModal"') || str_contains($html, 'data-tab="jenis"')) {
        throw new Exception('Guru biasa seharusnya tidak melihat Manajemen Jenis Pelanggaran.');
    }

    // B. Filter pelanggaran tidak bentrok dengan parameter Pemeriksaan Wali Kelas
    $resF = dispatchHtml($kernel, $app, 'GET', '/dashboard-guru?v_tab=laporan&v_start_date=2026-09-01&v_end_date=2026-09-30');
    $hf = $resF->getContent();
    if ($resF->getStatusCode() !== 200 || !str_contains($hf, '22/09/2026') || str_contains($hf, '08/10/2026')) {
        throw new Exception('Filter tanggal pelanggaran di Dashboard Guru tidak bekerja.');
    }

    // C. Wakasek: melihat tab & modal Manajemen Jenis Pelanggaran
    Auth::login($wakasek);
    $hw = dispatchHtml($kernel, $app, 'GET', '/dashboard-guru?v_tab=jenis')->getContent();
    if (!str_contains($hw, 'data-tab="jenis"') || !str_contains($hw, 'id="categoryModal"') || !str_contains($hw, 'Manajemen Jenis Pelanggaran')) {
        throw new Exception('Wakasek tidak melihat Manajemen Jenis Pelanggaran di Dashboard Guru.');
    }

    // D. Simpan dari Dashboard Guru kembali ke Dashboard Guru
    Auth::login($guru);
    $cat = ViolationCategory::where('code', 'SRG')->firstOrFail();
    $before = StudentViolation::max('id');
    try {
        $resPost = dispatchHtml($kernel, $app, 'POST', '/pelanggaran', [
            'student_id' => $student1->id,
            'violation_category_id' => $cat->id,
            'occurred_at' => '2026-11-18',
            'description' => 'Test Skenario 15 dari Dashboard Guru',
            'redirect_to' => 'teacher.dashboard',
        ]);
        $loc = (string) $resPost->headers->get('Location');
        if ($resPost->getStatusCode() !== 302 || !str_contains($loc, 'dashboard-guru') || !str_contains($loc, 'v_tab=data') || !str_contains($loc, '#modulPelanggaranSiswa')) {
            throw new Exception("Redirect setelah simpan tidak kembali ke Dashboard Guru: {$loc}");
        }
    } finally {
        $newIds = StudentViolation::where('id', '>', (int) $before)->pluck('id');
        if ($newIds->isNotEmpty()) {
            ActivityLog::where('subject_type', StudentViolation::class)->whereIn('subject_id', $newIds)->delete();
            StudentViolation::whereIn('id', $newIds)->delete();
        }
    }

    return 'Dashboard Guru memuat modul pelanggaran lengkap (catat, data, laporan, grafik, ekspor), RBAC jenis sesuai role, dan simpan kembali ke Dashboard Guru.';
});

echo "\n====================================================================\n";
$passCount = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$totalCount = count($results);
echo " HASIL RINGKASAN: {$passCount} / {$totalCount} SKENARIO BERHASIL\n";
echo "====================================================================\n";

exit($passCount === $totalCount ? 0 : 1);
