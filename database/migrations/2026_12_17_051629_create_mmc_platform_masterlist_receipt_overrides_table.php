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
        Schema::create('mmc_platform_masterlist_receipt_overrides', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('source_program_id', 255);
            $table->string('school_id', 255);
            $table->text('received_by')->nullable();
            $table->text('receiver_designation')->nullable();
            $table->text('inspected_by')->nullable();
            $table->text('inspector_designation')->nullable();
            $table->date('date_received')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'source_program_id', 'school_id'], 'mmc_receipt_overrides_school_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mmc_platform_masterlist_receipt_overrides');
    }
};
