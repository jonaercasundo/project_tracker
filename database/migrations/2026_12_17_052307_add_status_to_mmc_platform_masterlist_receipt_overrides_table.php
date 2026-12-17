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
        Schema::table('mmc_platform_masterlist_receipt_overrides', function (Blueprint $table): void {
            $table->string('status', 255)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mmc_platform_masterlist_receipt_overrides', function (Blueprint $table): void {
            $table->dropColumn('status');
        });
    }
};
