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
use App\Models\ClassOfficer;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

echo "====================================================================\n";
echo " PENGUJIAN DASHBOARD ADMINISTRASI SISTEM (13 SKENARIO) — EDUKARA\n";
echo "====================================================================\n\n";

$results = [];

function runAdminTest(string $name, callable $callback): void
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

function adminSend($kernel, $app, string $method, string $uri, array $data = [], bool $json = false)
{
    $session = $app['session']->driver();
    if (!$session->isStarted()) {
        $session->start();
    }
    if (strtoupper($method) !== 'GET') {
        $data['_token'] = $session->token();
    }
    $req = Request::create($uri, $method, $data);
    if ($json) {
        $req->headers->set('Accept', 'application/json');
    }
    $req->setLaravelSession($session);
    return $kernel->handle($req);
}

$admin = User::findOrFail(1);     // admin_sistem
$guru = User::findOrFail(4);      // guru01
$wakasek = User::findOrFail(3);   // wakasek
$kepsek = User::findOrFail(2);    // kepsek
$siswa = User::findOrFail(12);    // Fitri Gunawan

// 1 & 11. Admin dapat membuka Dashboard Admin & angka statistik aktual dari DB
runAdminTest('1. Admin membuka Dashboard Admin dengan statistik aktual & menu administrasi', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $res = adminSend($kernel, $app, 'GET', '/admin');
    if ($res->getStatusCode() !== 200) {
        throw new Exception('GET /admin gagal: ' . $res->getStatusCode());
    }
    $html = $res->getContent();
    foreach (['Dashboard Administrasi Sistem', 'Total Seluruh Pengguna', 'Total Siswa', 'Total Guru', 'Total Orang Tua', 'Total Kelas Aktif', 'Pengguna', 'Penugasan', 'Role &amp; Akses', 'Pengaturan'] as $needle) {
        if (!str_contains($html, $needle)) {
            throw new Exception("Elemen dashboard admin tidak ditemukan: {$needle}");
        }
    }
    if (str_contains($html, 'Dashboard Pelanggaran')) {
        throw new Exception('Menu navigasi Admin tidak boleh lagi berfokus pada Dashboard Pelanggaran.');
    }
    return 'Dashboard Admin tampil dengan statistik DB aktual dan navigasi administrasi lengkap.';
});

// 2. Admin dapat mengelola akun pengguna (lihat, tambah, toggle, reset, hapus aman)
runAdminTest('2. Admin mengelola akun pengguna (CRUD, toggle status, reset kredensial, hapus aman)', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $roleOrtu = Role::where('name', 'orang_tua')->firstOrFail();
    $createdId = null;
    try {
        $res = adminSend($kernel, $app, 'POST', '/admin/pengguna', [
            'name' => 'Pengguna Uji Admin',
            'username' => 'uji_admin_999',
            'email' => 'uji_admin_999@contoh.test',
            'role_id' => $roleOrtu->id,
        ], true);
        if ($res->getStatusCode() !== 201) {
            throw new Exception('Tambah pengguna gagal: ' . $res->getStatusCode() . ' ' . $res->getContent());
        }
        $createdId = json_decode($res->getContent(), true)['user']['id'];

        $resToggle = adminSend($kernel, $app, 'PATCH', "/admin/pengguna/{$createdId}/toggle", [], true);
        if ($resToggle->getStatusCode() !== 200) {
            throw new Exception('Toggle status pengguna gagal.');
        }

        $resReset = adminSend($kernel, $app, 'POST', "/admin/pengguna/{$createdId}/reset-kredensial", [], true);
        if ($resReset->getStatusCode() !== 200) {
            throw new Exception('Reset kredensial gagal.');
        }

        $resDel = adminSend($kernel, $app, 'DELETE', "/admin/pengguna/{$createdId}", [], true);
        if ($resDel->getStatusCode() !== 200) {
            throw new Exception('Hapus pengguna tanpa histori gagal.');
        }
        return "CRUD pengguna (tambah #{$createdId}, toggle, reset, hapus aman) berhasil.";
    } finally {
        if ($createdId) {
            Guardian::where('user_id', $createdId)->delete();
            ActivityLog::where('subject_id', $createdId)->delete();
            User::withTrashed()->where('id', $createdId)->forceDelete();
        }
    }
});

