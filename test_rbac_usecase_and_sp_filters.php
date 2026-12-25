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
use App\Models\Permission;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentViolation;
use App\Models\StudentWarningLetter;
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
echo " UJI RBAC USE CASE BARU, SP 3 TINGKAT, & FILTER PELANGGARAN BULAN/ANGKATAN\n";
echo "====================================================================\n\n";

$results = [];

function runRbacTest(string $name, callable $callback): void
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

function sendReq($kernel, $app, string $method, string $uri, array $data = [], array $headers = [])
{
    $session = $app['session']->driver();
    if (!$session->isStarted()) {
        $session->start();
    }
    if (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $data['_token'] = $session->token();
    }
    $req = Request::create($uri, $method, $data, [], [], array_merge(['HTTP_ACCEPT' => 'application/json'], $headers));
    $req->setLaravelSession($session);
    return $kernel->handle($req);
}

function sendHtmlReq($kernel, $app, string $uri)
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

$createdUserIds = [];
$createdTeacherIds = [];
$createdStudentIds = [];
$createdClassIds = [];
$createdWarningIds = [];
$createdViolationIds = [];
$createdCategoryId = null;

try {
    $mkTeacherUser = function (string $label, array $roleNames, string $nip) use (&$createdUserIds, &$createdTeacherIds) {
        $u = User::create([
            'name' => $label,
            'username' => 'rbac_' . uniqid(),
            'password' => Hash::make('situraja123'),
            'is_active' => true,
        ]);
        $createdUserIds[] = $u->id;
        foreach ($roleNames as $rn) {
            $rid = Role::where('name', $rn)->value('id');
            if (!$rid) {
                throw new Exception("Role '{$rn}' tidak ditemukan di tabel roles.");
            }
            $u->roles()->attach($rid, ['assigned_by' => null, 'assigned_at' => now()]);
        }
        $t = Teacher::create([
            'user_id' => $u->id,
            'nip' => $nip,
            'full_name' => $label,
            'is_active' => true,
        ]);
        $createdTeacherIds[] = $t->id;
        return [$u, $t];
    };

    [$guruUser, $guruTeacher] = $mkTeacherUser('Guru Biasa Uji', ['guru'], '199401012025011001');
    [$waliUser, $waliTeacher] = $mkTeacherUser('Wali Kelas Uji', ['wali_kelas'], '199401012025011002');
    [$bkUser, $bkTeacher] = $mkTeacherUser('Guru BK Uji', ['guru_bk'], '199401012025011003');
    [$wakasekUser, $wakasekTeacher] = $mkTeacherUser('Wakasek Uji', ['wakasek_kesiswaan'], '199401012025011004');
    [$kepsekUser, $kepsekTeacher] = $mkTeacherUser('Kepsek Uji', ['kepala_sekolah'], '199401012025011005');

    $adminUser = User::create([
        'name' => 'Admin RBAC Uji',
        'username' => 'adm_rbac_' . uniqid(),
        'password' => Hash::make('admin123'),
        'is_active' => true,
    ]);
    $createdUserIds[] = $adminUser->id;
    $adminRoleId = Role::where('name', 'admin_sistem')->value('id');
    $adminUser->roles()->attach($adminRoleId, ['assigned_by' => null, 'assigned_at' => now()]);

    // Kelas A (grade 10, wali = $waliTeacher) dan Kelas B (grade 11, wali = $guruTeacher)
    $cls10 = SchoolClass::create([
        'academic_year_id' => $activeYear->id,
        'name' => 'X-RBAC-10',
        'grade_level' => 10,
        'program' => 'Umum',
        'homeroom_teacher_id' => $waliTeacher->id,
        'is_active' => true,
    ]);
    $createdClassIds[] = $cls10->id;

    $cls11 = SchoolClass::create([
        'academic_year_id' => $activeYear->id,
        'name' => 'XI-RBAC-11',
        'grade_level' => 11,
        'program' => 'IPA',
        'homeroom_teacher_id' => null,
        'is_active' => true,
    ]);
    $createdClassIds[] = $cls11->id;

    $siswaRoleId = Role::where('name', 'siswa')->value('id');
    $mkStudent = function (string $nis, string $name, SchoolClass $cls) use (&$createdUserIds, &$createdStudentIds, $siswaRoleId, $activeYear) {
        $u = User::create(['name' => $name, 'password' => null, 'is_active' => true]);
        $createdUserIds[] = $u->id;
        $u->roles()->attach($siswaRoleId, ['assigned_by' => null, 'assigned_at' => now()]);
        $s = Student::create(['user_id' => $u->id, 'nis' => $nis, 'full_name' => $name, 'gender' => 'L', 'status' => 'aktif']);
        $createdStudentIds[] = $s->id;
        ClassEnrollment::create(['student_id' => $s->id, 'class_id' => $cls->id, 'academic_year_id' => $activeYear->id, 'enrolled_at' => '2026-07-13']);
        return $s;
    };

    $st10 = $mkStudent('9900101', 'Siswa Kelas X RBAC', $cls10);
    $st11 = $mkStudent('9900201', 'Siswa Kelas XI RBAC', $cls11);

    // Kategori & 2 pelanggaran uji (bulan berbeda & angkatan berbeda)
    $cat = ViolationCategory::create([
        'code' => 'RBAC_V_' . strtoupper(Str::random(4)),
        'name' => 'Pelanggaran Uji RBAC Filter',
        'description' => 'Uji filter angkatan & bulan',
        'default_points' => 15,
        'severity' => 'sedang',
        'is_active' => true,
    ]);
    $createdCategoryId = $cat->id;

    $v10 = StudentViolation::create([
        'student_id' => $st10->id,
        'class_id' => $cls10->id,
        'violation_category_id' => $cat->id,
        'points' => 15,
        'occurred_at' => Carbon::parse('2026-09-10 09:00:00', 'Asia/Jakarta'),
        'description' => 'RBAC_V_G10_SEP',
        'reported_by' => $bkUser->id,
        'status' => 'recorded',
    ]);
    $createdViolationIds[] = $v10->id;

    $v11 = StudentViolation::create([
        'student_id' => $st11->id,
        'class_id' => $cls11->id,
        'violation_category_id' => $cat->id,
        'points' => 25,
        'occurred_at' => Carbon::parse('2026-10-12 09:00:00', 'Asia/Jakarta'),
        'description' => 'RBAC_V_G11_OCT',
        'reported_by' => $bkUser->id,
        'status' => 'recorded',
    ]);
    $createdViolationIds[] = $v11->id;

    // 1. Cek matriks role & permission di DB
    runRbacTest('1. Migrasi membuat role guru_bk, wali_kelas, & permission warning.issue_sp1..3 sesuai matriks', function () {
        foreach (['guru_bk', 'wali_kelas', 'guru', 'wakasek_kesiswaan', 'kepala_sekolah'] as $rn) {
            if (!Role::where('name', $rn)->exists()) {
                throw new Exception("Role {$rn} belum tersedia.");
            }
        }
        foreach (['warning.view', 'warning.issue_sp1', 'warning.issue_sp2', 'warning.issue_sp3'] as $pn) {
            if (!Permission::where('name', $pn)->exists()) {
                throw new Exception("Permission {$pn} belum tersedia.");
            }
        }
        $types = StudentWarningLetter::TYPES;
        if (count($types) !== 3 || isset($types['sp_bk'])) {
            throw new Exception('StudentWarningLetter::TYPES harus tepat 3 jenis tanpa sp_bk.');
        }
        return 'Role guru_bk & wali_kelas aktif, 4 permission warning.* tersedia, dan TYPES tepat 3 tingkat (SP 1, SP 2, SP 3).';
    });

    // 2. Guru biasa: hanya Presensi & Peringkat Kelas; 403 di Pelanggaran & SP
    runRbacTest('2. Guru biasa akses /dashboard-guru (200), tidak melihat tab Pelanggaran/SP, 403 di Pelanggaran & SP', function () use ($kernel, $app, $guruUser) {
        Auth::login($guruUser);
        $dash = sendHtmlReq($kernel, $app, '/dashboard-guru');
        if ($dash->getStatusCode() !== 200) {
            throw new Exception('/dashboard-guru HTTP ' . $dash->getStatusCode());
        }
        $html = $dash->getContent();
        if (!str_contains($html, 'Monitoring Absensi') || !str_contains($html, 'Peringkat &amp; Grafik Kelas')) {
            throw new Exception('Tab Monitoring Absensi / Peringkat tidak muncul untuk Guru.');
        }
        if (str_contains($html, '/dashboard-guru/pelanggaran') || str_contains($html, '/dashboard-guru/sp')) {
            throw new Exception('Tab Pelanggaran / SP seharusnya disembunyikan untuk Guru biasa.');
        }
        $viol = sendHtmlReq($kernel, $app, '/dashboard-guru/pelanggaran');
        $sp = sendHtmlReq($kernel, $app, '/dashboard-guru/sp');
        if ($viol->getStatusCode() !== 403 || $sp->getStatusCode() !== 403) {
            throw new Exception("Guru biasa tidak diblokir: pelanggaran={$viol->getStatusCode()}, sp={$sp->getStatusCode()}");
        }
        return 'Guru biasa hanya mengakses presensi & peringkat kelas (pelanggaran=403, sp=403).';
    });

    // 3. Wali Kelas: redirect dari /dashboard-guru ke /dashboard-guru/sp, hanya SP 1 kelas perwalian
    runRbacTest('3. Wali Kelas hanya berwenang SP 1 (sp_wali_kelas) untuk kelas perwaliannya & ditolak SP 2/3/kelas lain', function () use ($kernel, $app, $waliUser, $st10, $st11, &$createdWarningIds) {
        Auth::login($waliUser);

        $redir = sendHtmlReq($kernel, $app, '/dashboard-guru');
        if (!$redir->isRedirect() || !str_contains($redir->headers->get('Location', ''), '/dashboard-guru/sp')) {
            throw new Exception('Wali Kelas tidak di-redirect ke /dashboard-guru/sp dari /dashboard-guru.');
        }

        // Valid: SP 1 untuk siswa kelas perwalian ($st10)
        $ok = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st10->id,
            'sp_type' => 'sp_wali_kelas',
            'issued_date' => '2026-10-15',
            'reason' => 'Uji SP 1 Wali Kelas',
        ]);
        if ($ok->getStatusCode() !== 201) {
            throw new Exception('SP 1 valid gagal: HTTP ' . $ok->getStatusCode() . ' ' . $ok->getContent());
        }
        $json = json_decode($ok->getContent(), true);
        if (!empty($json['warning_letter']['id'])) {
            $createdWarningIds[] = (int) $json['warning_letter']['id'];
        }

        // Invalid: SP 2 & SP 3 -> 422 validation error
        $deny2 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st10->id,
            'sp_type' => 'sp_kesiswaan',
            'issued_date' => '2026-10-15',
            'reason' => 'Coba SP 2',
        ]);
        $deny3 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st10->id,
            'sp_type' => 'sp_kepala_sekolah',
            'issued_date' => '2026-10-15',
            'reason' => 'Coba SP 3',
        ]);
        if ($deny2->getStatusCode() !== 422 || $deny3->getStatusCode() !== 422) {
            throw new Exception("SP 2/3 seharusnya 422: sp2={$deny2->getStatusCode()}, sp3={$deny3->getStatusCode()}");
        }

        // Invalid: SP 1 untuk siswa kelas lain ($st11) -> 403
        $denyOther = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st11->id,
            'sp_type' => 'sp_wali_kelas',
            'issued_date' => '2026-10-15',
            'reason' => 'Coba SP 1 kelas lain',
        ]);
        if ($denyOther->getStatusCode() !== 403) {
            throw new Exception("SP 1 untuk kelas lain seharusnya 403, dapat {$denyOther->getStatusCode()}");
        }

        return 'Wali Kelas berhasil SP 1 kelas sendiri (201), ditolak SP 2/3 (422) dan kelas lain (403).';
    });

    // 4. Guru BK & Wakasek Kesiswaan: akses Pelanggaran + Jenis Pelanggaran + filter Angkatan & Bulan + Export + SP 2 only
    runRbacTest('4. Guru BK & Wakasek Kesiswaan akses Pelanggaran/Jenis, filter angkatan & bulan + export, dan hanya SP 2', function () use ($kernel, $app, $bkUser, $wakasekUser, $st10, &$createdWarningIds) {
        foreach ([$bkUser, $wakasekUser] as $actor) {
            Auth::login($actor);

            $violPage = sendHtmlReq($kernel, $app, '/dashboard-guru/pelanggaran?v_grade_level=10&v_month=2026-09');
            if ($violPage->getStatusCode() !== 200) {
                throw new Exception("{$actor->name} gagal buka pelanggaran: HTTP " . $violPage->getStatusCode());
            }
            $html = $violPage->getContent();
            if (!str_contains($html, 'RBAC_V_G10_SEP') || str_contains($html, 'RBAC_V_G11_OCT')) {
                throw new Exception("Filter angkatan 10 + bulan 2026-09 tidak akurat untuk {$actor->name}.");
            }

            $jenisPage = sendHtmlReq($kernel, $app, '/dashboard-guru/pelanggaran?v_tab=jenis');
            if ($jenisPage->getStatusCode() !== 200 || !str_contains($jenisPage->getContent(), 'Tambah Jenis Pelanggaran')) {
                throw new Exception("Tab Kelola Jenis Pelanggaran tidak terbuka untuk {$actor->name}.");
            }

            $expRes = sendHtmlReq($kernel, $app, '/pelanggaran/laporan/export?grade_level=11&month=2026-10');
            if ($expRes->getStatusCode() !== 200 || !str_starts_with($expRes->getContent(), "PK\x03\x04")) {
                throw new Exception("Export Excel pelanggaran gagal untuk {$actor->name}: HTTP " . $expRes->getStatusCode());
            }
            $disp = $expRes->headers->get('Content-Disposition', '');
            if (!str_contains($disp, 'Angkatan_XI') || !str_contains($disp, 'Oktober_2026')) {
                throw new Exception("Nama file Excel tidak memuat filter Angkatan_XI & Oktober_2026: {$disp}");
            }

            // SP 2 valid
            $ok2 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
                'student_id' => $st10->id,
                'sp_type' => 'sp_kesiswaan',
                'issued_date' => '2026-10-16',
                'reason' => "Uji SP 2 oleh {$actor->name}",
            ]);
            if ($ok2->getStatusCode() !== 201) {
                throw new Exception("SP 2 gagal untuk {$actor->name}: HTTP " . $ok2->getStatusCode());
            }
            $j2 = json_decode($ok2->getContent(), true);
            if (!empty($j2['warning_letter']['id'])) {
                $createdWarningIds[] = (int) $j2['warning_letter']['id'];
            }

            // SP 1 & SP 3 ditolak
            $d1 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
                'student_id' => $st10->id,
                'sp_type' => 'sp_wali_kelas',
                'issued_date' => '2026-10-16',
                'reason' => 'Coba SP 1',
            ]);
            $d3 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
                'student_id' => $st10->id,
                'sp_type' => 'sp_kepala_sekolah',
                'issued_date' => '2026-10-16',
                'reason' => 'Coba SP 3',
            ]);
            if ($d1->getStatusCode() !== 422 || $d3->getStatusCode() !== 422) {
                throw new Exception("SP 1/3 seharusnya ditolak (422) untuk {$actor->name}: sp1={$d1->getStatusCode()}, sp3={$d3->getStatusCode()}");
            }
        }
        return 'Guru BK & Wakasek Kesiswaan lolos filter Angkatan/Bulan, Export .xlsx, Kelola Kategori, SP 2 (201), & blokir SP 1/3 (422).';
    });

    // 5. Kepala Sekolah: redirect ke SP, hanya SP 3
    runRbacTest('5. Kepala Sekolah di-redirect ke /dashboard-guru/sp, hanya berwenang SP 3 (sp_kepala_sekolah)', function () use ($kernel, $app, $kepsekUser, $st10, &$createdWarningIds) {
        Auth::login($kepsekUser);

        $redir = sendHtmlReq($kernel, $app, '/dashboard-guru');
        if (!$redir->isRedirect() || !str_contains($redir->headers->get('Location', ''), '/dashboard-guru/sp')) {
            throw new Exception('Kepala Sekolah tidak di-redirect ke /dashboard-guru/sp.');
        }

        $ok3 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st10->id,
            'sp_type' => 'sp_kepala_sekolah',
            'issued_date' => '2026-10-17',
            'reason' => 'Uji SP 3 Kepala Sekolah',
        ]);
        if ($ok3->getStatusCode() !== 201) {
            throw new Exception('SP 3 gagal: HTTP ' . $ok3->getStatusCode());
        }
        $j3 = json_decode($ok3->getContent(), true);
        if (!empty($j3['warning_letter']['id'])) {
            $createdWarningIds[] = (int) $j3['warning_letter']['id'];
        }

        $d1 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st10->id,
            'sp_type' => 'sp_wali_kelas',
            'issued_date' => '2026-10-17',
            'reason' => 'Coba SP 1',
        ]);
        $d2 = sendReq($kernel, $app, 'POST', '/dashboard-guru/sp', [
            'student_id' => $st10->id,
            'sp_type' => 'sp_kesiswaan',
            'issued_date' => '2026-10-17',
            'reason' => 'Coba SP 2',
        ]);
        if ($d1->getStatusCode() !== 422 || $d2->getStatusCode() !== 422) {
            throw new Exception("SP 1/2 seharusnya ditolak (422): sp1={$d1->getStatusCode()}, sp2={$d2->getStatusCode()}");
        }
        return 'Kepala Sekolah berhasil SP 3 (201) & ditolak SP 1/2 (422).';
    });

    // 6. Admin: Import Excel siswa tetap ada + assignHomeroom auto-sync role wali_kelas
    runRbacTest('6. Admin tetap bisa akses template Import Excel Siswa & assignHomeroom menyinkronkan role wali_kelas', function () use ($kernel, $app, $adminUser, $cls11, $guruUser, $guruTeacher) {
        Auth::login($adminUser);

        $tpl = sendHtmlReq($kernel, $app, '/admin/siswa/template-excel');
        if ($tpl->getStatusCode() !== 200) {
            throw new Exception('Template Import Excel Siswa Admin gagal: HTTP ' . $tpl->getStatusCode());
        }

        $assign = sendReq($kernel, $app, 'POST', '/admin/penugasan/wali-kelas', [
            'class_id' => $cls11->id,
            'teacher_id' => $guruTeacher->id,
        ]);
        if ($assign->getStatusCode() !== 200) {
            throw new Exception('assignHomeroom gagal: HTTP ' . $assign->getStatusCode());
        }
        if (!$guruUser->fresh()->hasRole('wali_kelas')) {
            throw new Exception('assignHomeroom tidak menyinkronkan role wali_kelas ke guru yang ditunjuk.');
        }

        // Kosongkan kembali -> detach role wali_kelas
        $unassign = sendReq($kernel, $app, 'POST', '/admin/penugasan/wali-kelas', [
            'class_id' => $cls11->id,
            'teacher_id' => null,
        ]);
        if ($unassign->getStatusCode() !== 200) {
            throw new Exception('unassign homeroom gagal: HTTP ' . $unassign->getStatusCode());
        }
        if ($guruUser->fresh()->hasRole('wali_kelas')) {
            throw new Exception('Role wali_kelas tidak dicabut saat penugasan wali kelas dikosongkan.');
        }

        return 'Template Excel Siswa Admin aktif (200) & assignHomeroom otomatis attach/detach role wali_kelas.';
    });
} finally {
    if (!empty($createdWarningIds)) {
        StudentWarningLetter::whereIn('id', $createdWarningIds)->delete();
    }
    if (!empty($createdViolationIds)) {
        StudentViolation::whereIn('id', $createdViolationIds)->delete();
    }
    if ($createdCategoryId !== null) {
        ViolationCategory::where('id', $createdCategoryId)->delete();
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
        ActivityLog::whereIn('user_id', $createdUserIds)->delete();
        DB::table('role_user')->whereIn('user_id', $createdUserIds)->delete();
        User::withTrashed()->whereIn('id', $createdUserIds)->forceDelete();
    }
}

$passed = count(array_filter($results, fn ($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\n--------------------------------------------------------------------\n";
echo " HASIL AKHIR RBAC USE CASE, SP 3 TINGKAT & FILTER: {$passed} / {$total} PASS\n";
echo "--------------------------------------------------------------------\n";

exit($passed === $total ? 0 : 1);
