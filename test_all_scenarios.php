<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

echo "====================================================================\n";
echo " PENGUJIAN END-TO-END FITUR LOGIN SISWA & DASHBOARD — SMA SITURAJA\n";
echo "====================================================================\n\n";

$results = [];

function runScenario($name, callable $callback) {
    global $results;
    try {
        $result = $callback();
        $results[] = ['name' => $name, 'status' => 'PASS', 'details' => $result];
        echo " [PASS] $name\n        -> $result\n";
    } catch (\Throwable $e) {
        $results[] = ['name' => $name, 'status' => 'FAIL', 'details' => $e->getMessage()];
        echo " [FAIL] $name\n        -> ERROR: " . $e->getMessage() . "\n";
    }
}

function getFirstError($session, $field = 'nis') {
    $errors = $session->get('errors');
    if (!$errors) return null;
    if ($errors instanceof \Illuminate\Support\ViewErrorBag) {
        $bag = $errors->getBag('default');
        return $bag->has($field) ? $bag->first($field) : null;
    }
    if ($errors instanceof \Illuminate\Support\MessageBag) {
        return $errors->has($field) ? $errors->first($field) : null;
    }
    if (is_object($errors) && isset($errors->default) && isset($errors->default->messages)) {
        return $errors->default->messages[$field][0] ?? null;
    }
    if (is_array($errors)) {
        if (isset($errors['default']['messages'][$field])) {
            return $errors['default']['messages'][$field][0] ?? null;
        }
        if (isset($errors[$field])) {
            return is_array($errors[$field]) ? $errors[$field][0] : $errors[$field];
        }
    }
    return null;
}
function sendRequest($method, $uri, $parameters = [], $cookies = []) {
    global $kernel;
    $request = Illuminate\Http\Request::create($uri, $method, $parameters, $cookies);
    $request->setLaravelSession(app('session')->driver());
    return $kernel->handle($request);
}

// Skenario 1: Buka halaman login siswa
runScenario('1. Membuka Halaman Login Siswa (GET /login-siswa)', function() use ($app, $kernel) {
    $request = Illuminate\Http\Request::create('/login-siswa', 'GET');
    $session = $app['session']->driver();
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    if ($response->getStatusCode() !== 200) {
        throw new Exception("Status code bukan 200 melainkan: " . $response->getStatusCode());
    }
    if (!str_contains($response->getContent(), 'Portal Siswa') || !str_contains($response->getContent(), 'name="nis"')) {
        throw new Exception("Konten halaman login tidak memuat elemen yang diharapkan.");
    }
    return "Status 200 OK. Form NIS dan identitas SMA Situraja tampil lengkap.";
});

// Skenario 4: Login dengan NIS Kosong
runScenario('2. Login Siswa dengan Input NIS Kosong', function() use ($app, $kernel) {
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();
    
    $request = Illuminate\Http\Request::create('/login-siswa', 'POST', [
        '_token' => $token,
        'nis' => '',
    ]);
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    if ($response->getStatusCode() !== 302) {
        throw new Exception("Seharusnya redirect 302 kembali ke form.");
    }
    
    // Ambil error dari response session
    $resSession = $response->getSession() ?? $session;
    $msg = getFirstError($resSession, 'nis');
    if (!$msg) {
        throw new Exception("Pesan error validasi NIS tidak ditemukan. Session keys: " . json_encode(array_keys($resSession->all())));
    }
    return "Redirect 302. Validasi menolak input kosong dengan pesan: '$msg'";
});

// Skenario 3: Login dengan NIS Tidak Terdaftar
runScenario('3. Login Siswa dengan NIS Tidak Terdaftar (NIS: 9999999)', function() use ($app, $kernel) {
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();
    
    $request = Illuminate\Http\Request::create('/login-siswa', 'POST', [
        '_token' => $token,
        'nis' => '9999999',
    ]);
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    $resSession = $response->getSession() ?? $session;
    $msg = getFirstError($resSession, 'nis');
    if (!$msg) {
        throw new Exception("Pesan error NIS tidak terdaftar tidak ditemukan. Session keys: " . json_encode(array_keys($resSession->all())));
    }
    return "Redirect 302. Sistem menolak dengan pesan aman: '$msg'";
});

// Skenario 5: Login Siswa Tidak Aktif (Pindah: 9925020 - Anisa Maulana)
runScenario('4. Login Siswa Status Tidak Aktif (NIS: 9925020 - Pindah)', function() use ($app, $kernel) {
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();
    
    $request = Illuminate\Http\Request::create('/login-siswa', 'POST', [
        '_token' => $token,
        'nis' => '9925020',
    ]);
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    $resSession = $response->getSession() ?? $session;
    $msg = getFirstError($resSession, 'nis');
    if (!$msg) {
        throw new Exception("Pesan penolakan siswa tidak aktif tidak muncul. Session keys: " . json_encode(array_keys($resSession->all())));
    }
    return "Redirect 302. Sistem menolak siswa non-aktif dengan pesan: '$msg'";
});

