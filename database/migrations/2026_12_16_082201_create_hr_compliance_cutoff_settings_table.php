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
        Schema::create('hr_compliance_cutoff_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('first_cutoff_day')->default(5);
            $table->unsignedTinyInteger('second_cutoff_day')->default(20);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hr_compliance_cutoff_settings');
    }
};
