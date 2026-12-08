<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['student_id', 'created_at'], 'attendances_student_created_index');
        });

        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->index('attendance_date', 'attendance_sessions_date_index');
        });

        Schema::table('absence_requests', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'absence_requests_status_created_index');
        });

        Schema::table('class_students', function (Blueprint $table) {
            $table->index('student_id', 'class_students_student_index');
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->index(['class_id', 'day_of_week'], 'schedules_class_day_index');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropIndex('schedules_class_day_index');
        });

        Schema::table('class_students', function (Blueprint $table) {
            $table->dropIndex('class_students_student_index');
        });

        Schema::table('absence_requests', function (Blueprint $table) {
            $table->dropIndex('absence_requests_status_created_index');
        });

        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropIndex('attendance_sessions_date_index');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('attendances_student_created_index');
        });
    }
};
