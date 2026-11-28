<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_submissions', function (Blueprint $table) {
            if (!Schema::hasColumn('attendance_submissions', 'attendance_type')) {
                $table->string('attendance_type', 30)->nullable()->default('hadir')->after('geofence_flag');
            }
            if (!Schema::hasColumn('attendance_submissions', 'notes')) {
                $table->text('notes')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendance_submissions', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('attendance_submissions', 'attendance_type')) {
                $cols[] = 'attendance_type';
            }
            if (Schema::hasColumn('attendance_submissions', 'notes')) {
                $cols[] = 'notes';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
