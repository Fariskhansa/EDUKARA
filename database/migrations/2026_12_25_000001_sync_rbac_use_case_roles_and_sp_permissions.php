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

        // 1. Pastikan role resmi 'guru_bk' dan 'wali_kelas' tersedia
        $newRoles = [
            ['name' => 'guru_bk', 'display_name' => 'Guru BK'],
            ['name' => 'wali_kelas', 'display_name' => 'Wali Kelas'],
        ];

        foreach ($newRoles as $roleSpec) {
            if (!DB::table('roles')->where('name', $roleSpec['name'])->exists()) {
                DB::table('roles')->insert([
                    'name' => $roleSpec['name'],
                    'display_name' => $roleSpec['display_name'],
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Pastikan permission Surat Peringatan (SP) 3 tingkat tersedia
        $spPermissions = [
            [
                'name' => 'warning.view',
                'display_name' => 'Melihat daftar Surat Peringatan (SP)',
                'module' => 'warning',
            ],
            [
                'name' => 'warning.issue_sp1',
                'display_name' => 'Menerbitkan SP 1 (SP Wali Kelas)',
                'module' => 'warning',
            ],
            [
                'name' => 'warning.issue_sp2',
                'display_name' => 'Menerbitkan SP 2 (SP Kesiswaan)',
                'module' => 'warning',
            ],
            [
                'name' => 'warning.issue_sp3',
                'display_name' => 'Menerbitkan SP 3 (SP Kepala Sekolah)',
                'module' => 'warning',
            ],
        ];

        foreach ($spPermissions as $perm) {
            $exists = DB::table('permissions')->where('name', $perm['name'])->exists();
            if (!$exists) {
                DB::table('permissions')->insert([
                    'name' => $perm['name'],
                    'display_name' => $perm['display_name'],
                    'module' => $perm['module'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('permissions')
                    ->where('name', $perm['name'])
                    ->update([
                        'display_name' => $perm['display_name'],
                        'module' => $perm['module'],
                        'updated_at' => $now,
                    ]);
            }
        }

        // 3. Sinkronkan matriks role -> permission sesuai Use Case Diagram terbaru
        $roleIds = DB::table('roles')->pluck('id', 'name');
        $permIds = DB::table('permissions')->pluck('id', 'name');

        $matrix = [
            'guru' => [
                'attendance.view_all',
                'attendance.validate',
                'attendance.revise_decision',
                'report.view',
                'report.export',
            ],
            'wali_kelas' => [
                'warning.view',
                'warning.issue_sp1',
            ],
            'guru_bk' => [
                'violation.view',
                'violation.create',
                'violation.manage_categories',
                'report.view',
                'report.export',
                'dashboard.school',
                'warning.view',
                'warning.issue_sp2',
            ],
            'wakasek_kesiswaan' => [
                'violation.view',
                'violation.create',
                'violation.manage_categories',
                'report.view',
                'report.export',
                'dashboard.school',
                'warning.view',
                'warning.issue_sp2',
            ],
            'kepala_sekolah' => [
                'warning.view',
                'warning.issue_sp3',
                'audit.view',
            ],
            'wakasek_kurikulum' => [
                'attendance.view_all',
                'report.view',
                'report.export',
                'dashboard.school',
                'violation.view',
            ],
            'pj_siswa' => [
                'attendance.class_submit',
                'attendance.view_own',
                'violation.view_own',
                'master.students_class_import',
            ],
            'siswa' => [
                'attendance.view_own',
                'violation.view_own',
            ],
            'orang_tua' => [
                'child.view',
                'violation.view_child',
            ],
            'admin_sistem' => [
                'user.manage',
                'role.manage',
                'master.academic',
                'master.students',
                'master.teachers',
                'master.guardians',
                'settings.manage',
                'audit.view',
            ],
        ];

        foreach ($matrix as $roleName => $allowedPerms) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) {
                continue;
            }

            DB::table('permission_role')->where('role_id', $roleId)->delete();

            foreach ($allowedPerms as $permName) {
                $permId = $permIds[$permName] ?? null;
                if (!$permId) {
                    continue;
                }
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permId,
                ]);
            }
        }

        // 4. Auto-sync guru yang sedang menjabat Wali Kelas aktif agar memiliki role 'wali_kelas'
        $waliKelasRoleId = $roleIds['wali_kelas'] ?? null;
        if ($waliKelasRoleId && Schema::hasTable('classes') && Schema::hasTable('teachers') && Schema::hasTable('role_user')) {
            $homeroomUserIds = DB::table('classes')
                ->join('teachers', 'teachers.id', '=', 'classes.homeroom_teacher_id')
                ->where('classes.is_active', true)
                ->whereNotNull('teachers.user_id')
                ->pluck('teachers.user_id')
                ->unique()
                ->all();

            foreach ($homeroomUserIds as $uid) {
                DB::table('role_user')->insertOrIgnore([
                    'user_id' => (int) $uid,
                    'role_id' => (int) $waliKelasRoleId,
                    'assigned_by' => null,
                    'assigned_at' => $now,
                ]);
            }
        }

        // 5. Migrasi SP lama 'sp_bk' menjadi 'sp_kesiswaan' (SP 2) & perketat enum menjadi 3 tingkat SP
        if (Schema::hasTable('student_warning_letters')) {
            DB::table('student_warning_letters')
                ->where('sp_type', 'sp_bk')
                ->update(['sp_type' => 'sp_kesiswaan', 'updated_at' => $now]);

            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE student_warning_letters MODIFY sp_type ENUM('sp_wali_kelas', 'sp_kesiswaan', 'sp_kepala_sekolah') NOT NULL");
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('student_warning_letters')) {
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE student_warning_letters MODIFY sp_type ENUM('sp_wali_kelas', 'sp_bk', 'sp_kesiswaan', 'sp_kepala_sekolah') NOT NULL");
            }
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('permission_role')) {
            $spPermIds = DB::table('permissions')
                ->whereIn('name', ['warning.view', 'warning.issue_sp1', 'warning.issue_sp2', 'warning.issue_sp3'])
                ->pluck('id');
            if ($spPermIds->isNotEmpty()) {
                DB::table('permission_role')->whereIn('permission_id', $spPermIds)->delete();
                DB::table('permissions')->whereIn('id', $spPermIds)->delete();
            }
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_user')) {
            $newRoleIds = DB::table('roles')->whereIn('name', ['guru_bk', 'wali_kelas'])->pluck('id');
            if ($newRoleIds->isNotEmpty()) {
                DB::table('permission_role')->whereIn('role_id', $newRoleIds)->delete();
                DB::table('role_user')->whereIn('role_id', $newRoleIds)->delete();
                DB::table('roles')->whereIn('id', $newRoleIds)->delete();
            }
        }
    }
};
