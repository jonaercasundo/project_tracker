<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mmc_attendance_prefixes', function (Blueprint $table) {
            $table->char('prefix', 3)->primary();
            $table->string('company', 12);
        });

        DB::table('mmc_attendance_prefixes')->insert([
            ['prefix' => '100', 'company' => 'MI'],
            ['prefix' => '200', 'company' => 'MMC'],
            ['prefix' => '300', 'company' => 'MPC'],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mmc_attendance_prefixes');
    }
};