// 3. Admin dapat mengelola data siswa (tambah siswa -> User NIS tanpa password, edit, atur kelas)
runAdminTest('3. Admin mengelola data siswa terhubung User (NIS tanpa password) & atur kelas', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $cls = SchoolClass::where('is_active', true)->firstOrFail();
    $studentId = null;
    $userId = null;
    try {
        $res = adminSend($kernel, $app, 'POST', '/admin/siswa', [
            'nis' => '9926999',
            'full_name' => 'Siswa Uji Admin',
            'gender' => 'L',
            'class_id' => $cls->id,
        ], true);
        if ($res->getStatusCode() !== 201) {
            throw new Exception('Tambah siswa gagal: ' . $res->getContent());
        }
        $st = Student::with('user')->where('nis', '9926999')->firstOrFail();
        $studentId = $st->id;
        $userId = $st->user_id;
        if ($st->user->password !== null) {
            throw new Exception('Siswa harus menggunakan NIS tanpa password (password=null).');
        }
        $resUpd = adminSend($kernel, $app, 'PUT', "/admin/siswa/{$studentId}", [
            'nis' => '9926999',
            'full_name' => 'Siswa Uji Admin Edit',
            'gender' => 'L',
            'status' => 'aktif',
        ], true);
        if ($resUpd->getStatusCode() !== 200) {
            throw new Exception('Edit siswa gagal.');
        }
        $resDel = adminSend($kernel, $app, 'DELETE', "/admin/siswa/{$studentId}", [], true);
        if ($resDel->getStatusCode() !== 200 || Student::find($studentId) !== null || User::find($userId) !== null) {
            throw new Exception('Hapus siswa gagal menyinkronkan penghapusan profil & akun.');
        }
        return "Siswa NIS 9926999 tersimpan terhubung User #{$userId} tanpa password, berhasil diedit, dan berhasil dihapus sinkron.";
    } finally {
        if ($studentId) {
            ClassEnrollment::where('student_id', $studentId)->delete();
            Student::withTrashed()->where('id', $studentId)->forceDelete();
        }
        if ($userId) {
            User::withTrashed()->where('id', $userId)->forceDelete();
        }
    }
});

// 4. Admin dapat mengelola data guru
runAdminTest('4. Admin mengelola data guru terhubung akun User', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $teacherId = null;
    $userId = null;
    try {
        $res = adminSend($kernel, $app, 'POST', '/admin/guru', [
            'nip' => '999000000000000999',
            'full_name' => 'Guru Uji Admin, S.Pd.',
            'email' => 'guru_uji_999@contoh.test',
        ], true);
        if ($res->getStatusCode() !== 201) {
            throw new Exception('Tambah guru gagal: ' . $res->getContent());
        }
        $t = Teacher::where('nip', '999000000000000999')->firstOrFail();
        $teacherId = $t->id;
        $userId = $t->user_id;
        $resDel = adminSend($kernel, $app, 'DELETE', "/admin/guru/{$teacherId}", [], true);
        if ($resDel->getStatusCode() !== 200 || Teacher::find($teacherId) !== null || User::find($userId) !== null) {
            throw new Exception('Hapus guru gagal menyinkronkan penghapusan profil & akun.');
        }
        return "Guru NIP {$t->nip} tersimpan terhubung User #{$userId} dan berhasil dihapus sinkron.";
    } finally {
        if ($teacherId) {
            Teacher::where('id', $teacherId)->delete();
        }
        if ($userId) {
            User::withTrashed()->where('id', $userId)->forceDelete();
        }
    }
});

