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
        Schema::table('ppl_factory_cost_lines', function (Blueprint $table): void {
            $table->foreignId('project_item_id')->nullable()->after('catalog_item_id')->constrained('project_items')->nullOnDelete();
            $table->foreignId('keystage_id')->nullable()->after('project_item_id')->constrained('keystages')->nullOnDelete();
            $table->index(['company_id', 'ppl_form_id', 'project_item_id'], 'ppl_factory_cost_item_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ppl_factory_cost_lines', function (Blueprint $table): void {
            $table->dropIndex('ppl_factory_cost_item_index');
            $table->dropConstrainedForeignId('keystage_id');
            $table->dropConstrainedForeignId('project_item_id');
        });
    }
};
