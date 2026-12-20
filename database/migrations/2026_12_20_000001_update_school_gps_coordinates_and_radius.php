<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('school_settings')) {
            return;
        }

        $now = now();

        DB::table('school_settings')->updateOrInsert(
            ['key' => 'gps.school_center'],
            [
                'value' => json_encode(['lat' => -6.8409, 'lng' => 108.0172]),
                'description' => 'Titik pusat resmi SMA Negeri Situraja (Jl. Kaum No. 14 Situraja)',
                'is_dummy_value' => false,
                'updated_at' => $now,
            ]
        );

        DB::table('school_settings')->updateOrInsert(
            ['key' => 'gps.radius_m'],
            [
                'value' => json_encode(100),
                'description' => 'Radius geofence presensi area sekolah SMA Negeri Situraja (100 meter)',
                'is_dummy_value' => false,
                'updated_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('school_settings')) {
            return;
        }

        $now = now();

        DB::table('school_settings')->updateOrInsert(
            ['key' => 'gps.school_center'],
            [
                'value' => json_encode(['lat' => -6.864, 'lng' => 108.0325]),
                'description' => 'Titik pusat sekolah — NILAI DUMMY, menunggu Q-18',
                'is_dummy_value' => true,
                'updated_at' => $now,
            ]
        );

        DB::table('school_settings')->updateOrInsert(
            ['key' => 'gps.radius_m'],
            [
                'value' => json_encode(150),
                'description' => 'Radius toleransi — NILAI DUMMY, menunggu Q-18',
                'is_dummy_value' => true,
                'updated_at' => $now,
            ]
        );
    }
};
