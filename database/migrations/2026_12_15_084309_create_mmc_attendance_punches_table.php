<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mmc_attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->string('employee_id', 24);
            $table->dateTime('punched_at')->index();
            $table->unsignedTinyInteger('punch_code');
            $table->unique(['employee_id', 'punched_at', 'punch_code'], 'mmc_punch_unique');
        });

        Schema::create('mmc_attendance_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 16);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('imported')->nullable();
            $table->string('message')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mmc_attendance_syncs');
        Schema::dropIfExists('mmc_attendance_punches');
    }
};