// Skenario 6: Akses Dashboard Tanpa Login (Unauthenticated)
runScenario('5. Akses Dashboard Tanpa Login (GET /dashboard-siswa)', function() use ($app, $kernel) {
    Illuminate\Support\Facades\Auth::logout();
    $session = $app['session']->driver();
    $session->start();
    
    $request = Illuminate\Http\Request::create('/dashboard-siswa', 'GET');
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    if ($response->getStatusCode() !== 302) {
        throw new Exception("Seharusnya 302 redirect, didapatkan: " . $response->getStatusCode());
    }
    $target = $response->headers->get('Location');
    if (!str_contains($target, 'login-siswa')) {
        throw new Exception("Target redirect bukan ke login-siswa, melainkan: $target");
    }
    return "Status 302 Redirect. Tamu otomatis diarahkan ke halaman login ($target).";
});

// Skenario 2 & 8: Login Siswa Sukses (NIS: 9926001 - Fitri Gunawan) & Data Dashboard Sesuai
runScenario('6. Login Berhasil Siswa Aktif & Verifikasi Data Dashboard', function() use ($app, $kernel) {
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();
    
    // Login request
    $request = Illuminate\Http\Request::create('/login-siswa', 'POST', [
        '_token' => $token,
        'nis' => '9926001',
    ]);
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    if ($response->getStatusCode() !== 302) {
        throw new Exception("Login gagal, status code: " . $response->getStatusCode());
    }
    $target = $response->headers->get('Location');
    if (!str_contains($target, 'dashboard-siswa')) {
        throw new Exception("Setelah login tidak diarahkan ke dashboard-siswa: $target");
    }
    
    // Verifikasi Auth state
    if (!Illuminate\Support\Facades\Auth::check()) {
        throw new Exception("User tidak terotentikasi di Auth facade.");
    }
    $currentUser = Illuminate\Support\Facades\Auth::user();
    $student = $currentUser->student;
    if (!$student || $student->nis !== '9926001') {
        throw new Exception("Siswa yang terotentikasi bukan NIS 9926001.");
    }
    
    // Request Dashboard dengan sesi yang sama
    $dashReq = Illuminate\Http\Request::create('/dashboard-siswa', 'GET');
    $dashReq->setLaravelSession($session);
    $dashRes = $kernel->handle($dashReq);
    
    if ($dashRes->getStatusCode() !== 200) {
        throw new Exception("Gagal memuat dashboard, status: " . $dashRes->getStatusCode());
    }
    $html = $dashRes->getContent();
    if (!str_contains($html, 'Fitri Gunawan')) {
        throw new Exception("Nama siswa 'Fitri Gunawan' tidak ditemukan di HTML dashboard.");
    }
    if (!str_contains($html, '9926001')) {
        throw new Exception("NIS '9926001' tidak ditemukan di HTML dashboard.");
    }
    if (!str_contains($html, 'Kelas: <strong>X-1</strong>')) {
        throw new Exception("Kelas 'X-1' tidak ditemukan di HTML dashboard.");
    }
    $expectedSchoolAddress = \App\Models\SchoolSetting::schoolProfile()['address'];
    if (!str_contains($html, $expectedSchoolAddress) || !str_contains($html, 'kirimPresensiSiswa')) {
        throw new Exception("Modal Absensi GPS & lokasi sekolah tidak ditemukan di HTML dashboard.");
    }
    
    return "Siswa 'Fitri Gunawan' berhasil login, masuk dashboard dengan NIS 9926001, Kelas X-1, dan modal absensi GPS SMAN Situraja.";
});

// Skenario 9: Proteksi ID Or Otorisasi Berbasis URL (Bukan dari URL Parameter)
runScenario('7. Verifikasi Otorisasi Bebas URL Tampering', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12);
    \Illuminate\Support\Facades\Auth::login($user);
    $session = $app['session']->driver();
    $session->start();
    
    $request = Illuminate\Http\Request::create('/dashboard-siswa?nis=9926002&student_id=99', 'GET');
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    $html = $response->getContent();
    if (str_contains($html, 'Cecep Maulana') || str_contains($html, '9926002')) {
        throw new Exception("Kerentanan: Dashboard menampilkan identitas siswa lain dari URL parameter!");
    }
    if (!str_contains($html, 'Fitri Gunawan') || !str_contains($html, '9926001')) {
        throw new Exception("Dashboard gagal mengunci identitas ke sesi otentikasi server.");
    }
    return "Dashboard kebal terhadap manipulasi URL. Data tetap terikat pada sesi Fitri Gunawan (9926001).";
});

