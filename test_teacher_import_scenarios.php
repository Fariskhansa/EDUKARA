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

use App\Models\ActivityLog;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

echo "====================================================================\n";
echo " PENGUJIAN IMPORT EXCEL DAFTAR GURU — EDUKARA\n";
echo "====================================================================\n\n";

$results = [];

function runTeacherImportTest(string $name, callable $callback): void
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

function sendTeacherImportReq($kernel, $app, string $method, string $uri, array $data = [], array $files = [], bool $json = false)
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
$testNip1 = '198901012020121901';
$testNip2 = '198505052019032902';
$testNips = [$testNip1, $testNip2];
$testEmails = ['budi.uji.edukara@example.test', 'siti.uji.edukara@example.test'];
$tmpFiles = [];
$beforeLogId = (int) (ActivityLog::max('id') ?? 0);

try {
    // 1. Admin mengunduh template Excel (.xlsx) daftar guru
    runTeacherImportTest('1. Admin mengunduh template Excel import guru (.xlsx valid)', function () use ($kernel, $app, $admin) {
        Auth::login($admin);
        $res = sendTeacherImportReq($kernel, $app, 'GET', '/admin/guru/template-excel');
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Download template gagal, HTTP ' . $res->getStatusCode());
        }
        $bin = $res->getContent();
        if (!str_starts_with($bin, "PK\x03\x04")) {
            throw new Exception('File template bukan .xlsx valid (magic bytes ZIP tidak cocok).');
        }

        $tmpTpl = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tpl_check_guru_' . uniqid() . '.xlsx';
        file_put_contents($tmpTpl, $bin);
        $zip = new ZipArchive();
        if ($zip->open($tmpTpl) !== true) {
            @unlink($tmpTpl);
            throw new Exception('Template .xlsx tidak dapat dibuka sebagai ZipArchive.');
        }
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmpTpl);

        if (!str_contains($sheetXml, 'NIP') || !str_contains($sheetXml, 'Nama Lengkap &amp; Gelar')) {
            throw new Exception('Header kolom NIP / Nama Lengkap & Gelar tidak ditemukan di template.');
        }

        return 'Template Excel .xlsx valid terunduh (' . strlen($bin) . ' bytes) dan berisi header NIP & Nama Lengkap & Gelar.';
    });

    // 2. Import file .xlsx berisi 2 guru baru (NIP 18 digit, Guru & Wakasek Kesiswaan)
    runTeacherImportTest('2. Admin import file .xlsx daftar guru (18-digit NIP, Guru & Wakasek Kesiswaan)', function () use ($kernel, $app, $admin, $testNip1, $testNip2, $testEmails, &$tmpFiles) {
        Auth::login($admin);

        $svc = new TeacherExcelImportService();
        $tplBin = $svc->generateTemplateXlsx();
        $xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_import_guru_' . uniqid() . '.xlsx';
        file_put_contents($xlsxPath, $tplBin);
        $tmpFiles[] = $xlsxPath;

        $zip = new ZipArchive();
        $zip->open($xlsxPath);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheetXml = str_replace(
            [
                '198501012010011001',
                'Drs. Budi Santoso, M.Pd.',
                'budi.santoso@sman-situraja.sch.id',
                '081234567801',
                '198203152009021002',
                'Dra. Siti Rahmawati, M.M.',
                'siti.rahmawati@sman-situraja.sch.id',
                '081234567802',
            ],
            [
                $testNip1,
                'Drs. Budi Uji, M.Pd.',
                $testEmails[0],
                '081200009901',
                $testNip2,
                'Dra. Siti Uji, M.M.',
                $testEmails[1],
                '081200009902',
            ],
            $sheetXml
        );
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $upload = new UploadedFile(
            $xlsxPath,
            'daftar_guru_uji.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $res = sendTeacherImportReq($kernel, $app, 'POST', '/admin/guru/import-excel', [], ['excel_file' => $upload], true);
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Import .xlsx gagal, HTTP ' . $res->getStatusCode() . ': ' . $res->getContent());
        }

        $json = json_decode($res->getContent(), true);
        if (($json['summary']['created'] ?? 0) !== 2) {
            throw new Exception('Harapan created=2, aktual: ' . json_encode($json));
        }

        $t1 = Teacher::with('user.roles')->where('nip', $testNip1)->first();
        $t2 = Teacher::with('user.roles')->where('nip', $testNip2)->first();
        if (!$t1 || !$t2 || !$t1->user || !$t2->user) {
            throw new Exception('Data Teacher atau User hasil import tidak ditemukan di database.');
        }

        if ($t1->nip !== $testNip1 || $t2->nip !== $testNip2) {
            throw new Exception('NIP 18 digit tidak tersimpan utuh.');
        }

        if (!$t1->user->hasRole('guru')) {
            throw new Exception('Guru 1 tidak memiliki role guru.');
        }
        if (!$t2->user->hasRole('guru') || !$t2->user->hasRole('wakasek_kesiswaan')) {
            throw new Exception('Guru 2 tidak memiliki role guru + wakasek_kesiswaan.');
        }
        if (!$t2->user->hasPermission('violation.manage_categories')) {
            throw new Exception('Wakasek Kesiswaan hasil import tidak memiliki permission violation.manage_categories.');
        }

        return "2 guru baru berhasil dibuat (NIP 18 digit utuh), role 'guru' & 'wakasek_kesiswaan' (violation.manage_categories) terpasang.";
    });

    // 3. Re-import via CSV (pemisah titik koma) memperbarui data lama tanpa duplikat + 1 baris invalid
    runTeacherImportTest('3. Re-import CSV (;) memperbarui guru eksisting tanpa duplikat + 1 warning baris invalid', function () use ($kernel, $app, $admin, $testNip1, $testEmails, &$tmpFiles) {
        Auth::login($admin);

        $csvPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_reimport_guru_' . uniqid() . '.csv';
        $csvContent = "\xEF\xBB\xBF"
            . "NIP;Nama Lengkap & Gelar;Email;No. HP;Jabatan / Role;Password Awal\n"
            . "{$testNip1};Drs. Budi Uji Revisi, M.Pd.;{$testEmails[0]};081299998888;Guru;\n"
            . ";Guru Tanpa NIP;tanpa@example.test;081200000000;Guru;\n";
        file_put_contents($csvPath, $csvContent);
        $tmpFiles[] = $csvPath;

        $upload = new UploadedFile($csvPath, 'update_guru.csv', 'text/csv', null, true);
        $res = sendTeacherImportReq($kernel, $app, 'POST', '/admin/guru/import-excel', [], ['excel_file' => $upload], true);
        if ($res->getStatusCode() !== 200) {
            throw new Exception('Re-import CSV gagal, HTTP ' . $res->getStatusCode() . ': ' . $res->getContent());
        }

        $json = json_decode($res->getContent(), true);
        $summary = $json['summary'] ?? [];
        if (($summary['created'] ?? -1) !== 0 || ($summary['updated'] ?? -1) !== 1 || ($summary['failed'] ?? -1) !== 1) {
            throw new Exception('Ringkasan tidak sesuai (harapan created=0, updated=1, failed=1): ' . json_encode($summary));
        }

        $count = Teacher::where('nip', $testNip1)->count();
        if ($count !== 1) {
            throw new Exception('Terjadi duplikat NIP! Jumlah baris: ' . $count);
        }

        $t1 = Teacher::with('user')->where('nip', $testNip1)->firstOrFail();
        if ($t1->full_name !== 'Drs. Budi Uji Revisi, M.Pd.' || $t1->phone !== '081299998888') {
            throw new Exception('Data guru eksisting gagal diperbarui.');
        }

        return 'Upsert CSV berhasil: 1 guru diperbarui (0 duplikat), 1 baris tanpa NIP dilewati dengan catatan warning.';
    });

    // 4. Guru hasil import langsung dapat login di /login-guru dengan NIP + password default situraja123
    runTeacherImportTest('4. Guru hasil import langsung login di /login-guru (NIP + situraja123)', function () use ($kernel, $app, $testNip1) {
        Auth::logout();
        $app['session']->driver()->invalidate();
        $app['session']->driver()->regenerateToken();
        RateLimiter::clear('teacher-login:127.0.0.1');

        $loginRes = sendTeacherImportReq($kernel, $app, 'POST', '/login-guru', [
            'nip' => $testNip1,
            'password' => 'situraja123',
        ]);

        $status = $loginRes->getStatusCode();
        $location = (string) $loginRes->headers->get('Location', '');
        if ($status !== 302 || !str_contains($location, '/dashboard-guru')) {
            throw new Exception("Login guru gagal! HTTP {$status}, Location: {$location}");
        }

        $dashRes = sendTeacherImportReq($kernel, $app, 'GET', '/dashboard-guru');
        if ($dashRes->getStatusCode() !== 200) {
            throw new Exception('Akses /dashboard-guru gagal setelah login, HTTP ' . $dashRes->getStatusCode());
        }

        Auth::logout();
        return "Login NIP {$testNip1} berhasil -> redirect ke /dashboard-guru (HTTP 200).";
    });
} finally {
    // 5. Bersihkan seluruh data uji agar DB tetap dalam kondisi demo bersih
    $testTeachers = Teacher::with(['user' => fn ($q) => $q->withTrashed()])->whereIn('nip', $testNips)->get();
    foreach ($testTeachers as $t) {
        $u = $t->user;
        $t->forceDelete();
        if ($u && $u->id !== $admin->id) {
            $u->roles()->detach();
            $u->forceDelete();
        }
    }

    $orphanUsers = User::withTrashed()->whereIn('email', $testEmails)->where('id', '!=', $admin->id)->get();
    foreach ($orphanUsers as $u) {
        $u->roles()->detach();
        $u->forceDelete();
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
echo " HASIL AKHIR: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
