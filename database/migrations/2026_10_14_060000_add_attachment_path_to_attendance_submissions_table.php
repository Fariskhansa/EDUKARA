<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_submissions', function (Blueprint $table) {
            if (!Schema::hasColumn('attendance_submissions', 'attachment_path')) {
                $table->string('attachment_path')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendance_submissions', function (Blueprint $table) {
            if (Schema::hasColumn('attendance_submissions', 'attachment_path')) {
                $table->dropColumn('attachment_path');
            }
        });
    }
};