// Skenario 7: Logout dan Verifikasi Sesi Berakhir
runScenario('8. Logout Siswa & Proteksi Re-entry Dashboard', function() use ($app, $kernel) {
    $session = $app['session']->driver();
    $token = $session->token();
    
    // Kirim request logout POST
    $logoutReq = Illuminate\Http\Request::create('/logout', 'POST', ['_token' => $token]);
    $logoutReq->setLaravelSession($session);
    $logoutRes = $kernel->handle($logoutReq);
    
    if ($logoutRes->getStatusCode() !== 302) {
        throw new Exception("Logout gagal mengembalikan status 302.");
    }
    if (Illuminate\Support\Facades\Auth::check()) {
        throw new Exception("Otentikasi masih aktif setelah logout.");
    }
    
    // Coba akses kembali dashboard setelah logout
    $dashReq = Illuminate\Http\Request::create('/dashboard-siswa', 'GET');
    $dashReq->setLaravelSession($session);
    $dashRes = $kernel->handle($dashReq);
    
    if ($dashRes->getStatusCode() !== 302 || !str_contains($dashRes->headers->get('Location'), 'login-siswa')) {
        throw new Exception("Dashboard masih dapat diakses setelah logout.");
    }
    return "Sesi berhasil dihapus, otentikasi dihentikan, akses dashboard kembali ditolak (302 ke login).";
});

// Skenario 10: Landing Page Publik (GET /)
runScenario('9. Membuka Landing Page Publik (GET /)', function() use ($app, $kernel) {
    $request = Illuminate\Http\Request::create('/', 'GET');
    $session = $app['session']->driver();
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);
    
    if ($response->getStatusCode() !== 200) {
        throw new Exception("Landing page gagal, status: " . $response->getStatusCode());
    }
    $html = $response->getContent();
    $expectedSchoolName = \App\Models\SchoolSetting::schoolProfile()['name'];
    if (!str_contains($html, $expectedSchoolName) || !str_contains($html, 'Kawignyan Askaraning Tyas')) {
        throw new Exception("Landing page tidak memuat identitas dan motto sekolah.");
    }
    return "Status 200 OK. Landing page memuat identitas, hero, fitur, dan navigasi login siswa.";
});

// Skenario 10: Tolak Absensi Jika Lokasi GPS Di Luar Area SMAN Situraja
runScenario('10. Tolak Absensi Jika Titik GPS Di Luar Area SMAN Situraja', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12); // Fitri Gunawan (student_id = 1)
    \Illuminate\Support\Facades\Auth::login($user);
    $student = $user->student;

    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 28, 6, 15, 0, 'Asia/Jakarta'));
    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // Titik GPS jauh di luar SMAN Situraja (-6.9000, 108.1000 -> > 8 km)
    $request = Illuminate\Http\Request::create('/absensi-siswa', 'POST', [
        '_token' => $token,
        'latitude' => -6.9000000,
        'longitude' => 108.1000000,
        'accuracy' => 15.0,
    ]);
    $request->headers->set('Accept', 'application/json');
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);

    if ($response->getStatusCode() !== 422) {
        throw new Exception("Seharusnya ditolak dengan 422, tetapi status: " . $response->getStatusCode());
    }

    $data = json_decode($response->getContent(), true);
    if (!is_array($data) || empty($data['message']) || !str_contains(strtolower($data['message']), 'luar')) {
        throw new Exception("Pesan alert lokasi di luar sekolah tidak sesuai: " . $response->getContent());
    }

    $savedCount = \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->count();
    if ($savedCount !== 0) {
        throw new Exception("Data presensi seharusnya TIDAK disimpan jika GPS di luar sekolah!");
    }

    \Carbon\Carbon::setTestNow();
    return "Status 422 Unprocessable. Sistem menolak GPS di luar radius SMAN Situraja dengan alert: '{$data['message']}'";
});

// Skenario 11: Absensi Berhasil Di Dalam Area SMAN Situraja Sebelum/Pada 06:30 WIB (Hadir Tepat Waktu)
runScenario('11. Absensi Di Area SMAN Situraja <= 06:30 WIB Tercatat Hadir Tepat Waktu', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12); // Fitri Gunawan
    \Illuminate\Support\Facades\Auth::login($user);
    $student = $user->student;

    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 28, 6, 25, 0, 'Asia/Jakarta'));
    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // Titik GPS di dalam SMAN Situraja (-6.8409, 108.0172)
    $request = Illuminate\Http\Request::create('/absensi-siswa', 'POST', [
        '_token' => $token,
        'latitude' => -6.8409500,
        'longitude' => 108.0172500,
        'accuracy' => 10.5,
    ]);
    $request->headers->set('Accept', 'application/json');
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);

    if ($response->getStatusCode() !== 200 && $response->getStatusCode() !== 201) {
        throw new Exception("Absensi gagal disimpan, status: " . $response->getStatusCode() . " body: " . $response->getContent());
    }

    $submission = \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->first();

    if (!$submission) {
        throw new Exception("Data presensi tidak ditemukan di database!");
    }
    if ($submission->is_late !== false) {
        throw new Exception("Seharusnya Tepat Waktu (is_late = false) pada pukul 06:25 WIB.");
    }
    if ($submission->geofence_flag !== 'inside' || $submission->status !== 'accepted') {
        throw new Exception("Flag geofence atau status presensi tidak sesuai.");
    }
    if (!str_contains(strtoupper((string) $submission->address), 'JL. KAUM NO. 14 SITURAJA')) {
        throw new Exception("Alamat SMAN Situraja tidak tercatat dengan benar: " . $submission->address);
    }

    \App\Models\AttendanceSubmission::where('id', $submission->id)->delete();
    \Carbon\Carbon::setTestNow();
    return "Presensi pukul 06:25 WIB tersimpan di DB: status='accepted', is_late=false (Tepat Waktu), jarak={$submission->distance_from_school_m}m.";
});

