<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('school_classes');
        // school_classes is already handled in create_absensi_school_tables as 'classes'
    }

    public function down(): void {}
};