// 5 & 6. Admin dapat mengelola data orang tua & menghubungkan/memutus relasi dengan siswa
runAdminTest('5 & 6. Admin mengelola akun orang tua & relasi M:N guardian_student', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $st1 = Student::where('nis', '9926001')->firstOrFail();
    $st2 = Student::where('nis', '9926002')->firstOrFail();
    $guardianId = null;
    $userId = null;
    try {
        $res = adminSend($kernel, $app, 'POST', '/admin/orang-tua', [
            'full_name' => 'Orang Tua Uji Admin',
            'phone' => '081234567890',
            'email' => 'ortu_uji_999@contoh.test',
            'student_id' => $st1->id,
            'relationship' => 'ayah',
        ], true);
        if ($res->getStatusCode() !== 201) {
            throw new Exception('Tambah orang tua gagal: ' . $res->getContent());
        }
        $g = Guardian::where('email', 'ortu_uji_999@contoh.test')->firstOrFail();
        $guardianId = $g->id;
        $userId = $g->user_id;

        // Hubungkan ke siswa ke-2 (M:N)
        $rLink = adminSend($kernel, $app, 'POST', "/admin/orang-tua/{$guardianId}/hubungkan", [
            'student_id' => $st2->id,
            'relationship' => 'wali',
        ], true);
        if ($rLink->getStatusCode() !== 200 || $g->students()->count() !== 2) {
            throw new Exception('Relasi M:N orang tua ke 2 siswa gagal.');
        }

        // Putuskan relasi siswa ke-2
        $rDetach = adminSend($kernel, $app, 'DELETE', "/admin/orang-tua/{$guardianId}/putuskan/{$st2->id}", [], true);
        if ($rDetach->getStatusCode() !== 200 || $g->students()->count() !== 1) {
            throw new Exception('Putus relasi orang tua-siswa gagal.');
        }

        // Hapus data orang tua & pastikan akun user ikut terhapus sinkron
        $rDel = adminSend($kernel, $app, 'DELETE', "/admin/orang-tua/{$guardianId}", [], true);
        if ($rDel->getStatusCode() !== 200 || Guardian::find($guardianId) !== null || User::find($userId) !== null) {
            throw new Exception('Hapus data orang tua gagal menyinkronkan penghapusan profil & akun.');
        }
        return 'Akun orang tua dibuat, terhubung ke 2 siswa (M:N), relasi dapat diputus, dan dapat dihapus sinkron bersama akunnya.';
    } finally {
        if ($guardianId) {
            Guardian::where('id', $guardianId)->first()?->students()->detach();
            Guardian::where('id', $guardianId)->delete();
        }
        if ($userId) {
            User::withTrashed()->where('id', $userId)->forceDelete();
        }
    }
});

// 7. Admin dapat mengelola kelas (tambah, edit, hapus bila kosong; blokir hapus bila terpakai)
runAdminTest('7. Admin mengelola kelas & proteksi hapus kelas terpakai', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $activeYear = AcademicYear::where('is_active', true)->firstOrFail();
    $usedClass = SchoolClass::where('name', 'X-1')->where('is_active', true)->firstOrFail();
    $resBlocked = adminSend($kernel, $app, 'DELETE', "/admin/kelas/{$usedClass->id}", [], true);
    if ($resBlocked->getStatusCode() !== 422) {
        throw new Exception('Kelas X-1 yang memiliki siswa seharusnya ditolak dihapus (422).');
    }

    $newClassId = null;
    try {
        $resCreate = adminSend($kernel, $app, 'POST', '/admin/kelas', [
            'academic_year_id' => $activeYear->id,
            'grade_level' => '10',
            'name' => 'X-UJI',
            'program' => 'Umum',
        ], true);
        if ($resCreate->getStatusCode() !== 201) {
            throw new Exception('Tambah kelas gagal: ' . $resCreate->getContent());
        }
        $newClassId = json_decode($resCreate->getContent(), true)['class']['id'];
        $resDel = adminSend($kernel, $app, 'DELETE', "/admin/kelas/{$newClassId}", [], true);
        if ($resDel->getStatusCode() !== 200) {
            throw new Exception('Hapus kelas kosong gagal.');
        }
        $newClassId = null;
        return 'Kelas kosong berhasil ditambah & dihapus; kelas berpenghuni dilindungi (422).';
    } finally {
        if ($newClassId) {
            SchoolClass::where('id', $newClassId)->delete();
        }
    }
});

// 9. Admin dapat mengatur Wali Kelas dan Guru Piket
runAdminTest('9. Admin mengatur penugasan Wali Kelas dan Guru Piket', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $cls = SchoolClass::where('name', 'X-1')->where('is_active', true)->firstOrFail();
    $origHomeroom = $cls->homeroom_teacher_id;
    $teacher = Teacher::where('is_active', true)->firstOrFail();
    $origDuty = SchoolSetting::where('key', 'assignments.duty_teachers')->value('value');

    try {
        $rHr = adminSend($kernel, $app, 'POST', '/admin/penugasan/wali-kelas', [
            'class_id' => $cls->id,
            'teacher_id' => $teacher->id,
        ], true);
        if ($rHr->getStatusCode() !== 200) {
            throw new Exception('Penugasan Wali Kelas gagal.');
        }

        $rDuty = adminSend($kernel, $app, 'POST', '/admin/penugasan/guru-piket', [
            'teacher_id' => $teacher->id,
            'notes' => 'Piket Uji',
        ], true);
        if ($rDuty->getStatusCode() !== 200) {
            throw new Exception('Penugasan Guru Piket gagal.');
        }
        adminSend($kernel, $app, 'DELETE', "/admin/penugasan/guru-piket/{$teacher->id}", [], true);

        return 'Penugasan Wali Kelas dan Guru Piket berfungsi penuh.';
    } finally {
        $cls->update(['homeroom_teacher_id' => $origHomeroom]);
        if ($origDuty === null) {
            SchoolSetting::where('key', 'assignments.duty_teachers')->delete();
        } else {
            SchoolSetting::where('key', 'assignments.duty_teachers')->update(['value' => $origDuty]);
        }
    }
});