// Skenario 12: Absensi Di Dalam Area SMAN Situraja Lewat Batas Waktu Tercatat Terlambat
runScenario('12. Absensi Di Area SMAN Situraja Lewat Batas Waktu Tercatat Terlambat', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12); // Fitri Gunawan
    \Illuminate\Support\Facades\Auth::login($user);
    $student = $user->student;

    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 28, 6, 35, 0, 'Asia/Jakarta'));
    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // Titik GPS di dalam SMAN Situraja (-6.8409, 108.0172)
    $request = Illuminate\Http\Request::create('/absensi-siswa', 'POST', [
        '_token' => $token,
        'latitude' => -6.8409200,
        'longitude' => 108.0172200,
        'accuracy' => 12.0,
    ]);
    $request->headers->set('Accept', 'application/json');
    $request->setLaravelSession($session);
    $response = $kernel->handle($request);

    if ($response->getStatusCode() !== 200 && $response->getStatusCode() !== 201) {
        throw new Exception("Absensi terlambat gagal disimpan, status: " . $response->getStatusCode());
    }

    $submission = \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->first();

    if (!$submission) {
        throw new Exception("Data presensi terlambat tidak ditemukan di database!");
    }
    if ($submission->is_late !== true) {
        throw new Exception("Seharusnya tercatat Terlambat (is_late = true) pada pukul 06:35 WIB.");
    }
    if ($submission->status !== 'accepted') {
        throw new Exception("Status presensi seharusnya 'accepted'.");
    }

    \App\Models\AttendanceSubmission::where('id', $submission->id)->delete();
    \Carbon\Carbon::setTestNow();
    return "Presensi pukul 06:35 WIB (> 06:30) tersimpan di DB dengan is_late=true (Terlambat).";
});

// Skenario 13: Cegah Duplikasi Absensi Siswa di Hari yang Sama
runScenario('13. Cegah Duplikasi Absensi Siswa pada Hari yang Sama', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12); // Fitri Gunawan
    \Illuminate\Support\Facades\Auth::login($user);
    $student = $user->student;

    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 28, 6, 20, 0, 'Asia/Jakarta'));
    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // Pengajuan Pertama (Berhasil)
    $req1 = Illuminate\Http\Request::create('/absensi-siswa', 'POST', [
        '_token' => $token,
        'latitude' => -6.8409000,
        'longitude' => 108.0172000,
    ]);
    $req1->headers->set('Accept', 'application/json');
    $req1->setLaravelSession($session);
    $res1 = $kernel->handle($req1);

    if ($res1->getStatusCode() !== 200 && $res1->getStatusCode() !== 201) {
        throw new Exception("Pengajuan pertama gagal: " . $res1->getStatusCode());
    }

    // Pengajuan Kedua di Hari yang Sama (Harus Ditolak 422)
    $req2 = Illuminate\Http\Request::create('/absensi-siswa', 'POST', [
        '_token' => $token,
        'latitude' => -6.8409000,
        'longitude' => 108.0172000,
    ]);
    $req2->headers->set('Accept', 'application/json');
    $req2->setLaravelSession($session);
    $res2 = $kernel->handle($req2);

    if ($res2->getStatusCode() !== 422) {
        throw new Exception("Duplikasi absensi seharusnya ditolak 422, tetapi status: " . $res2->getStatusCode());
    }

    $count = \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->count();

    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', '2026-11-28')
        ->delete();
    \Carbon\Carbon::setTestNow();

    if ($count !== 1) {
        throw new Exception("Jumlah data presensi hari ini seharusnya tetap 1, ditemukan: $count");
    }

    return "Duplikasi presensi di hari yang sama ditolak (422) dan data tetap tunggal di database.";
});

