<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('permission_role')) {
            return;
        }

        $now = now();

        // 1. Pastikan role resmi 'pj_siswa' tersedia
        $pjRoleId = DB::table('roles')->where('name', 'pj_siswa')->value('id');
        if (!$pjRoleId) {
            $pjRoleId = DB::table('roles')->insertGetId([
                'name' => 'pj_siswa',
                'display_name' => 'PJ Siswa',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 2. Pastikan permission baru untuk PJ Siswa tersedia (simpan 'attendance.submit' agar bisa diaktifkan kembali kapan saja)
        $newPermissions = [
            [
                'name' => 'attendance.class_submit',
                'display_name' => 'Mencatat presensi kehadiran kelas',
                'module' => 'attendance',
            ],
            [
                'name' => 'master.students_class_import',
                'display_name' => 'Mengimpor data siswa kelas sendiri',
                'module' => 'master',
            ],
        ];

        foreach ($newPermissions as $perm) {
            $exists = DB::table('permissions')->where('name', $perm['name'])->exists();
            if (!$exists) {
                DB::table('permissions')->insert([
                    'name' => $perm['name'],
                    'display_name' => $perm['display_name'],
                    'module' => $perm['module'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $permIds = DB::table('permissions')->pluck('id', 'name');
        $siswaRoleId = DB::table('roles')->where('name', 'siswa')->value('id');

        // 3. Perbarui matriks permission role 'siswa' menjadi monitoring-only (hapus attendance.submit dari role siswa, bukan dari tabel permissions)
        if ($siswaRoleId) {
            DB::table('permission_role')->where('role_id', $siswaRoleId)->delete();
            foreach (['attendance.view_own', 'violation.view_own'] as $permName) {
                if (isset($permIds[$permName])) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => $siswaRoleId,
                        'permission_id' => $permIds[$permName],
                    ]);
                }
            }
        }

        // 4. Sinkronkan matriks permission role 'pj_siswa'
        DB::table('permission_role')->where('role_id', $pjRoleId)->delete();
        foreach (['attendance.class_submit', 'attendance.view_own', 'violation.view_own', 'master.students_class_import'] as $permName) {
            if (isset($permIds[$permName])) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $pjRoleId,
                    'permission_id' => $permIds[$permName],
                ]);
            }
        }

        // 5. Sinkronkan class_officers (position = 'pj_kelas') yang sudah ada agar user siswanya memiliki role 'pj_siswa'
        if (Schema::hasTable('class_officers') && Schema::hasTable('students') && Schema::hasTable('role_user')) {
            $pjUserIds = DB::table('class_officers')
                ->join('students', 'students.id', '=', 'class_officers.student_id')
                ->where('class_officers.position', 'pj_kelas')
                ->whereNotNull('students.user_id')
                ->pluck('students.user_id')
                ->unique()
                ->all();

            foreach ($pjUserIds as $uid) {
                DB::table('role_user')->insertOrIgnore([
                    'user_id' => (int) $uid,
                    'role_id' => (int) $pjRoleId,
                    'assigned_by' => null,
                    'assigned_at' => $now,
                ]);
            }
        }

        // 6. Simpan flag konfigurasi agar absensi mandiri GPS siswa bisa diaktifkan kembali sewaktu-waktu
        if (Schema::hasTable('school_settings')) {
            $existsSetting = DB::table('school_settings')->where('key', 'attendance.self_checkin_enabled')->exists();
            if (!$existsSetting) {
                DB::table('school_settings')->insert([
                    'key' => 'attendance.self_checkin_enabled',
                    'value' => json_encode(false),
                    'description' => 'Aktifkan/nonaktifkan absensi mandiri GPS siswa (default nonaktif karena absensi dicatat oleh PJ Siswa)',
                    'is_dummy_value' => false,
                    'updated_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('permission_role')) {
            return;
        }

        $siswaRoleId = DB::table('roles')->where('name', 'siswa')->value('id');
        $submitPermId = DB::table('permissions')->where('name', 'attendance.submit')->value('id');

        if ($siswaRoleId && $submitPermId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $siswaRoleId,
                'permission_id' => $submitPermId,
            ]);
        }

        $pjRoleId = DB::table('roles')->where('name', 'pj_siswa')->value('id');
        if ($pjRoleId) {
            DB::table('permission_role')->where('role_id', $pjRoleId)->delete();
            if (Schema::hasTable('role_user')) {
                DB::table('role_user')->where('role_id', $pjRoleId)->delete();
            }
            DB::table('roles')->where('id', $pjRoleId)->delete();
        }

        $newPermIds = DB::table('permissions')
            ->whereIn('name', ['attendance.class_submit', 'master.students_class_import'])
            ->pluck('id');
        if ($newPermIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $newPermIds)->delete();
            DB::table('permissions')->whereIn('id', $newPermIds)->delete();
        }

        if (Schema::hasTable('school_settings')) {
            DB::table('school_settings')->where('key', 'attendance.self_checkin_enabled')->delete();
        }
    }
};
