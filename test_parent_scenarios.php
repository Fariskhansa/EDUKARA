<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

// Bind initial HTTP request to container for session/rate-limiter stability
$bootReq = Illuminate\Http\Request::create('/login-orang-tua', 'GET');
$bootSession = $app['session']->driver();
$bootSession->start();
$bootReq->setLaravelSession($bootSession);
$kernel->handle($bootReq);

use App\Models\AttendanceSubmission;
use App\Models\Student;
use App\Models\StudentViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

echo "====================================================================\n";
echo " PENGUJIAN LOGIN & DASHBOARD ORANG TUA — EDUKARA SMAN SITURAJA\n";
echo "====================================================================\n\n";

$results = [];

function runParentTest(string $name, callable $callback): void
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

function sendReq($kernel, $session, string $method, string $uri, array $data = [], bool $json = false)
{
    if (strtoupper($method) !== 'GET') {
        $data['_token'] = $session->token();
    }
    $request = Request::create($uri, $method, $data);
    if ($json) {
        $request->headers->set('Accept', 'application/json');
    }
    $request->setLaravelSession($session);
    return $kernel->handle($request);
}

function newStartedSession($app)
{
    $session = $app['session']->driver();
    $session->flush();
    $session->start();
    return $session;
}

// 1. Buka halaman Login Orang Tua (GET /login-orang-tua) & Landing Page button
runParentTest('1. Landing Page & Halaman Login Orang Tua (GET /login-orang-tua)', function () use ($kernel, $app) {
    $session = newStartedSession($app);

    $landRes = sendReq($kernel, $session, 'GET', '/');
    if ($landRes->getStatusCode() !== 200 || !str_contains($landRes->getContent(), 'Login Orang Tua')) {
        throw new Exception('Tombol Login Orang Tua tidak ditemukan di Landing Page.');
    }

    $res = sendReq($kernel, $session, 'GET', '/login-orang-tua');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /login-orang-tua gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    if (!str_contains($html, 'name="nis"') || str_contains($html, 'type="password"') || str_contains($html, 'type="email"')) {
        throw new Exception('Form Login Orang Tua harus hanya memuat 1 input NIS tanpa email/password.');
    }
    return 'Status 200 OK. Landing Page memuat tautan dan Login Orang Tua hanya memiliki 1 input NIS.';
});

// 2. Login dengan kolom NIS kosong
runParentTest('2. Login Orang Tua dengan NIS kosong ditolak', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    $res = sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '']);
    if ($res->getStatusCode() !== 302 || $session->has('parent_portal.student_id')) {
        throw new Exception('Input NIS kosong seharusnya ditolak tanpa membuat session.');
    }
    return 'Validasi menolak kolom NIS kosong (302 kembali ke login).';
});

// 3. Login dengan NIS tidak terdaftar
runParentTest('3. Login Orang Tua dengan NIS tidak terdaftar ditolak', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    $res = sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9999999']);
    if ($res->getStatusCode() !== 302 || $session->has('parent_portal.student_id')) {
        throw new Exception('NIS tidak terdaftar seharusnya ditolak.');
    }
    return 'Sistem menolak NIS 9999999 dengan pesan error aman dan tanpa session.';
});

// 4. Login dengan NIS siswa non-aktif (9925020 - Pindah) ditolak
runParentTest('4. Login Orang Tua dengan NIS siswa non-aktif ditolak', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    $res = sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9925020']);
    if ($res->getStatusCode() !== 302 || $session->has('parent_portal.student_id')) {
        throw new Exception('NIS siswa non-aktif seharusnya ditolak.');
    }
    return 'Sistem menolak NIS siswa berstatus Pindah/non-aktif.';
});

// 5. Login valid dengan NIS siswa aktif -> arahkan ke Dashboard Orang Tua
runParentTest('5. Login Orang Tua valid (NIS 9926001) berhasil & mengarah ke Dashboard Orang Tua', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    $res = sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);
    $loc = (string) $res->headers->get('Location');
    if ($res->getStatusCode() !== 302 || !str_contains($loc, 'dashboard-orang-tua')) {
        throw new Exception("Login valid seharusnya redirect ke /dashboard-orang-tua, dapat {$res->getStatusCode()} -> {$loc}");
    }
    if ((string) $session->get('parent_portal.nis') !== '9926001') {
        throw new Exception('Session parent_portal tidak tersimpan dengan benar.');
    }
    return 'Login NIS 9926001 berhasil membuat session parent_portal dan mengarahkan ke /dashboard-orang-tua.';
});