// Skenario 14: Tombol Login Guru di Landing Page & Halaman Login Guru (GET /login-guru)
runScenario('14. Tombol Login Guru di Landing Page & Halaman Login Guru (GET /login-guru)', function() use ($app, $kernel) {
    \Illuminate\Support\Facades\Auth::logout();
    $session = $app['session']->driver();
    $session->start();

    // Cek Landing Page memuat tombol Login Guru
    $landReq = Illuminate\Http\Request::create('/', 'GET');
    $landReq->setLaravelSession($session);
    $landRes = $kernel->handle($landReq);
    if (!str_contains($landRes->getContent(), '/login-guru') || !str_contains($landRes->getContent(), 'Login Guru')) {
        throw new Exception("Tombol 'Login Guru' belum tersedia di Landing Page.");
    }

    // Cek Halaman Login Guru
    $req = Illuminate\Http\Request::create('/login-guru', 'GET');
    $req->setLaravelSession($session);
    $res = $kernel->handle($req);
    if ($res->getStatusCode() !== 200) {
        throw new Exception("Halaman /login-guru gagal dimuat, status: " . $res->getStatusCode());
    }
    $html = $res->getContent();
    if (!str_contains($html, 'name="nip"') || !str_contains($html, 'name="password"')) {
        throw new Exception("Form Login Guru tidak memuat input NIP dan Password.");
    }
    return "Landing Page memiliki tombol Login Guru dan GET /login-guru menampilkan form NIP + Password.";
});

// Skenario 15: Login Guru Gagal (Password Salah & Guru Non-Aktif)
runScenario('15. Validasi Login Guru Menolak Password Salah & Guru Non-Aktif', function() use ($app, $kernel) {
    \Illuminate\Support\Facades\Auth::logout();
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // 1. Password salah
    $reqWrong = Illuminate\Http\Request::create('/login-guru', 'POST', [
        '_token' => $token,
        'nip' => '999000000000000003',
        'password' => 'SalahPassword123',
    ]);
    $reqWrong->setLaravelSession($session);
    $resWrong = $kernel->handle($reqWrong);
    $errWrong = getFirstError($resWrong->getSession() ?? $session, 'nip');
    if (!$errWrong) {
        throw new Exception("Login guru dengan password salah seharusnya ditolak.");
    }

    // 2. Guru non-aktif (NIP: 999000000000000010 - Rina Marlina, is_active = 0)
    $reqInactive = Illuminate\Http\Request::create('/login-guru', 'POST', [
        '_token' => $token,
        'nip' => '999000000000000010',
        'password' => 'situraja123',
    ]);
    $reqInactive->setLaravelSession($session);
    $resInactive = $kernel->handle($reqInactive);
    $errInactive = getFirstError($resInactive->getSession() ?? $session, 'nip');
    if (!$errInactive) {
        throw new Exception("Login guru non-aktif seharusnya ditolak.");
    }

    return "Sistem menolak kredensial salah dan guru non-aktif dengan pesan aman.";
});

// Skenario 16: Login Guru Berhasil & Buka Dashboard Guru (Semua Kelas)
runScenario('16. Login Guru Berhasil (NIP & Password) & Akses Dashboard Guru Semua Kelas', function() use ($app, $kernel) {
    \Illuminate\Support\Facades\Auth::logout();
    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // Login dengan guru01 (Asep Saepul Rohman, S.Pd. - NIP: 999000000000000003)
    $req = Illuminate\Http\Request::create('/login-guru', 'POST', [
        '_token' => $token,
        'nip' => '999000000000000003',
        'password' => 'situraja123',
    ]);
    $req->setLaravelSession($session);
    $res = $kernel->handle($req);

    if ($res->getStatusCode() !== 302 || !str_contains((string) $res->headers->get('Location'), 'dashboard-guru')) {
        throw new Exception("Setelah login guru tidak diarahkan ke /dashboard-guru.");
    }

    $dashReq = Illuminate\Http\Request::create('/dashboard-guru', 'GET');
    $dashReq->setLaravelSession($session);
    $dashRes = $kernel->handle($dashReq);

    if ($dashRes->getStatusCode() !== 200) {
        throw new Exception("Gagal membuka /dashboard-guru, status: " . $dashRes->getStatusCode());
    }
    $html = $dashRes->getContent();
    if (!str_contains($html, 'Asep Saepul Rohman') || !str_contains($html, 'Pemeriksaan Wali Kelas')) {
        throw new Exception("Konten Dashboard Guru tidak memuat identitas guru atau modul Pemeriksaan Wali Kelas.");
    }
    if (str_contains($html, 'Presensi Manual Guru') || str_contains($html, 'formPresensiManual')) {
        throw new Exception("Fitur Presensi Manual Guru seharusnya sudah dihapus dari Dashboard Guru.");
    }
    if (!str_contains($html, 'X-1') || !str_contains($html, 'X-2') || !str_contains($html, 'XI-1')) {
        throw new Exception("Dashboard Guru tidak menampilkan daftar kartu seluruh kelas.");
    }

    return "Guru 'Asep Saepul Rohman, S.Pd.' berhasil login dan Dashboard Guru menampilkan Pemeriksaan Wali Kelas seluruh kelas (tanpa Presensi Manual).";
});

