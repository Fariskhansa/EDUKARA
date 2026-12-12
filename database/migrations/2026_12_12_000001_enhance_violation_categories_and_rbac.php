<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('violation_categories', 'description')) {
            Schema::table('violation_categories', function (Blueprint $table) {
                $table->text('description')->nullable()->after('name');
            });
        }

        // Indeks untuk mempercepat filter laporan & analitik pelanggaran
        $indexes = collect(DB::select("SHOW INDEX FROM student_violations WHERE Key_name = 'sv_status_occurred_idx'"));
        if ($indexes->isEmpty()) {
            Schema::table('student_violations', function (Blueprint $table) {
                $table->index(['status', 'occurred_at'], 'sv_status_occurred_idx');
            });
        }

        $classDateIdx = collect(DB::select("SHOW INDEX FROM student_violations WHERE Key_name = 'sv_class_status_occurred_idx'"));
        if ($classDateIdx->isEmpty()) {
            Schema::table('student_violations', function (Blueprint $table) {
                $table->index(['class_id', 'status', 'occurred_at'], 'sv_class_status_occurred_idx');
            });
        }

        $now = now();

        // Pastikan role wakasek_kesiswaan tersedia tanpa mengubah penugasan role user yang sudah ada
        if (!DB::table('roles')->where('name', 'wakasek_kesiswaan')->exists()) {
            DB::table('roles')->insert([
                'name' => 'wakasek_kesiswaan',
                'display_name' => 'Wakasek Kesiswaan',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Pastikan permission pelanggaran & laporan tersedia
        $permissionsToEnsure = [
            [
                'name' => 'violation.view',
                'module' => 'pelanggaran',
                'display_name' => 'Melihat Data & Dashboard Pelanggaran',
            ],
            [
                'name' => 'violation.create',
                'module' => 'pelanggaran',
                'display_name' => 'Mencatat & Memperbarui Pelanggaran Siswa',
            ],
            [
                'name' => 'violation.manage_categories',
                'module' => 'pelanggaran',
                'display_name' => 'Mengelola Jenis Pelanggaran',
            ],
            [
                'name' => 'report.view',
                'module' => 'laporan',
                'display_name' => 'Melihat Laporan Pelanggaran & Kesiswaan',
            ],
            [
                'name' => 'report.export',
                'module' => 'laporan',
                'display_name' => 'Mengekspor Laporan ke Excel',
            ],
            [
                'name' => 'dashboard.school',
                'module' => 'dashboard',
                'display_name' => 'Mengakses Dashboard Kesiswaan Sekolah',
            ],
        ];

        foreach ($permissionsToEnsure as $perm) {
            if (!DB::table('permissions')->where('name', $perm['name'])->exists()) {
                DB::table('permissions')->insert([
                    'name' => $perm['name'],
                    'module' => $perm['module'],
                    'display_name' => $perm['display_name'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $roleIds = DB::table('roles')->pluck('id', 'name');
        $permIds = DB::table('permissions')->pluck('id', 'name');

        $matrix = [
            'guru' => ['violation.view', 'violation.create', 'report.view', 'report.export'],
            'wakasek_kurikulum' => ['violation.view', 'violation.create', 'violation.manage_categories', 'report.view', 'report.export', 'dashboard.school'],
            'wakasek_kesiswaan' => ['violation.view', 'violation.create', 'violation.manage_categories', 'report.view', 'report.export', 'dashboard.school'],
            'admin_sistem' => ['violation.view', 'violation.create', 'violation.manage_categories', 'report.view', 'report.export', 'dashboard.school'],
            'kepala_sekolah' => ['violation.view', 'report.view', 'report.export', 'dashboard.school'],
        ];

        foreach ($matrix as $roleName => $permNames) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) {
                continue;
            }
            foreach ($permNames as $permName) {
                $permId = $permIds[$permName] ?? null;
                if (!$permId) {
                    continue;
                }
                DB::table('permission_role')->insertOrIgnore([
                    'permission_id' => $permId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $permIds = DB::table('permissions')
            ->whereIn('name', ['violation.view', 'violation.manage_categories'])
            ->pluck('id');

        if ($permIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $permIds)->delete();
            DB::table('permissions')->whereIn('id', $permIds)->delete();
        }

        $indexes = collect(DB::select("SHOW INDEX FROM student_violations WHERE Key_name = 'sv_status_occurred_idx'"));
        if ($indexes->isNotEmpty()) {
            Schema::table('student_violations', function (Blueprint $table) {
                $table->dropIndex('sv_status_occurred_idx');
            });
        }

        $classDateIdx = collect(DB::select("SHOW INDEX FROM student_violations WHERE Key_name = 'sv_class_status_occurred_idx'"));
        if ($classDateIdx->isNotEmpty()) {
            Schema::table('student_violations', function (Blueprint $table) {
                $table->dropIndex('sv_class_status_occurred_idx');
            });
        }

        if (Schema::hasColumn('violation_categories', 'description')) {
            Schema::table('violation_categories', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