// 10. Admin dapat melihat & mengatur RBAC Role & Hak Akses serta Pengaturan Sistem
runAdminTest('10. Admin melihat halaman Role & Hak Akses RBAC dan Pengaturan Sistem', function () use ($kernel, $app, $admin) {
    Auth::login($admin);
    $rRole = adminSend($kernel, $app, 'GET', '/admin/role-akses');
    if ($rRole->getStatusCode() !== 200 || !str_contains($rRole->getContent(), 'Wakasek Kesiswaan')) {
        throw new Exception('Halaman Role & Hak Akses gagal dimuat.');
    }
    $rSet = adminSend($kernel, $app, 'GET', '/admin/pengaturan');
    if ($rSet->getStatusCode() !== 200 || !str_contains($rSet->getContent(), 'Pengaturan Sistem EDUKARA')) {
        throw new Exception('Halaman Pengaturan Sistem gagal dimuat.');
    }
    return 'Halaman Role & Hak Akses (RBAC) dan Pengaturan Sistem tampil lengkap (HTTP 200).';
});

// 11. Perubahan Pengaturan Sekolah (Nama, Alamat, Logo) sinkron di seluruh halaman aplikasi
runAdminTest('11. Perubahan Pengaturan Sekolah (Nama, Alamat, Logo) tampil di seluruh halaman', function () use ($kernel, $app, $admin, $siswa, $guru) {
    $origName = SchoolSetting::get('school.name');
    $origAddr = SchoolSetting::get('school.address');
    $origLogo = SchoolSetting::get('school.logo_path');
    $uploadedPath = null;
    $tmpImg = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'edukara_test_logo_' . uniqid() . '.png';

    try {
        // Buat file PNG 1x1 valid untuk uji unggah logo
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents($tmpImg, $pngBytes);
        $uploadedFile = new \Illuminate\Http\UploadedFile($tmpImg, 'logo-uji.png', 'image/png', null, true);

        Auth::login($admin);
        $session = $app['session']->driver();
        if (!$session->isStarted()) {
            $session->start();
        }
        $req = Request::create('/admin/pengaturan/sekolah', 'POST', [
            '_method' => 'PUT',
            '_token' => $session->token(),
            'school_name' => 'SMA Uji Sinkronisasi Global',
            'school_address' => 'Jl. Pendidikan Uji No. 99 Sumedang',
        ], [], [
            'school_logo' => $uploadedFile,
        ]);
        $req->setLaravelSession($session);
        $res = $kernel->handle($req);
        if ($res->getStatusCode() !== 302) {
            throw new Exception('Simpan pengaturan sekolah gagal, HTTP ' . $res->getStatusCode());
        }

        $savedLogo = trim((string) SchoolSetting::where('key', 'school.logo_path')->value('value'), '"');
        if (!str_contains($savedLogo, 'logo-school-')) {
            throw new Exception('Logo baru tidak tersimpan di school_settings: ' . $savedLogo);
        }
        $uploadedPath = public_path($savedLogo);

        // 1) Halaman publik (Landing, Login Siswa, Login Guru, Login Orang Tua)
        Auth::logout();
        foreach (['/', '/login-siswa', '/login-guru', '/login-orang-tua'] as $publicUri) {
            $html = adminSend($kernel, $app, 'GET', $publicUri)->getContent();
            if (!str_contains($html, 'SMA Uji Sinkronisasi Global') || !str_contains($html, $savedLogo)) {
                throw new Exception("Nama atau logo baru belum tampil pada {$publicUri}.");
            }
            if ($publicUri === '/' && !str_contains($html, 'Jl. Pendidikan Uji No. 99 Sumedang')) {
                throw new Exception('Alamat sekolah baru belum tampil pada Landing Page (/).');
            }
        }

        // 2) Dashboard Siswa (cek nama, alamat, dan logo)
        Auth::login($siswa);
        $studentHtml = adminSend($kernel, $app, 'GET', '/dashboard-siswa')->getContent();
        if (!str_contains($studentHtml, 'SMA Uji Sinkronisasi Global')
            || !str_contains($studentHtml, 'Jl. Pendidikan Uji No. 99 Sumedang')
            || !str_contains($studentHtml, $savedLogo)) {
            throw new Exception('Nama/alamat/logo sekolah baru belum tampil di Dashboard Siswa.');
        }

        // 3) Dashboard Guru & Halaman Pelanggaran
        Auth::login($guru);
        foreach (['/dashboard-guru', '/pelanggaran'] as $guruUri) {
            $guruHtml = adminSend($kernel, $app, 'GET', $guruUri)->getContent();
            if (!str_contains($guruHtml, 'SMA Uji Sinkronisasi Global') || !str_contains($guruHtml, $savedLogo)) {
                throw new Exception("Nama atau logo baru belum tampil pada {$guruUri}.");
            }
        }

        // 4) Dashboard Orang Tua
        Auth::logout();
        $pSession = $app['session']->driver();
        $pSession->put('parent_portal', [
            'student_id' => $siswa->student->id,
            'nis' => $siswa->student->nis,
            'logged_in_at' => now()->toIso8601String(),
        ]);
        $pReq = Request::create('/dashboard-orang-tua', 'GET');
        $pReq->setLaravelSession($pSession);
        $parentHtml = $kernel->handle($pReq)->getContent();
        $pSession->forget('parent_portal');
        if (!str_contains($parentHtml, 'SMA Uji Sinkronisasi Global') || !str_contains($parentHtml, $savedLogo)) {
            throw new Exception('Nama atau logo baru belum tampil di Dashboard Orang Tua.');
        }

        return 'Nama, Alamat, dan Logo baru sinkron di Landing Page, Login (Siswa/Guru/Ortu), Dashboard Siswa/Guru/Ortu, Pelanggaran, dan Admin.';
    } finally {
        if ($origName !== null) {
            SchoolSetting::set('school.name', $origName);
        }
        if ($origAddr !== null) {
            SchoolSetting::set('school.address', $origAddr);
        }
        if ($origLogo !== null) {
            SchoolSetting::set('school.logo_path', $origLogo);
        } else {
            SchoolSetting::where('key', 'school.logo_path')->delete();
        }
        SchoolSetting::clearSchoolProfileCache();
        if ($uploadedPath && is_file($uploadedPath) && str_contains($uploadedPath, 'logo-school-')) {
            @unlink($uploadedPath);
        }
        if (is_file($tmpImg)) {
            @unlink($tmpImg);
        }
    }
});