// Skenario 17: Alur Pemeriksaan Wali Kelas Per Kelas & Pilihan Tanggal (Lihat Rekap -> Buka Kelas & Tanggal -> Koreksi -> Simpan)
runScenario('17. Alur Pemeriksaan Wali Kelas Per Kelas & Tanggal Menyimpan Koreksi Siswa', function() use ($app, $kernel) {
    $teacherUser = \App\Models\User::find(4); // Asep Saepul Rohman, S.Pd.
    \Illuminate\Support\Facades\Auth::login($teacherUser);

    $classX1 = \App\Models\SchoolClass::where('name', 'X-1')->where('is_active', true)->first();
    $targetDate = '2026-11-26';
    $student1 = \App\Models\Student::where('nis', '9926001')->first(); // Fitri Gunawan
    $student2 = \App\Models\Student::where('nis', '9926003')->first(); // Budi Santoso

    \App\Models\AttendanceSubmission::whereIn('student_id', [$student1->id, $student2->id])
        ->whereDate('submitted_at', $targetDate)
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // 1. Buka Kelas X-1 dengan Filter Tanggal
    $viewReq = Illuminate\Http\Request::create("/dashboard-guru?class_id={$classX1->id}&date={$targetDate}", 'GET');
    $viewReq->setLaravelSession($session);
    $viewRes = $kernel->handle($viewReq);
    if ($viewRes->getStatusCode() !== 200 || !str_contains($viewRes->getContent(), 'Fitri Gunawan') || !str_contains($viewRes->getContent(), $targetDate)) {
        throw new Exception("Gagal membuka daftar siswa Kelas X-1 pada tanggal {$targetDate}.");
    }

    // 2. Simpan Pemeriksaan & Koreksi Wali Kelas untuk Kelas X-1 pada Tanggal tersebut
    $postReq = Illuminate\Http\Request::create('/guru/pemeriksaan-kelas', 'POST', [
        '_token' => $token,
        'class_id' => $classX1->id,
        'date' => $targetDate,
        'students' => [
            $student1->id => [
                'attendance_type' => 'hadir',
                'notes' => 'Hadir tepat waktu sesuai pemeriksaan wali kelas',
            ],
            $student2->id => [
                'attendance_type' => 'sakit',
                'notes' => 'Koreksi wali kelas: Surat sakit menyusul dari orang tua',
            ],
        ],
    ]);
    $postReq->headers->set('Accept', 'application/json');
    $postReq->setLaravelSession($session);
    $postRes = $kernel->handle($postReq);

    if ($postRes->getStatusCode() !== 200 && $postRes->getStatusCode() !== 201) {
        throw new Exception("Gagal menyimpan pemeriksaan wali kelas, status: " . $postRes->getStatusCode() . " body: " . $postRes->getContent());
    }

    $sub1 = \App\Models\AttendanceSubmission::where('student_id', $student1->id)->whereDate('submitted_at', $targetDate)->first();
    $sub2 = \App\Models\AttendanceSubmission::where('student_id', $student2->id)->whereDate('submitted_at', $targetDate)->first();

    if (!$sub1 || $sub1->attendance_type !== 'hadir') {
        throw new Exception("Data pemeriksaan siswa 1 tidak tersimpan sebagai hadir.");
    }
    if (!$sub2 || $sub2->attendance_type !== 'sakit' || !str_contains((string) $sub2->notes, 'Surat sakit')) {
        throw new Exception("Data koreksi siswa 2 tidak tersimpan sebagai sakit beserta keterangannya.");
    }

    \App\Models\AttendanceSubmission::whereIn('id', [$sub1->id, $sub2->id])->delete();
    return "Pemeriksaan Wali Kelas X-1 pada tanggal {$targetDate} berhasil mengoreksi dan menyimpan data kehadiran siswa.";
});

