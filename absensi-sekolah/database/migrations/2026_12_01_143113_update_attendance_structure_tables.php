<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop existing tables if needed to recreate with exact structure
        Schema::dropIfExists('lesson_attendances');
        Schema::dropIfExists('lesson_sessions');

        Schema::create('lesson_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->enum('status', ['BELUM_DIMULAI', 'BERLANGSUNG', 'DITUTUP'])->default('BELUM_DIMULAI');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['schedule_id', 'date']);
        });

        Schema::create('lesson_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_session_id')->constrained('lesson_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('status', ['HADIR', 'IZIN', 'SAKIT', 'ALPA', 'TERLAMBAT'])->default('ALPA');
            $table->timestamp('scan_time')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('source', ['SCAN', 'MANUAL', 'OTOMATIS_DARI_GERBANG'])->default('OTOMATIS_DARI_GERBANG');
            $table->boolean('is_anomaly')->default(false); // Hadir gerbang tapi alpa di sesi
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['lesson_session_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_attendances');
        Schema::dropIfExists('lesson_sessions');
    }
};