// 6. Logout mengakhiri session & mencegah akses kembali
runParentTest('6. Logout Orang Tua mengakhiri session & blokir akses dashboard setelah logout', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);

    $logoutRes = sendReq($kernel, $session, 'POST', '/logout-orang-tua');
    if ($logoutRes->getStatusCode() !== 302 || $session->has('parent_portal')) {
        throw new Exception('Logout gagal menghapus session parent_portal.');
    }

    $afterRes = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua');
    $loc = (string) $afterRes->headers->get('Location');
    if ($afterRes->getStatusCode() !== 302 || !str_contains($loc, 'login-orang-tua')) {
        throw new Exception('Dashboard Orang Tua masih dapat diakses setelah logout!');
    }
    return 'Session terhapus saat logout dan GET /dashboard-orang-tua dikembalikan (302) ke /login-orang-tua.';
});

// 7. Informasi siswa & statistik presensi pada Dashboard Orang Tua akurat dari DB
runParentTest('7. Informasi siswa & statistik presensi pada Dashboard sesuai data DB aktual', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);

    $res = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /dashboard-orang-tua gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    $student = Student::where('nis', '9926001')->firstOrFail();
    $totalSub = AttendanceSubmission::where('student_id', $student->id)->count();

    foreach (['Fitri Gunawan', '9926001', 'X-1', 'Ringkasan Presensi Siswa', 'Persentase Kehadiran', "dari {$totalSub} catatan"] as $needle) {
        if (!str_contains($html, $needle)) {
            throw new Exception("Konten dashboard tidak memuat: {$needle}");
        }
    }
    return "Dashboard memuat identitas Fitri Gunawan (9926001, X-1) dan statistik presensi aktual ({$totalSub} catatan).";
});

// 8. Statistik & riwayat pelanggaran menampilkan poin yang benar (gunakan siswa id=3 dengan 2 pelanggaran = 15 poin)
runParentTest('8. Statistik & riwayat pelanggaran sesuai aturan poin EDUKARA (student_id=3 = 15 poin)', function () use ($kernel, $app) {
    $student3 = Student::findOrFail(3);
    $expectedPts = (int) StudentViolation::where('student_id', 3)->where('status', 'recorded')->sum('points');
    $expectedCnt = (int) StudentViolation::where('student_id', 3)->where('status', 'recorded')->count();

    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => $student3->nis]);

    $res = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /dashboard-orang-tua gagal untuk student_id=3');
    }
    $html = $res->getContent();
    if (!str_contains($html, "{$expectedPts} Poin") || !str_contains($html, "{$expectedCnt} Kasus")) {
        throw new Exception("Akumulasi pelanggaran tidak cocok: diharapkan {$expectedPts} Poin / {$expectedCnt} Kasus.");
    }
    if (!str_contains($html, 'Tidak memakai seragam sesuai ketentuan')) {
        throw new Exception('Riwayat pelanggaran siswa tidak tampil pada tabel riwayat.');
    }
    return "Akumulasi poin ({$expectedPts} Poin, {$expectedCnt} Kasus) & riwayat pelanggaran tampil akurat untuk {$student3->full_name}.";
});

// 9. Filter periode & empty state saat tidak ada data
runParentTest('9. Filter periode bekerja & menampilkan empty state saat 0 data', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);

    $res = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua?start_date=2025-01-01&end_date=2025-01-31');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('Filter periode kosong gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    if (!str_contains($html, 'Belum Ada Riwayat Presensi') || !str_contains($html, 'Belum Ada Catatan Pelanggaran')) {
        throw new Exception('Empty state presensi/pelanggaran tidak ditampilkan saat filter menghasilkan 0 data.');
    }
    return 'Filter periode bekerja dan empty state informatif tampil untuk presensi & pelanggaran kosong.';
});

// 10. Proteksi tamu (belum login tidak bisa akses /dashboard-orang-tua)
runParentTest('10. Tamu (unauthenticated) ditolak mengakses Dashboard Orang Tua', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    $res = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua');
    $loc = (string) $res->headers->get('Location');
    if ($res->getStatusCode() !== 302 || !str_contains($loc, 'login-orang-tua')) {
        throw new Exception('Tamu seharusnya diarahkan 302 ke /login-orang-tua.');
    }
    return 'Akses tamu ditolak dan diarahkan ke /login-orang-tua.';
});