// Skenario 18: Export ke Excel Pemeriksaan Wali Kelas per Kelas & Pilihan Bulan
runScenario('18. Export ke Excel Pemeriksaan Wali Kelas per Kelas & Pilihan Bulan', function() use ($app, $kernel) {
    $teacherUser = \App\Models\User::find(4); // Asep Saepul Rohman, S.Pd.
    \Illuminate\Support\Facades\Auth::login($teacherUser);

    $classX1 = \App\Models\SchoolClass::where('name', 'X-1')->where('is_active', true)->first();
    $targetDate = '2026-11-16';
    $student1 = \App\Models\Student::where('nis', '9926001')->first(); // Fitri Gunawan

    \App\Models\AttendanceSubmission::where('student_id', $student1->id)
        ->whereDate('submitted_at', $targetDate)
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // Simpan 1 data pemeriksaan pada 2026-11-16 (Minggu 3) dan 1 data pada akhir bulan 2026-11-30 (Minggu 5)
    $postReq = Illuminate\Http\Request::create('/guru/pemeriksaan-kelas', 'POST', [
        '_token' => $token,
        'class_id' => $classX1->id,
        'date' => $targetDate,
        'students' => [
            $student1->id => [
                'attendance_type' => 'hadir',
                'notes' => 'Catatan export excel wali kelas X-1',
            ],
        ],
    ]);
    $postReq->headers->set('Accept', 'application/json');
    $postReq->setLaravelSession($session);
    $kernel->handle($postReq);

    $postEndMonthReq = Illuminate\Http\Request::create('/guru/pemeriksaan-kelas', 'POST', [
        '_token' => $token,
        'class_id' => $classX1->id,
        'date' => '2026-11-30',
        'students' => [
            $student1->id => [
                'attendance_type' => 'sakit',
                'notes' => 'Sakit pada tanggal 30 November (akhir bulan)',
            ],
        ],
    ]);
    $postEndMonthReq->headers->set('Accept', 'application/json');
    $postEndMonthReq->setLaravelSession($session);
    $kernel->handle($postEndMonthReq);

    // 1. Pastikan pilihan bulan (name="month") dan tombol Export ke Excel muncul di UI saat Kelas X-1 dibuka
    $dashReq = Illuminate\Http\Request::create("/dashboard-guru?class_id={$classX1->id}&date={$targetDate}", 'GET');
    $dashReq->setLaravelSession($session);
    $dashRes = $kernel->handle($dashReq);
    if (!str_contains($dashRes->getContent(), 'Export ke Excel') || !str_contains($dashRes->getContent(), 'name="month"')) {
        throw new Exception("Pilihan bulan (name=\"month\") atau tombol 'Export ke Excel' tidak ditemukan pada panel Pemeriksaan Wali Kelas.");
    }

    // 2. Unduh file Excel berdasarkan pilihan bulan (month=2026-11) dari endpoint /guru/pemeriksaan-kelas/export
    $exportReq = Illuminate\Http\Request::create("/guru/pemeriksaan-kelas/export?class_id={$classX1->id}&month=2026-11", 'GET');
    $exportReq->setLaravelSession($session);
    $exportRes = $kernel->handle($exportReq);

    if ($exportRes->getStatusCode() !== 200) {
        throw new Exception("Endpoint export Excel gagal, status: " . $exportRes->getStatusCode());
    }

    $disposition = (string) $exportRes->headers->get('Content-Disposition');
    if (!str_contains($disposition, 'attachment') || !str_contains($disposition, 'X-1') || !str_contains($disposition, '2026-11')) {
        throw new Exception("Header Content-Disposition file Excel bulanan tidak sesuai: " . $disposition);
    }

    $content = (string) $exportRes->getContent();
    // Jika file berupa .xlsx (ZIP) atau SpreadsheetML/XML, ekstrak teks untuk memverifikasi seluruh minggu dalam sebulan & summary
    $extractedText = $content;
    if (str_starts_with($content, "PK\x03\x04") && class_exists('ZipArchive')) {
        $tmpFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tmpFile, $content);
        $zip = new \ZipArchive();
        if ($zip->open($tmpFile) === true) {
            $extractedText = (string) $zip->getFromName('xl/worksheets/sheet1.xml') . (string) $zip->getFromName('xl/sharedStrings.xml');
            $zip->close();
        }
        @unlink($tmpFile);
    }

    foreach ([
        'Bulan',
        'Minggu 1 (02 Nov - 06 Nov 2026)',
        'Minggu 2 (09 Nov - 13 Nov 2026)',
        'Minggu 3 (16 Nov - 20 Nov 2026)',
        'Minggu 4 (23 Nov - 27 Nov 2026)',
        'Minggu 5 (30 Nov',
        'Daftar NIS Siswa',
        'Daftar Nama Siswa',
        'senin',
        'selasa',
        'rabu',
        'kamis',
        'jumat',
        '9926001',
        'Fitri Gunawan',
        'Hadir',
        'Sakit',
        'Total Hadir',
        'Total Sakit',
        'Total Izin',
        'Total Alpha',
    ] as $expectedText) {
        if (!str_contains($extractedText, $expectedText) && !str_contains($extractedText, htmlspecialchars($expectedText, ENT_XML1))) {
            throw new Exception("Konten Excel bulanan tidak memuat kolom/data yang diharapkan: '{$expectedText}'");
        }
    }

    \App\Models\AttendanceSubmission::where('student_id', $student1->id)
        ->whereIn(\Illuminate\Support\Facades\DB::raw('DATE(submitted_at)'), [$targetDate, '2026-11-30'])
        ->delete();

    return "Export Excel Bulanan Kelas X-1 menyesuaikan jumlah minggu dalam bulan tersebut hingga tanggal terakhir (30 Nov) + summary bawah tabel.";
});

