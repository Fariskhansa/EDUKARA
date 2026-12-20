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

        // 1. Hapus permission lama yang fiturnya tidak ada di EDUKARA
        $unusedPermissions = [
            'eagenda.access',
            'attendance.photo.view',
            'session.manage',
            'teacher_data.view',
            'guardian.verify',
            'qr.manage',
        ];

        $unusedIds = DB::table('permissions')
            ->whereIn('name', $unusedPermissions)
            ->orWhereIn('module', ['e_agenda', 'qr'])
            ->pluck('id');

        if ($unusedIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $unusedIds)->delete();
            DB::table('permissions')->whereIn('id', $unusedIds)->delete();
        }

        // 2. Pastikan seluruh role resmi tersedia
        if (!DB::table('roles')->where('name', 'wakasek_kesiswaan')->exists()) {
            DB::table('roles')->insert([
                'name' => 'wakasek_kesiswaan',
                'display_name' => 'Wakasek Kesiswaan',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 3. Perbarui label display_name permission agar sesuai dengan fitur aktual
        $labelUpdates = [
            'attendance.view_all' => 'Melihat seluruh presensi siswa',
            'attendance.validate' => 'Memeriksa & memvalidasi presensi siswa',
            'attendance.revise_decision' => 'Mengoreksi status presensi siswa',
            'violation.create' => 'Mencatat pelanggaran siswa',
            'child.view' => 'Melihat data & presensi anak terhubung',
            'dashboard.school' => 'Melihat dashboard analitik kesiswaan',
            'master.academic' => 'Kelola tahun ajaran, kelas, dan penugasan',
            'master.guardians' => 'Kelola data orang tua & relasi siswa',
            'role.manage' => 'Kelola role & hak akses',
            'audit.view' => 'Melihat log aktivitas sistem',
        ];

        foreach ($labelUpdates as $permName => $displayName) {
            DB::table('permissions')
                ->where('name', $permName)
                ->update(['display_name' => $displayName, 'updated_at' => $now]);
        }

        // 4. Sinkronisasi matriks hak akses resmi untuk setiap role (bersihkan izin nyasar)
        $roleIds = DB::table('roles')->pluck('id', 'name');
        $permIds = DB::table('permissions')->pluck('id', 'name');

        $cleanMatrix = [
            'siswa' => [
                'attendance.submit',
                'attendance.view_own',
                'violation.view_own',
            ],
            'orang_tua' => [
                'child.view',
                'violation.view_child',
            ],
            'guru' => [
                'attendance.view_all',
                'attendance.validate',
                'attendance.revise_decision',
                'report.view',
                'report.export',
                'violation.view',
                'violation.create',
            ],
            'wakasek_kesiswaan' => [
                'attendance.view_all',
                'report.view',
                'report.export',
                'dashboard.school',
                'violation.view',
                'violation.create',
                'violation.manage_categories',
            ],
            'wakasek_kurikulum' => [
                'attendance.view_all',
                'report.view',
                'report.export',
                'dashboard.school',
                'violation.view',
            ],
            'kepala_sekolah' => [
                'attendance.view_all',
                'report.view',
                'report.export',
                'dashboard.school',
                'violation.view',
                'audit.view',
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

        foreach ($cleanMatrix as $roleName => $allowedPermNames) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) {
                continue;
            }

            // Reset izin role lalu pasang tepat sesuai matriks bersih
            DB::table('permission_role')->where('role_id', $roleId)->delete();

            foreach ($allowedPermNames as $permName) {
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

        // 5. Pastikan akun Wakasek bawaan (user #3) memiliki role wakasek_kesiswaan
        $wakasekKesiswaanId = $roleIds['wakasek_kesiswaan'] ?? null;
        if ($wakasekKesiswaanId && Schema::hasTable('role_user')) {
            $wakasekUser = DB::table('users')->where('id', 3)->whereNull('deleted_at')->first();
            if ($wakasekUser) {
                DB::table('role_user')->insertOrIgnore([
                    'user_id' => 3,
                    'role_id' => $wakasekKesiswaanId,
                    'assigned_by' => 1,
                    'assigned_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Pembersihan RBAC bersifat deterministik & aman, tidak perlu mengembalikan permission usang
    }
};
