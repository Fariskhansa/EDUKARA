<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_warning_letters')) {
            return;
        }

        Schema::create('student_warning_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->enum('sp_type', ['sp_wali_kelas', 'sp_bk', 'sp_kesiswaan', 'sp_kepala_sekolah']);
            $table->string('letter_number', 80)->nullable();
            $table->date('issued_date');
            $table->date('summons_date')->nullable();
            $table->string('summons_time', 30)->nullable();
            $table->string('summons_location', 150)->nullable();
            $table->text('reason');
            $table->string('evidence_path', 255)->nullable();
            $table->enum('status', ['active', 'resolved'])->default('active');
            $table->foreignId('issued_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status', 'issued_date']);
            $table->index(['sp_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_warning_letters');
    }
};