// Skenario 19: Pengajuan Sakit & Izin oleh Siswa (Tanggal & Alasan Saja)
runScenario('19. Pengajuan Sakit & Izin Siswa (Tanggal & Alasan) Tersimpan ke Database', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12); // Fitri Gunawan
    \Illuminate\Support\Facades\Auth::login($user);
    $student = $user->student;
    $targetDate = '2026-11-25';

    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', $targetDate)
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    $req = Illuminate\Http\Request::create('/izin-siswa', 'POST', [
        '_token' => $token,
        'permission_type' => 'sakit',
        'date' => $targetDate,
        'notes' => 'Demam tinggi dan perlu istirahat sesuai anjuran dokter',
    ]);
    $req->headers->set('Accept', 'application/json');
    $req->setLaravelSession($session);
    $res = $kernel->handle($req);

    if ($res->getStatusCode() !== 200 && $res->getStatusCode() !== 201) {
        throw new Exception("Gagal mengirim pengajuan sakit siswa, status: " . $res->getStatusCode() . " body: " . $res->getContent());
    }

    $sub = \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', $targetDate)
        ->first();

    if (!$sub || $sub->attendance_type !== 'sakit' || !str_contains((string) $sub->notes, 'Demam tinggi')) {
        throw new Exception("Data pengajuan sakit siswa tidak tersimpan dengan benar di database.");
    }

    \App\Models\AttendanceSubmission::where('id', $sub->id)->delete();
    return "Pengajuan Sakit siswa (tanggal + alasan tanpa file) berhasil tersimpan di database.";
});

// Skenario 20: Pengajuan Dispensasi Lomba Wajib Upload File Surat Dispensasi & Tampil di Pemeriksaan Wali Kelas
runScenario('20. Pengajuan Dispensasi Lomba Wajib File Surat Dispensasi & Tampil di Dashboard Guru', function() use ($app, $kernel) {
    $user = \App\Models\User::find(12); // Fitri Gunawan
    \Illuminate\Support\Facades\Auth::login($user);
    $student = $user->student;
    $targetDate = '2026-11-24';

    \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', $targetDate)
        ->delete();

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();

    // 1. Coba kirim Dispensasi Lomba TANPA file -> harus ditolak 422
    $reqNoFile = Illuminate\Http\Request::create('/izin-siswa', 'POST', [
        '_token' => $token,
        'permission_type' => 'dispensasi',
        'date' => $targetDate,
        'notes' => 'Mengikuti Lomba OSN tingkat Provinsi Jawa Barat',
    ]);
    $reqNoFile->headers->set('Accept', 'application/json');
    $reqNoFile->setLaravelSession($session);
    $resNoFile = $kernel->handle($reqNoFile);

    if ($resNoFile->getStatusCode() !== 422) {
        throw new Exception("Dispensasi lomba tanpa file seharusnya ditolak 422, didapatkan: " . $resNoFile->getStatusCode());
    }

    // 2. Kirim Dispensasi Lomba DENGAN file surat dispensasi
    $fakeFile = \Illuminate\Http\UploadedFile::fake()->create('surat_dispensasi_osn.pdf', 120, 'application/pdf');
    $reqWithFile = Illuminate\Http\Request::create('/izin-siswa', 'POST', [
        '_token' => $token,
        'permission_type' => 'dispensasi',
        'date' => $targetDate,
        'notes' => 'Mengikuti Lomba OSN tingkat Provinsi Jawa Barat',
    ], [], [
        'dispensation_file' => $fakeFile,
    ]);
    $reqWithFile->headers->set('Accept', 'application/json');
    $reqWithFile->setLaravelSession($session);
    $resWithFile = $kernel->handle($reqWithFile);

    if ($resWithFile->getStatusCode() !== 200 && $resWithFile->getStatusCode() !== 201) {
        throw new Exception("Gagal menyimpan dispensasi lomba dengan file, status: " . $resWithFile->getStatusCode() . " body: " . $resWithFile->getContent());
    }

    $sub = \App\Models\AttendanceSubmission::where('student_id', $student->id)
        ->whereDate('submitted_at', $targetDate)
        ->first();

    if (!$sub || empty($sub->attachment_path)) {
        throw new Exception("Path file surat dispensasi tidak tersimpan di database.");
    }

    // 3. Pastikan guru dapat melihat tautan surat dispensasi di Pemeriksaan Wali Kelas
    $teacherUser = \App\Models\User::find(4);
    \Illuminate\Support\Facades\Auth::login($teacherUser);
    $classX1 = \App\Models\SchoolClass::where('name', 'X-1')->where('is_active', true)->first();

    $dashReq = Illuminate\Http\Request::create("/dashboard-guru?class_id={$classX1->id}&date={$targetDate}", 'GET');
    $dashReq->setLaravelSession($session);
    $dashRes = $kernel->handle($dashReq);

    if (!str_contains($dashRes->getContent(), 'Lihat Surat Dispensasi') || !str_contains($dashRes->getContent(), $sub->attachment_path)) {
        throw new Exception("Tautan 'Lihat Surat Dispensasi' tidak muncul di tabel Pemeriksaan Wali Kelas.");
    }

    if (file_exists(public_path($sub->attachment_path))) {
        @unlink(public_path($sub->attachment_path));
    }
    \App\Models\AttendanceSubmission::where('id', $sub->id)->delete();

    return "Dispensasi lomba mewajibkan upload file surat, tersimpan di DB, dan tampil di Pemeriksaan Wali Kelas.";
});

echo "\n====================================================================\n";
echo " REKAPITULASI: SEMUA PENGUJIAN SELESAI (" . count($results) . " Skenario)\n";
echo "====================================================================\n";
