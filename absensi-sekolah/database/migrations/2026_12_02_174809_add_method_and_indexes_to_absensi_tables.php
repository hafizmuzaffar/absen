<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('lesson_attendances', 'method')) {
                $table->string('method', 20)->default('MANUAL')->after('source');
            }
        });

        Schema::table('parents_students', function (Blueprint $table) {
            $table->unique(['parent_id', 'student_id'], 'parents_students_parent_student_unique');
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->unique(['day_of_week', 'class_id', 'time_slot_id'], 'schedules_day_class_slot_unique');
            $table->unique(['day_of_week', 'teacher_id', 'time_slot_id'], 'schedules_day_teacher_slot_unique');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->unique(['name', 'academic_year_id'], 'classes_name_academic_year_unique');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->unique('user_id', 'teachers_user_id_unique');
        });

        Schema::table('time_slots', function (Blueprint $table) {
            $table->unique('slot_number', 'time_slots_slot_number_unique');
        });

        Schema::table('gate_attendances', function (Blueprint $table) {
            $table->index('date', 'gate_attendances_date_index');
        });

        Schema::table('lesson_sessions', function (Blueprint $table) {
            $table->index(['class_id', 'date'], 'lesson_sessions_class_date_index');
            $table->index(['teacher_id', 'date'], 'lesson_sessions_teacher_date_index');
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->index(['table_name', 'record_id'], 'attendance_logs_table_record_index');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'notification_logs_status_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex('notification_logs_status_created_index');
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropIndex('attendance_logs_table_record_index');
        });

        Schema::table('lesson_sessions', function (Blueprint $table) {
            $table->dropIndex('lesson_sessions_class_date_index');
            $table->dropIndex('lesson_sessions_teacher_date_index');
        });

        Schema::table('gate_attendances', function (Blueprint $table) {
            $table->dropIndex('gate_attendances_date_index');
        });

        Schema::table('time_slots', function (Blueprint $table) {
            $table->dropUnique('time_slots_slot_number_unique');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropUnique('teachers_user_id_unique');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropUnique('classes_name_academic_year_unique');
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->dropUnique('schedules_day_class_slot_unique');
            $table->dropUnique('schedules_day_teacher_slot_unique');
        });

        Schema::table('parents_students', function (Blueprint $table) {
            $table->dropUnique('parents_students_parent_student_unique');
        });

        Schema::table('lesson_attendances', function (Blueprint $table) {
            if (Schema::hasColumn('lesson_attendances', 'method')) {
                $table->dropColumn('method');
            }
        });
    }
};
