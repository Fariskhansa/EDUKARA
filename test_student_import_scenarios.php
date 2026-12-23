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
use App\Models\ClassEnrollment;
use App\Models\ClassOfficer;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

echo "====================================================================\n";
echo " PENGUJIAN IMPORT EXCEL SISWA PER KELAS & HAK AKSES PJ KELAS — EDUKARA\n";
echo "====================================================================\n\n";

$results = [];

function runImportTest(string $name, callable $callback): void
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

function sendImportReq($kernel, $app, string $method, string $uri, array $data = [], array $files = [], bool $json = false)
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

$admin = User::where('username', 'admin')->firstOrFail();
$activeYear = AcademicYear::where('is_active', true)->firstOrFail();

$tempClass = SchoolClass::create([
    'academic_year_id' => $activeYear->id,
    'name' => 'X-IMPORT-TEST',
    'grade_level' => 10,
    'program' => 'Umum',
    'is_active' => true,
]);

$createdNisList = ['8800101', '8800102', '8800103', '8800104', '8800105'];
$createdGuardianNames = ['Bapak Hendra Uji', 'Ibu Rina Uji', 'Bapak Darma Uji'];
$tmpFiles = [];

try {
    // 1. Admin dapat mengunduh template Excel (.xlsx) resmi
    runImportTest('1. Admin mengunduh template Excel import siswa (.xlsx valid)', function () use ($kernel, $app, $admin, $tempClass) {
        Auth::login($admin);
        $res = sendImportReq($kernel, $app, 'GET', '/admin/siswa/template-excel?class_id=' . $tempClass->id);
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Download template gagal, HTTP ' . $res->getStatusCode());
        }
        $bin = $res->getContent();
        if (!str_starts_with($bin, "PK\x03\x04")) {
            throw new Exception('File template bukan .xlsx valid.');
        }
        return 'Template Excel .xlsx valid terunduh (' . strlen($bin) . ' bytes).';
    });

    // 2. Admin import file .xlsx (termasuk tanggal lahir & tempat lahir)
    runImportTest('2. Admin import file .xlsx per kelas membuat siswa + akun NIS + penempatan kelas', function () use ($kernel, $app, $admin, $tempClass, &$tmpFiles) {
        Auth::login($admin);

        // Buat file .xlsx dari template lalu ubah baris contoh menjadi data siswa uji
        $svc = new StudentExcelImportService();
        $tplBin = $svc->generateTemplateXlsx($tempClass);
        $xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_import_admin_' . uniqid() . '.xlsx';
        file_put_contents($xlsxPath, $tplBin);
        $tmpFiles[] = $xlsxPath;

        $zip = new ZipArchive();
        $zip->open($xlsxPath);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheetXml = str_replace(
            ['2627001', 'Ahmad Fauzi', '2010-05-14', '0101234567', '2627002', 'Siti Nurhaliza', '2010-08-21', '0107654321'],
            ['8800101', 'Budi Santoso Uji', '2010-03-15', '0108800101', '8800102', 'Dewi Lestari Uji', '21/07/2010', '0108800102'],
            $sheetXml
        );
        $sheetXml = str_replace(
            ['Bapak Hendra Fauzi', '081234567890', 'Ibu Rina Kartika', '081298765432'],
            ['Bapak Hendra Uji', '081200001111', 'Ibu Rina Uji', '081200002222'],
            $sheetXml
        );
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $file = new UploadedFile($xlsxPath, 'siswa_x1.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $res = sendImportReq($kernel, $app, 'POST', '/admin/siswa/import-excel', [
            'class_id' => $tempClass->id,
        ], ['excel_file' => $file], true);

        if ($res->getStatusCode() !== 200) {
            throw new Exception('Import gagal: ' . $res->getContent());
        }
        $json = json_decode($res->getContent(), true);
        if (($json['summary']['created'] ?? 0) !== 2) {
            throw new Exception('Seharusnya 2 siswa baru dibuat, hasil: ' . $res->getContent());
        }
        if (($json['summary']['guardians_linked'] ?? 0) !== 2) {
            throw new Exception('Seharusnya 2 orang tua otomatis terhubung, hasil: ' . $res->getContent());
        }

        $s1 = Student::with(['user', 'guardians.user'])->where('nis', '8800101')->firstOrFail();
        $s2 = Student::with(['user', 'guardians.user'])->where('nis', '8800102')->firstOrFail();

        if ($s1->birth_place !== 'Sumedang' || $s1->birth_date?->format('Y-m-d') !== '2010-03-15') {
            throw new Exception('Tempat/Tanggal lahir siswa 1 tidak sesuai.');
        }
        if ($s2->gender !== 'P' || $s2->birth_date?->format('Y-m-d') !== '2010-07-21') {
            throw new Exception('Gender/Tanggal lahir (DD/MM/YYYY) siswa 2 tidak sesuai.');
        }
        if ($s1->currentClass()?->id !== $tempClass->id || $s1->user?->password !== null) {
            throw new Exception('Penempatan kelas atau akun login NIS tanpa password tidak sesuai.');
        }
        $g1 = $s1->guardians->first();
        if (!$g1 || $g1->full_name !== 'Bapak Hendra Uji' || $g1->phone !== '081200001111' || !$g1->user?->hasRole('orang_tua')) {
            throw new Exception('Orang tua siswa 1 gagal tersimpan/terhubung ke Manajemen Orang Tua.');
        }

        return '2 siswa baru (8800101 & 8800102) tersimpan + 2 akun Orang Tua otomatis masuk Manajemen Orang Tua & terhubung.';
    });

    // 3. Import ulang NIS yang sudah terdaftar -> update tanpa duplikat
    runImportTest('3. Import ulang NIS yang sudah ada memperbarui data tanpa duplikat', function () use ($kernel, $app, $admin, $tempClass, &$tmpFiles) {
        Auth::login($admin);
        $csvPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_upsert_' . uniqid() . '.csv';
        file_put_contents($csvPath, "NIS;Nama Lengkap;Tempat, Tanggal Lahir;Jenis Kelamin;Kelas\n8800101;Budi Santoso Diperbarui;Bandung, 15 Maret 2010;L;X-IMPORT-TEST\n");
        $tmpFiles[] = $csvPath;

        $file = new UploadedFile($csvPath, 'update_siswa.csv', 'text/csv', null, true);
        $res = sendImportReq($kernel, $app, 'POST', '/admin/siswa/import-excel', [
            'class_id' => $tempClass->id,
        ], ['excel_file' => $file], true);

        if ($res->getStatusCode() !== 200) {
            throw new Exception('Re-import gagal: ' . $res->getContent());
        }
        $json = json_decode($res->getContent(), true);
        if (($json['summary']['created'] ?? -1) !== 0 || ($json['summary']['updated'] ?? -1) !== 1) {
            throw new Exception('Seharusnya created=0, updated=1. Hasil: ' . $res->getContent());
        }
        $count = Student::where('nis', '8800101')->count();
        $st = Student::where('nis', '8800101')->firstOrFail();
        if ($count !== 1 || $st->full_name !== 'Budi Santoso Diperbarui' || $st->birth_place !== 'Bandung') {
            throw new Exception('Data siswa tidak terupdate atau terjadi duplikasi.');
        }
        return 'NIS 8800101 diperbarui (Nama & Tempat Lahir = Bandung, 15 Mar 2010) dengan 0 duplikat.';
    });

    // 4. Siswa biasa (bukan PJ Kelas) ditolak 403 saat mencoba import; Admin menetapkan PJ Kelas -> akses terbuka
    runImportTest('4. Hak akses PJ Kelas: siswa biasa ditolak 403, PJ Kelas dapat import ke kelasnya sendiri', function () use ($kernel, $app, $admin, $tempClass, &$tmpFiles) {
        $stPj = Student::with('user')->where('nis', '8800101')->firstOrFail();
        $stRegular = Student::with('user')->where('nis', '8800102')->firstOrFail();

        // Sebelum ditugaskan: siswa biasa ditolak 403
        Auth::login($stRegular->user);
        $rDenied = sendImportReq($kernel, $app, 'GET', '/siswa/import-template');
        if ($rDenied->getStatusCode() !== 403) {
            throw new Exception('Siswa biasa seharusnya 403 di /siswa/import-template, dapat ' . $rDenied->getStatusCode());
        }

        // Admin menetapkan stPj sebagai PJ Kelas
        Auth::login($admin);
        $rAssign = sendImportReq($kernel, $app, 'POST', '/admin/penugasan/pj-kelas', [
            'class_id' => $tempClass->id,
            'student_id' => $stPj->id,
        ], [], true);
        if ($rAssign->getStatusCode() !== 200) {
            throw new Exception('Penetapan PJ Kelas gagal: ' . $rAssign->getContent());
        }

        // PJ Siswa login -> melihat kartu Import Excel di Dashboard PJ Siswa & memiliki role pj_siswa
        $stPj->load('user.roles');
        if (!$stPj->user->hasRole('pj_siswa')) {
            throw new Exception('Penetapan PJ Siswa tidak memasang role RBAC pj_siswa.');
        }

        Auth::login($stPj->user);
        $dashHtml = sendImportReq($kernel, $app, 'GET', '/dashboard-pj-siswa')->getContent();
        if (!str_contains($dashHtml, 'cardImportPjKelas') || !str_contains($dashHtml, 'PJ Siswa')) {
            throw new Exception('Dashboard PJ Siswa tidak menampilkan kartu Import Excel PJ Siswa.');
        }

        $rTpl = sendImportReq($kernel, $app, 'GET', '/siswa/import-template');
        if ($rTpl->getStatusCode() !== 200 || !str_starts_with($rTpl->getContent(), "PK\x03\x04")) {
            throw new Exception('PJ Kelas gagal mengunduh template Excel kelasnya.');
        }

        $csvPj = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_pj_' . uniqid() . '.csv';
        file_put_contents($csvPj, "NIS,Nama Siswa,Tempat Lahir,Tanggal Lahir,JK,Nama Orang Tua / Wali,No. HP Orang Tua\n8800103,Raka Pratama PJ,Sumedang,12 Agustus 2010,L,Bapak Hendra Uji,081200001111\n8800104,Nadia Putri PJ,Garut,2010-11-05,Perempuan,Ibu Rina Uji,081200002222\n");
        $tmpFiles[] = $csvPj;

        $file = new UploadedFile($csvPj, 'daftar_kelas.csv', 'text/csv', null, true);
        $rImp = sendImportReq($kernel, $app, 'POST', '/siswa/import-siswa', [], ['excel_file' => $file], true);
        if ($rImp->getStatusCode() !== 200) {
            throw new Exception('Import oleh PJ Kelas gagal: ' . $rImp->getContent());
        }
        $s3 = Student::with('guardians')->where('nis', '8800103')->firstOrFail();
        $s4 = Student::with('guardians')->where('nis', '8800104')->firstOrFail();
        if ($s3->birth_date?->format('Y-m-d') !== '2010-08-12' || $s4->gender !== 'P' || $s3->currentClass()?->id !== $tempClass->id) {
            throw new Exception('Hasil import PJ Kelas tidak akurat.');
        }
        // Verifikasi deduplikasi Orang Tua (kakak-adik dengan nama & HP sama = 1 akun Guardian)
        $hendraCount = Guardian::where('full_name', 'Bapak Hendra Uji')->count();
        if ($hendraCount !== 1 || !$s3->guardians->pluck('full_name')->contains('Bapak Hendra Uji')) {
            throw new Exception("Seharusnya Bapak Hendra Uji hanya 1 akun (M:N), ditemukan: {$hendraCount}");
        }

        return 'Siswa biasa ditolak 403; PJ Kelas berhasil import 2 teman sekelas & kakak-adik tergabung ke 1 akun Orang Tua (0 duplikat).';
    });

    // 5. Siswa hasil import langsung bisa login pakai NIS & cabut PJ Kelas langsung memblokir akses
    runImportTest('5. Siswa hasil import langsung bisa login NIS & cabut PJ Kelas langsung memblokir akses', function () use ($kernel, $app, $admin, $tempClass) {
        // Test login NIS siswa hasil import (8800103)
        Auth::logout();
        $rLogin = sendImportReq($kernel, $app, 'POST', '/login-siswa', ['nis' => '8800103']);
        if ($rLogin->getStatusCode() !== 302 || !str_contains((string) $rLogin->headers->get('Location'), 'dashboard-siswa')) {
            throw new Exception('Siswa hasil import (8800103) gagal login menggunakan NIS.');
        }

        // Admin mencabut PJ Kelas
        Auth::login($admin);
        $rRevoke = sendImportReq($kernel, $app, 'DELETE', '/admin/penugasan/pj-kelas/' . $tempClass->id, [], [], true);
        if ($rRevoke->getStatusCode() !== 200) {
            throw new Exception('Pencabutan PJ Kelas gagal.');
        }

        // Eks PJ Kelas kini ditolak 403 & role pj_siswa dicabut
        $exPj = Student::with('user.roles')->where('nis', '8800101')->firstOrFail();
        if ($exPj->user->hasRole('pj_siswa')) {
            throw new Exception('Role pj_siswa seharusnya dicabut setelah penugasan PJ Siswa dicabut.');
        }
        Auth::login($exPj->user);
        $rAfter = sendImportReq($kernel, $app, 'GET', '/siswa/import-template');
        if ($rAfter->getStatusCode() !== 403) {
            throw new Exception('Eks PJ Kelas seharusnya ditolak 403 setelah penugasan dicabut.');
        }

        return 'Siswa 8800103 hasil import langsung bisa login via NIS; pencabutan PJ Kelas langsung memblokir akses ke 403.';
    });

    // 6. Tambah siswa manual dengan Nama Orang Tua langsung masuk Manajemen Orang Tua & Portal Orang Tua langsung aktif
    runImportTest('6. Input manual & import Excel otomatis mengaktifkan Portal Orang Tua (/login-orang-tua)', function () use ($kernel, $app, $admin, $tempClass) {
        Auth::login($admin);
        $rCreate = sendImportReq($kernel, $app, 'POST', '/admin/siswa', [
            'nis' => '8800105',
            'full_name' => 'Fajar Manual Uji',
            'gender' => 'L',
            'birth_place' => 'Sumedang',
            'birth_date' => '2010-09-10',
            'class_id' => $tempClass->id,
            'guardian_name' => 'Bapak Darma Uji',
            'guardian_phone' => '081355556666',
            'guardian_relationship' => 'ayah',
        ], [], true);

        if ($rCreate->getStatusCode() !== 201) {
            throw new Exception('Tambah siswa manual gagal: ' . $rCreate->getContent());
        }

        $s5 = Student::with('guardians.user')->where('nis', '8800105')->firstOrFail();
        $g5 = $s5->guardians->first();
        if (!$g5 || $g5->full_name !== 'Bapak Darma Uji' || $g5->pivot->relationship !== 'ayah' || !$s5->hasActiveGuardian()) {
            throw new Exception('Orang tua dari input manual siswa tidak terhubung dengan benar.');
        }

        // Pastikan nama orang tua tampil di halaman Manajemen Orang Tua
        $ortuHtml = sendImportReq($kernel, $app, 'GET', '/admin/orang-tua')->getContent();
        if (!str_contains($ortuHtml, 'Bapak Darma Uji') || !str_contains($ortuHtml, 'Fajar Manual Uji')) {
            throw new Exception('Data Bapak Darma Uji belum tampil terhubung di /admin/orang-tua.');
        }

        // Pastikan NIS 8800105 & 8800101 langsung bisa login ke Portal Orang Tua
        Auth::logout();
        foreach (['8800105', '8800101'] as $nisToCheck) {
            RateLimiter::clear('parent-login:127.0.0.1');
            $rParentLogin = sendImportReq($kernel, $app, 'POST', '/login-orang-tua', ['nis' => $nisToCheck]);
            if ($rParentLogin->getStatusCode() !== 302 || !str_contains((string) $rParentLogin->headers->get('Location'), 'dashboard-orang-tua')) {
                throw new Exception("Login Portal Orang Tua gagal untuk NIS {$nisToCheck}.");
            }
            $rParentLogout = sendImportReq($kernel, $app, 'POST', '/logout-orang-tua');
            if ($rParentLogout->getStatusCode() !== 302) {
                throw new Exception("Logout Portal Orang Tua gagal untuk NIS {$nisToCheck}.");
            }
        }

        return 'Input manual & import Excel otomatis masuk ke Manajemen Orang Tua & langsung dapat login ke Portal Orang Tua.';
    });
} finally {
    // Bersihkan seluruh data uji agar database tetap dalam kondisi semula
    $students = Student::withTrashed()->whereIn('nis', $createdNisList)->get();
    $userIds = $students->pluck('user_id')->filter()->all();
    $studentIds = $students->pluck('id')->all();

    if (!empty($studentIds)) {
        ClassOfficer::whereIn('student_id', $studentIds)->delete();
        ClassEnrollment::whereIn('student_id', $studentIds)->delete();
        \Illuminate\Support\Facades\DB::table('guardian_student')->whereIn('student_id', $studentIds)->delete();
        Student::withTrashed()->whereIn('id', $studentIds)->forceDelete();
    }

    $guardians = Guardian::whereIn('full_name', $createdGuardianNames)->get();
    $guardianUserIds = $guardians->pluck('user_id')->filter()->all();
    $guardianIds = $guardians->pluck('id')->all();
    if (!empty($guardianIds)) {
        \Illuminate\Support\Facades\DB::table('guardian_student')->whereIn('guardian_id', $guardianIds)->delete();
        Guardian::whereIn('id', $guardianIds)->delete();
    }

    $allUserIds = array_unique(array_merge($userIds, $guardianUserIds));
    if (!empty($allUserIds)) {
        \Illuminate\Support\Facades\DB::table('role_user')->whereIn('user_id', $allUserIds)->delete();
        User::withTrashed()->whereIn('id', $allUserIds)->forceDelete();
    }
    ClassOfficer::where('class_id', $tempClass->id)->delete();
    $tempClass->delete();
    RateLimiter::clear('parent-login:127.0.0.1');

    foreach ($tmpFiles as $tf) {
        if (is_file($tf)) {
            @unlink($tf);
        }
    }
}

echo "\n====================================================================\n";
$passCount = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$totalCount = count($results);
echo " HASIL RINGKASAN IMPORT EXCEL & PJ KELAS: {$passCount} / {$totalCount} SKENARIO BERHASIL\n";
echo "====================================================================\n";

exit($passCount === $totalCount ? 0 : 1);