// 11. Kebal terhadap manipulasi URL/parameter untuk melihat siswa lain
runParentTest('11. Kebal URL tampering (tidak dapat melihat data siswa lain via query parameter)', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    RateLimiter::clear('parent-login:127.0.0.1');
    sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);

    $res = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua?nis=9926002&student_id=2');
    $html = $res->getContent();
    if (str_contains($html, 'Cecep Maulana') || str_contains($html, '9926002')) {
        throw new Exception('Kerentanan: Dashboard menampilkan data siswa lain dari parameter URL!');
    }
    if (!str_contains($html, 'Fitri Gunawan') || !str_contains($html, '9926001')) {
        throw new Exception('Dashboard gagal mengunci data ke NIS pada session.');
    }
    return 'Manipulasi ?nis=9926002&student_id=2 diabaikan; data tetap terkunci pada Fitri Gunawan (9926001).';
});

// 12. Orang Tua tidak bisa mengakses fitur Guru, Admin, Siswa, maupun operasi tulis (POST/PUT/DELETE)
runParentTest('12. Orang Tua ditolak mengakses fitur Guru/Admin/Siswa & operasi tulis data', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    Auth::logout();
    RateLimiter::clear('parent-login:127.0.0.1');
    sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);

    foreach (['/dashboard-guru', '/pelanggaran', '/pelanggaran/laporan', '/pelanggaran/jenis', '/dashboard-siswa'] as $uri) {
        $r = sendReq($kernel, $session, 'GET', $uri);
        if ($r->getStatusCode() !== 302) {
            throw new Exception("Orang Tua seharusnya ditolak (302) di {$uri}, dapat {$r->getStatusCode()}");
        }
    }

    foreach (['/pelanggaran', '/guru/pemeriksaan-kelas', '/absensi-siswa'] as $postUri) {
        $rPost = sendReq($kernel, $session, 'POST', $postUri, [], true);
        if (!in_array($rPost->getStatusCode(), [401, 403, 302], true)) {
            throw new Exception("Operasi tulis {$postUri} seharusnya ditolak, dapat {$rPost->getStatusCode()}");
        }
    }

    // Pastikan menu khusus Guru/Admin tidak muncul pada Dashboard Orang Tua
    $dashHtml = sendReq($kernel, $session, 'GET', '/dashboard-orang-tua')->getContent();
    if (str_contains($dashHtml, 'Catat Pelanggaran Siswa') || str_contains($dashHtml, 'Pemeriksaan Wali Kelas') || str_contains($dashHtml, 'Manajemen Jenis Pelanggaran')) {
        throw new Exception('Dashboard Orang Tua tidak boleh menampilkan menu khusus Guru/Admin!');
    }

    return 'Seluruh route Guru/Admin/Siswa & endpoint POST diblokir backend, serta menu UI hanya memuat akses Orang Tua.';
});

// 13. Rate limiting pada login Orang Tua
runParentTest('13. Rate limiting memblokir percobaan login berulang (>5x/menit)', function () use ($kernel, $app) {
    $session = newStartedSession($app);
    $key = 'parent-login:127.0.0.1';
    RateLimiter::clear($key);

    for ($i = 0; $i < 5; $i++) {
        sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9999999']);
    }

    $blockedRes = sendReq($kernel, $session, 'POST', '/login-orang-tua', ['nis' => '9926001']);
    $errors = $blockedRes->getSession()?->get('errors') ?? $session->get('errors');
    $msg = '';
    if ($errors instanceof \Illuminate\Support\ViewErrorBag) {
        $msg = (string) $errors->getBag('default')->first('nis');
    } elseif (is_array($errors)) {
        $msg = (string) ($errors['default']['messages']['nis'][0] ?? $errors['nis'][0] ?? '');
    }
    RateLimiter::clear($key);

    if ($blockedRes->getStatusCode() !== 302 || !str_contains($msg, 'Terlalu banyak percobaan')) {
        throw new Exception('Rate limiter tidak memblokir setelah 5 percobaan gagal. Msg: ' . $msg);
    }
    return 'Percobaan ke-6 diblokir sementara oleh RateLimiter dengan pesan aman.';
});

