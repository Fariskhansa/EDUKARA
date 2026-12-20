<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with deterministic dummy data.
     */
    public function run(): void
    {
        $manifestPath = File::exists(base_path('data_dummy/json/_manifest.json'))
            ? base_path('data_dummy/json/_manifest.json')
            : base_path('../data_dummy/json/_manifest.json');

        if (!File::exists($manifestPath)) {
            $this->command->error(
                "Manifest dummy data tidak ditemukan di: {$manifestPath}"
            );
            return;
        }

        $baseDir = dirname($manifestPath);
        $manifest = json_decode(File::get($manifestPath), true);
        $tables = $manifest['urutan_seed'] ?? [];

        if (!is_array($manifest) || !is_array($tables)) {
            $this->command->error('Format manifest dummy data tidak valid.');
            return;
        }

        $this->command->info(
            "Memulai seeding data dummy SMA Situraja..."
        );

        // Nonaktifkan pemeriksaan foreign key sementara.
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        try {
            foreach ($tables as $table) {
                $jsonFile = "{$baseDir}/{$table}.json";

                if (!File::exists($jsonFile)) {
                    $this->command->warn(
                        "File {$table}.json tidak ditemukan, dilewati."
                    );
                    continue;
                }

                $rows = json_decode(File::get($jsonFile), true);

                if (!is_array($rows) || empty($rows)) {
                    $this->command->warn(
                        "Tabel {$table}: tidak ada data untuk diproses."
                    );
                    continue;
                }

                $prepared = [];

                foreach ($rows as $row) {
                    // Penyesuaian khusus untuk kolom users.
                    if ($table === 'users') {
                        $passwordDev = $row['password_dev'] ?? null;

                        unset($row['password_dev']);

                        $row['password'] = $passwordDev
                            ? Hash::make($passwordDev)
                            : null;
                    }

                    // Penyesuaian kolom JSON.
                    if (
                        $table === 'attendance_periods' &&
                        isset($row['active_days']) &&
                        is_array($row['active_days'])
                    ) {
                        $row['active_days'] = json_encode(
                            $row['active_days']
                        );
                    }

                    if (
                        $table === 'school_settings' &&
                        array_key_exists('value', $row)
                    ) {
                        $row['value'] = json_encode($row['value']);
                    }

                    if (
                        $table === 'activity_logs' &&
                        isset($row['properties'])
                    ) {
                        $row['properties'] = is_array($row['properties'])
                            ? json_encode($row['properties'])
                            : $row['properties'];
                    }

                    // Pastikan timestamps terisi jika null.
                    $timestampTables = [
                        'roles',
                        'permissions',
                        'academic_years',
                        'teachers',
                        'classes',
                        'students',
                        'class_enrollments',
                        'class_officers',
                        'guardians',
                        'guardian_student',
                        'attendance_periods',
                        'academic_calendar',
                        'attendance_sessions',
                        'attendance_submissions',
                        'attendance_photos',
                        'attendance_validations',
                        'school_settings',
                        'violation_categories',
                        'student_violations',
                    ];

                    if (in_array($table, $timestampTables, true)) {
                        if (!isset($row['created_at'])) {
                            $row['created_at'] = '2026-07-01 08:00:00';
                        }

                        if (!isset($row['updated_at'])) {
                            $row['updated_at'] = $row['created_at'];
                        }
                    }

                    $prepared[] = $row;
                }

                if (empty($prepared)) {
                    continue;
                }

                // Ambil struktur Primary Key tabel secara otomatis.
                $primaryKeys = collect(
                    DB::select(
                        "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'"
                    )
                )
                    ->sortBy('Seq_in_index')
                    ->pluck('Column_name')
                    ->values()
                    ->all();

                if (empty($primaryKeys)) {
                    throw new RuntimeException(
                        "Primary Key tabel {$table} tidak ditemukan."
                    );
                }

                // Tentukan kolom yang diperbarui ketika data sudah ada.
                $updateColumns = array_values(
                    array_diff(
                        array_keys($prepared[0]),
                        $primaryKeys
                    )
                );

                /*
                 * Jika semua kolom merupakan Primary Key,
                 * gunakan salah satu Primary Key sebagai kolom
                 * pembaruan cadangan (no-op update).
                 *
                 * Contoh: permission_role memiliki
                 * permission_id dan role_id sebagai Composite PK.
                 */
                if (empty($updateColumns)) {
                    $updateColumns = [$primaryKeys[0]];
                }

                // Upsert dalam batch agar aman dijalankan berulang kali.
                foreach (array_chunk($prepared, 200) as $chunk) {
                    DB::table($table)->upsert(
                        $chunk,
                        $primaryKeys,
                        $updateColumns
                    );
                }

                $count = count($prepared);

                $this->command->info(
                    "✓ Tabel {$table}: {$count} data diproses (insert/update)."
                );
            }
        } finally {
            // Pastikan foreign key checks selalu diaktifkan kembali.
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }

        // Sinkronisasi RBAC akhir agar `php artisan migrate --seed` di server produksi langsung siap pakai
        $this->syncPostSeedRbac();

        $this->command->info(
            "Seeding data dummy selesai dengan sukses!"
        );
    }

    private function syncPostSeedRbac(): void
    {
        $now = now();

        // Hapus role/modul lama yang tidak digunakan (PJ Kelas & QR)
        $legacyRoleIds = DB::table('roles')->where('name', 'pengurus_kelas')->pluck('id');
        if ($legacyRoleIds->isNotEmpty()) {
            DB::table('role_user')->whereIn('role_id', $legacyRoleIds)->delete();
            DB::table('permission_role')->whereIn('role_id', $legacyRoleIds)->delete();
            DB::table('roles')->whereIn('id', $legacyRoleIds)->delete();
        }

        $legacyPermIds = DB::table('permissions')
            ->whereIn('module', ['qr', 'e_agenda'])
            ->orWhereIn('name', [
                'qr.manage',
                'eagenda.access',
                'attendance.photo.view',
                'session.manage',
                'teacher_data.view',
                'guardian.verify',
            ])
            ->pluck('id');
        if ($legacyPermIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $legacyPermIds)->delete();
            DB::table('permissions')->whereIn('id', $legacyPermIds)->delete();
        }

        // Pastikan role wakasek_kesiswaan tersedia
        if (!DB::table('roles')->where('name', 'wakasek_kesiswaan')->exists()) {
            DB::table('roles')->insert([
                'name' => 'wakasek_kesiswaan',
                'display_name' => 'Wakasek Kesiswaan',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Pastikan permission modul pelanggaran tersedia
        foreach ([
            ['name' => 'violation.view', 'module' => 'pelanggaran', 'display_name' => 'Melihat Data & Dashboard Pelanggaran'],
            ['name' => 'violation.manage_categories', 'module' => 'pelanggaran', 'display_name' => 'Mengelola Jenis Pelanggaran'],
        ] as $perm) {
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
            'siswa' => ['attendance.submit', 'attendance.view_own', 'violation.view_own'],
            'orang_tua' => ['child.view', 'violation.view_child'],
            'guru' => ['attendance.view_all', 'attendance.validate', 'attendance.revise_decision', 'report.view', 'report.export', 'violation.view', 'violation.create'],
            'wakasek_kesiswaan' => ['attendance.view_all', 'report.view', 'report.export', 'dashboard.school', 'violation.view', 'violation.create', 'violation.manage_categories'],
            'wakasek_kurikulum' => ['attendance.view_all', 'report.view', 'report.export', 'dashboard.school', 'violation.view'],
            'kepala_sekolah' => ['attendance.view_all', 'report.view', 'report.export', 'dashboard.school', 'violation.view', 'audit.view'],
            'admin_sistem' => ['user.manage', 'role.manage', 'master.academic', 'master.students', 'master.teachers', 'master.guardians', 'settings.manage', 'audit.view'],
        ];

        foreach ($matrix as $roleName => $permNames) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) {
                continue;
            }
            DB::table('permission_role')->where('role_id', $roleId)->delete();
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

        // Pastikan akun Wakasek bawaan (user #3) memiliki role wakasek_kesiswaan
        $wakasekKesiswaanId = $roleIds['wakasek_kesiswaan'] ?? null;
        if ($wakasekKesiswaanId && DB::table('users')->where('id', 3)->exists()) {
            DB::table('role_user')->insertOrIgnore([
                'user_id' => 3,
                'role_id' => $wakasekKesiswaanId,
                'assigned_by' => 1,
                'assigned_at' => $now,
            ]);
        }
    }
}