<?php

namespace App\Console\Commands;

use App\Models\SchoolSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class PrepareFreshDemoCommand extends Command
{
    protected $signature = 'edukara:reset-demo {--force : Jalankan langsung tanpa konfirmasi interaktif}';

    protected $description = 'Kosongkan seluruh data siswa, guru, orang tua, kelas, presensi, dan pelanggaran; sisakan hanya akun Admin Sistem, RBAC, Tahun Ajaran, dan Pengaturan Sekolah untuk demo bersih.';

    public function handle(): int
    {
        if (!$this->option('force')) {
            if (!$this->confirm('Semua data siswa, guru, orang tua, kelas, presensi, dan jenis pelanggaran akan DIHAPUS (hanya menyisakan Admin Sistem). Lanjutkan?')) {
                $this->warn('Dibatalkan.');
                return self::SUCCESS;
            }
        }

        $now = now();

        // Pastikan akun Admin Sistem ditemukan atau dibuatkan
        $adminRoleId = DB::table('roles')->where('name', 'admin_sistem')->value('id');
        if (!$adminRoleId) {
            $this->error('Role admin_sistem tidak ditemukan. Jalankan migrasi & seeder dasar terlebih dahulu.');
            return self::FAILURE;
        }

        $adminUser = DB::table('users')->where('username', 'admin')->first();
        if (!$adminUser) {
            $adminUserId = DB::table('role_user')->where('role_id', $adminRoleId)->value('user_id');
            if ($adminUserId) {
                $adminUser = DB::table('users')->where('id', $adminUserId)->first();
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        try {
            $tablesToTruncate = [
                'student_violations',
                'violation_categories',
                'attendance_validations',
                'attendance_photos',
                'attendance_submissions',
                'attendance_sessions',
                'class_qr_codes',
                'class_officers',
                'class_enrollments',
                'classes',
                'guardian_student',
                'guardians',
                'students',
                'teachers',
                'activity_logs',
                'sessions',
                'personal_access_tokens',
                'password_reset_tokens',
            ];

            foreach ($tablesToTruncate as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }

            // Sisakan hanya 1 akun Admin Sistem (hapus semua user lain termasuk yang soft-deleted)
            if ($adminUser) {
                $adminId = (int) $adminUser->id;
                DB::table('users')->where('id', '!=', $adminId)->delete();
                DB::table('users')->where('id', $adminId)->update([
                    'name' => 'Admin Sistem',
                    'username' => 'admin',
                    'email' => $adminUser->email ?: 'admin@smansituraja.sch.id',
                    'password' => Hash::make('admin123'),
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('users')->truncate();
                $adminId = (int) DB::table('users')->insertGetId([
                    'name' => 'Admin Sistem',
                    'username' => 'admin',
                    'email' => 'admin@smansituraja.sch.id',
                    'password' => Hash::make('admin123'),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Sisakan hanya role_user milik Admin Sistem
            DB::table('role_user')->truncate();
            DB::table('role_user')->insert([
                'user_id' => $adminId,
                'role_id' => $adminRoleId,
                'assigned_by' => $adminId,
                'assigned_at' => $now,
            ]);

            // Pastikan minimal 1 Tahun Ajaran Aktif tersedia agar Admin bisa langsung menambah kelas
            if (Schema::hasTable('academic_years') && !DB::table('academic_years')->where('is_active', true)->exists()) {
                $firstAy = DB::table('academic_years')->orderByDesc('starts_on')->first();
                if ($firstAy) {
                    DB::table('academic_years')->where('id', $firstAy->id)->update(['is_active' => true, 'updated_at' => $now]);
                } else {
                    DB::table('academic_years')->insert([
                        'name' => '2026/2027',
                        'starts_on' => '2026-07-13',
                        'ends_on' => '2027-06-25',
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // Pastikan sesi presensi default ("Masuk") tetap tersedia
            if (Schema::hasTable('attendance_periods') && !DB::table('attendance_periods')->where('is_active', true)->exists()) {
                DB::table('attendance_periods')->insert([
                    'name' => 'Masuk',
                    'opens_at' => '06:00:00',
                    'closes_at' => '12:00:00',
                    'late_after' => '06:30:00',
                    'active_days' => json_encode([1, 2, 3, 4, 5]),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Rapikan pengaturan sekolah resmi SMAN Situraja & kosongkan daftar guru piket
            if (Schema::hasTable('school_settings')) {
                DB::table('school_settings')->update(['updated_by' => $adminId]);

                $officialSettings = [
                    'school.name' => ['value' => 'SMA Negeri Situraja', 'desc' => 'Nama resmi sekolah'],
                    'school.address' => ['value' => 'Jl. Kaum No. 14 Situraja, Sumedang 45371, Jawa Barat', 'desc' => 'Alamat resmi sekolah'],
                    'school.logo_path' => ['value' => 'assets/images/logo-sma-situraja.png', 'desc' => 'Path logo sekolah'],
                    'gps.school_center' => ['value' => ['lat' => -6.8409, 'lng' => 108.0172], 'desc' => 'Titik pusat resmi SMA Negeri Situraja (Jl. Kaum No. 14 Situraja)'],
                    'gps.radius_m' => ['value' => 100, 'desc' => 'Radius geofence presensi area sekolah SMA Negeri Situraja (100 meter)'],
                    'assignments.duty_teachers' => ['value' => [], 'desc' => 'Daftar ID guru yang bertugas sebagai Guru Piket'],
                ];

                foreach ($officialSettings as $key => $cfg) {
                    DB::table('school_settings')->updateOrInsert(
                        ['key' => $key],
                        [
                            'value' => json_encode($cfg['value']),
                            'description' => $cfg['desc'],
                            'is_dummy_value' => false,
                            'updated_by' => $adminId,
                            'updated_at' => $now,
                        ]
                    );
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }

        SchoolSetting::clearSchoolProfileCache();

        $this->info('Database EDUKARA berhasil direset bersih untuk demo sekolah!');
        $this->table(
            ['Tabel', 'Jumlah Data'],
            [
                ['Users (Admin Sistem saja)', DB::table('users')->count()],
                ['Siswa', DB::table('students')->count()],
                ['Guru', DB::table('teachers')->count()],
                ['Orang Tua', DB::table('guardians')->count()],
                ['Kelas', DB::table('classes')->count()],
                ['Jenis Pelanggaran', DB::table('violation_categories')->count()],
                ['Catatan Pelanggaran', DB::table('student_violations')->count()],
                ['Data Presensi', DB::table('attendance_submissions')->count()],
                ['Roles RBAC', DB::table('roles')->count()],
                ['Permissions RBAC', DB::table('permissions')->count()],
                ['Tahun Ajaran', DB::table('academic_years')->count()],
            ]
        );
        $this->line('Login Admin: username = admin | password = admin123 (di /login-guru)');

        return self::SUCCESS;
    }
}
