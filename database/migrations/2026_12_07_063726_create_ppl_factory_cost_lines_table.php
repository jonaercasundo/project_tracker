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
        Schema::create('ppl_factory_cost_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'company_id')->restrictOnDelete();
            $table->foreignId('ppl_form_id')->constrained('ppl_forms')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->string('project_code')->nullable();
            $table->string('project_title')->nullable();
            $table->string('lot_number')->nullable();
            $table->string('region')->nullable();
            $table->string('item_code', 100);
            $table->string('description');
            $table->string('unit', 50);
            $table->string('supplier_name', 255);
            $table->decimal('quantity', 15, 3)->nullable();
            $table->decimal('unit_cost', 15, 4)->nullable();
            $table->char('currency', 3);
            $table->decimal('exchange_rate_php', 15, 6)->nullable();
            $table->string('cost_type', 20);
            $table->string('source_reference', 255)->nullable();
            $table->string('source_allocation_key', 160)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'source_allocation_key'], 'ppl_factory_cost_source_allocation_unique');
            $table->index(['company_id', 'ppl_form_id', 'cost_type'], 'ppl_factory_cost_form_type_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ppl_factory_cost_lines') && DB::table('ppl_factory_cost_lines')->exists()) {
            throw new RuntimeException('PPL factory cost history exists; preserve it before rolling back this migration.');
        }

        Schema::dropIfExists('ppl_factory_cost_lines');
    }
};