// 14. Siswa tanpa akun Orang Tua aktif (belum terhubung / nonaktif) ditolak login & sesi langsung dicabut
runParentTest('14. Login Orang Tua wajib terhubung dengan akun Orang Tua aktif', function () use ($kernel, $app) {
    $nisTest = '9988776';
    $tempUserStudent = null;
    $tempStudent = null;
    $tempUserGuardian = null;
    $tempGuardian = null;

    try {
        $tempUserStudent = \App\Models\User::create([
            'name' => 'Siswa Uji Tanpa Wali',
            'username' => $nisTest,
            'password' => null,
            'is_active' => true,
        ]);
        $tempStudent = \App\Models\Student::create([
            'user_id' => $tempUserStudent->id,
            'nis' => $nisTest,
            'full_name' => 'Siswa Uji Tanpa Wali',
            'gender' => 'L',
            'status' => 'aktif',
        ]);

        // 1) Siswa tanpa akun Orang Tua -> harus ditolak
        RateLimiter::clear('parent-login:127.0.0.1');
        $s1 = newStartedSession($app);
        $rNoGuardian = sendReq($kernel, $s1, 'POST', '/login-orang-tua', ['nis' => $nisTest]);
        if ($rNoGuardian->getStatusCode() !== 302 || !empty($s1->get('parent_portal'))) {
            throw new Exception('Siswa tanpa akun Orang Tua seharusnya ditolak login!');
        }

        // 2) Hubungkan dengan akun Orang Tua NONAKTIF -> tetap harus ditolak
        $tempUserGuardian = \App\Models\User::create([
            'name' => 'Wali Uji Portal',
            'username' => 'ortu_uji_9988776',
            'email' => 'ortu_uji_9988776@test.local',
            'password' => \Illuminate\Support\Facades\Hash::make('situraja123'),
            'is_active' => false,
        ]);
        $tempGuardian = \App\Models\Guardian::create([
            'user_id' => $tempUserGuardian->id,
            'full_name' => 'Wali Uji Portal',
            'phone' => '081200000001',
            'email' => 'ortu_uji_9988776@test.local',
            'is_active' => true,
        ]);
        $tempGuardian->students()->attach($tempStudent->id, [
            'relationship' => 'ayah',
            'is_primary_contact' => true,
            'verification_status' => 'verified',
        ]);

        RateLimiter::clear('parent-login:127.0.0.1');
        $s2 = newStartedSession($app);
        $rInactive = sendReq($kernel, $s2, 'POST', '/login-orang-tua', ['nis' => $nisTest]);
        if ($rInactive->getStatusCode() !== 302 || !empty($s2->get('parent_portal'))) {
            throw new Exception('Siswa dengan akun Orang Tua nonaktif seharusnya ditolak login!');
        }

        // 3) Aktifkan akun Orang Tua -> login berhasil & bisa buka Dashboard Orang Tua
        $tempUserGuardian->update(['is_active' => true]);
        RateLimiter::clear('parent-login:127.0.0.1');
        $s3 = newStartedSession($app);
        $rActive = sendReq($kernel, $s3, 'POST', '/login-orang-tua', ['nis' => $nisTest]);
        if ($rActive->getStatusCode() !== 302 || !str_contains((string) $rActive->headers->get('Location'), 'dashboard-orang-tua')) {
            throw new Exception('Siswa dengan akun Orang Tua aktif seharusnya berhasil login!');
        }
        $rDash = sendReq($kernel, $s3, 'GET', '/dashboard-orang-tua');
        if ($rDash->getStatusCode() !== 200 || !str_contains($rDash->getContent(), 'Wali Uji Portal')) {
            throw new Exception('Dashboard Orang Tua gagal menampilkan nama wali aktif.');
        }

        // 4) Putus hubungan Orang Tua saat sedang login -> sesi langsung dicabut (302 ke /login-orang-tua)
        $tempGuardian->students()->detach($tempStudent->id);
        $rRevoked = sendReq($kernel, $s3, 'GET', '/dashboard-orang-tua');
        if ($rRevoked->getStatusCode() !== 302 || !str_contains((string) $rRevoked->headers->get('Location'), 'login-orang-tua')) {
            throw new Exception('Sesi seharusnya langsung dicabut setelah hubungan Orang Tua diputus.');
        }

        return 'Siswa tanpa Orang Tua/nonaktif ditolak, login berhasil setelah dihubungkan ke Orang Tua aktif, dan sesi dicabut otomatis saat hubungan diputus.';
    } finally {
        RateLimiter::clear('parent-login:127.0.0.1');
        if ($tempGuardian && $tempStudent) {
            $tempGuardian->students()->detach($tempStudent->id);
        }
        $tempGuardian?->delete();
        $tempUserGuardian?->forceDelete();
        $tempStudent?->forceDelete();
        $tempUserStudent?->forceDelete();
    }
});

echo "\n====================================================================\n";
$passCount = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$totalCount = count($results);
echo " HASIL RINGKASAN: {$passCount} / {$totalCount} SKENARIO BERHASIL\n";
echo "====================================================================\n";

exit($passCount === $totalCount ? 0 : 1);
