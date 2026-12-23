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
use App\Models\Role;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

echo "====================================================================\n";
echo " PENGUJIAN FITUR PROFIL GURU (NAMA, FOTO, EMAIL, HP, PASSWORD)\n";
echo "====================================================================\n\n";

$results = [];

function runProfTest(string $name, callable $callback): void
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

function sendProfReq($kernel, $app, string $method, string $uri, array $data = [], array $files = [], bool $json = false)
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

$guruRoleId = Role::where('name', 'guru')->value('id');
$beforeLogId = (int) (ActivityLog::max('id') ?? 0);
$testNip = '199404042024121555';
$tmpFiles = [];
$uploadedRelPaths = [];

$tUser = User::create([
    'name' => 'Guru Profil Uji',
    'username' => 'guru_profil_' . uniqid(),
    'email' => 'guru.profil.awal@example.test',
    'password' => Hash::make('situraja123'),
    'is_active' => true,
]);
$tUser->roles()->attach($guruRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

$teacher = Teacher::create([
    'user_id' => $tUser->id,
    'nip' => $testNip,
    'full_name' => 'Guru Profil Uji',
    'phone' => '081200001111',
    'is_active' => true,
]);

try {
    // 1. Halaman profil tampil lengkap beserta tab ke-4
    runProfTest('1. GET /dashboard-guru/profil tampil HTTP 200 dengan form profil, password & 4 tab nav', function () use ($kernel, $app, $tUser) {
        Auth::login($tUser);
        $r = sendProfReq($kernel, $app, 'GET', '/dashboard-guru/profil');
        if ($r->getStatusCode() !== 200) {
            throw new Exception('GET /dashboard-guru/profil gagal: HTTP ' . $r->getStatusCode());
        }
        $html = $r->getContent();
        foreach (['Data Profil Guru', 'Keamanan &amp; Ubah Password', 'Profil Saya', 'Surat Peringatan (SP)', 'Monitoring Absensi', 'teacherPhotoInput'] as $needle) {
            if (!str_contains($html, $needle)) {
                throw new Exception("Halaman profil tidak menemukan '{$needle}'.");
            }
        }
        return 'Halaman /dashboard-guru/profil tampil rapi dengan 4 tab navigasi & form ubah profil/password.';
    });

    // 2. Update nama, email, telepon, dan upload foto PNG
    runProfTest('2. PUT /dashboard-guru/profil memperbarui nama, email, telepon & upload foto profil', function () use ($kernel, $app, $tUser, $teacher, &$tmpFiles, &$uploadedRelPaths) {
        Auth::login($tUser);

        // Buat PNG 1x1 valid
        $pngPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'guru_avatar_' . uniqid() . '.png';
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        file_put_contents($pngPath, $pngBytes);
        $tmpFiles[] = $pngPath;

        $file = new UploadedFile($pngPath, 'avatar_guru.png', 'image/png', null, true);

        $r = sendProfReq($kernel, $app, 'PUT', '/dashboard-guru/profil', [
            'full_name' => 'Drs. Guru Profil Revisi, M.Pd.',
            'email' => 'guru.profil.revisi@example.test',
            'phone' => '081288889999',
        ], ['photo' => $file], true);

        if ($r->getStatusCode() !== 200) {
            throw new Exception('Update profil gagal: HTTP ' . $r->getStatusCode() . ' ' . $r->getContent());
        }

        $tFresh = $teacher->fresh();
        $uFresh = $tUser->fresh();
        if ($tFresh->full_name !== 'Drs. Guru Profil Revisi, M.Pd.' || $uFresh->name !== 'Drs. Guru Profil Revisi, M.Pd.') {
            throw new Exception('Nama guru & user tidak sinkron.');
        }
        if ($uFresh->email !== 'guru.profil.revisi@example.test' || $tFresh->phone !== '081288889999') {
            throw new Exception('Email / telepon tidak tersimpan.');
        }
        if (!$tFresh->photo_path || !is_file(public_path($tFresh->photo_path))) {
            throw new Exception('Foto profil tidak tersimpan di disk.');
        }
        $uploadedRelPaths[] = $tFresh->photo_path;

        $dashHtml = sendProfReq($kernel, $app, 'GET', '/dashboard-guru')->getContent();
        if (!str_contains($dashHtml, $tFresh->photo_path)) {
            throw new Exception('Foto profil baru belum tampil di navbar Dashboard Guru.');
        }

        return "Profil tersinkron (teachers & users), foto tersimpan ({$tFresh->photo_path}) & tampil di navbar.";
    });

    // 3. Validasi password saat ini & ubah password baru
    runProfTest('3. PUT /dashboard-guru/profil/password menolak password lama salah & menerima yang benar', function () use ($kernel, $app, $tUser) {
        Auth::login($tUser->fresh());

        $rBad = sendProfReq($kernel, $app, 'PUT', '/dashboard-guru/profil/password', [
            'current_password' => 'salah123',
            'new_password' => 'baru2026!',
            'new_password_confirmation' => 'baru2026!',
        ], [], true);
        if ($rBad->getStatusCode() !== 422) {
            throw new Exception('Password lama salah seharusnya ditolak 422, dapat ' . $rBad->getStatusCode());
        }

        $rOk = sendProfReq($kernel, $app, 'PUT', '/dashboard-guru/profil/password', [
            'current_password' => 'situraja123',
            'new_password' => 'baru2026!',
            'new_password_confirmation' => 'baru2026!',
        ], [], true);
        if ($rOk->getStatusCode() !== 200) {
            throw new Exception('Update password valid gagal: HTTP ' . $rOk->getStatusCode() . ' ' . $rOk->getContent());
        }

        return 'Password lama salah ditolak 422; password valid berhasil diperbarui.';
    });

    // 4. Logout & login kembali dengan NIP + password baru
    runProfTest('4. Guru langsung bisa login ulang di /login-guru dengan password baru', function () use ($kernel, $app, $testNip) {
        Auth::logout();
        $app['session']->driver()->invalidate();
        $app['session']->driver()->regenerateToken();
        RateLimiter::clear('teacher-login:127.0.0.1');

        $rLogin = sendProfReq($kernel, $app, 'POST', '/login-guru', [
            'nip' => $testNip,
            'password' => 'baru2026!',
        ]);
        $loc = (string) $rLogin->headers->get('Location', '');
        if ($rLogin->getStatusCode() !== 302 || !str_contains($loc, '/dashboard-guru')) {
            throw new Exception("Login dengan password baru gagal: HTTP {$rLogin->getStatusCode()} -> {$loc}");
        }

        return 'Login ulang menggunakan NIP + password baru berhasil -> /dashboard-guru.';
    });

    // 5. Hapus foto profil membersihkan file dari disk
    runProfTest('5. Hapus foto profil menghapus file fisik & mengosongkan photo_path', function () use ($kernel, $app, $tUser, $teacher, $uploadedRelPaths) {
        Auth::login($tUser->fresh());
        $oldPath = $uploadedRelPaths[0];

        $r = sendProfReq($kernel, $app, 'PUT', '/dashboard-guru/profil', [
            'full_name' => 'Drs. Guru Profil Revisi, M.Pd.',
            'email' => 'guru.profil.revisi@example.test',
            'phone' => '081288889999',
            'remove_photo' => '1',
        ], [], true);
        if ($r->getStatusCode() !== 200) {
            throw new Exception('Remove photo gagal: HTTP ' . $r->getStatusCode());
        }
        if ($teacher->fresh()->photo_path !== null || is_file(public_path($oldPath))) {
            throw new Exception('Foto profil tidak terhapus bersih dari DB/disk.');
        }

        return 'Foto profil berhasil dihapus dari database dan disk.';
    });
} finally {
    foreach ($uploadedRelPaths as $rel) {
        if (str_starts_with($rel, 'uploads/teachers/') && is_file(public_path($rel))) {
            @unlink(public_path($rel));
        }
    }
    $teacher->delete();
    $tUser->roles()->detach();
    $tUser->forceDelete();
    ActivityLog::where('id', '>', $beforeLogId)->delete();
    RateLimiter::clear('teacher-login:127.0.0.1');
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR PROFIL GURU: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
