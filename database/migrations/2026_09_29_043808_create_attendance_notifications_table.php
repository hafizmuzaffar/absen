<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attendance_id')->constrained('attendances')->cascadeOnDelete();
            $table->foreignUuid('parent_id')->constrained('parents')->cascadeOnDelete();
            $table->enum('notification_type', ['PRESENT', 'LATE', 'ABSENT']);
            $table->enum('status', ['PENDING', 'PROCESSING', 'SENT', 'FAILED'])->default('PENDING');
            $table->string('provider_message_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->smallInteger('retry_count')->default(0);
            $table->timestamps();

            $table->unique(['attendance_id', 'parent_id', 'notification_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_notifications');
    }
};
