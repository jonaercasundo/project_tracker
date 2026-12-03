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
        Schema::table('project_information', function (Blueprint $table): void {
            $table->string('unfiled_folder_name', 120)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_information', function (Blueprint $table): void {
            $table->dropColumn('unfiled_folder_name');
        });
    }
};