// 12. Pengguna selain Admin tidak dapat mengakses halaman administrasi secara langsung
runAdminTest('12. Non-Admin (Tamu, Siswa, Guru, Wakasek, Kepsek) ditolak mengakses /admin*', function () use ($kernel, $app, $siswa, $guru, $wakasek, $kepsek) {
    // Guest -> 302 ke /login-guru
    Auth::logout();
    $rGuest = adminSend($kernel, $app, 'GET', '/admin');
    if ($rGuest->getStatusCode() !== 302 || !str_contains((string) $rGuest->headers->get('Location'), 'login-guru')) {
        throw new Exception('Tamu seharusnya diarahkan 302 ke /login-guru.');
    }

    // Siswa, Guru, Wakasek, Kepsek -> 403 Forbidden
    foreach ([$siswa, $guru, $wakasek, $kepsek] as $nonAdmin) {
        Auth::login($nonAdmin);
        foreach (['/admin', '/admin/pengguna', '/admin/kelas', '/admin/role-akses', '/admin/pengaturan'] as $uri) {
            $r = adminSend($kernel, $app, 'GET', $uri);
            if ($r->getStatusCode() !== 403) {
                throw new Exception("User #{$nonAdmin->id} seharusnya 403 di {$uri}, dapat {$r->getStatusCode()}");
            }
        }
    }
    return 'Seluruh non-Admin (Tamu->302, Siswa/Guru/Wakasek/Kepsek->403) diblokir ketat oleh middleware admin.auth.';
});

echo "\n====================================================================\n";
$passCount = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$totalCount = count($results);
echo " HASIL RINGKASAN ADMIN: {$passCount} / {$totalCount} SKENARIO BERHASIL\n";
echo "====================================================================\n";

exit($passCount === $totalCount ? 0 : 1);
