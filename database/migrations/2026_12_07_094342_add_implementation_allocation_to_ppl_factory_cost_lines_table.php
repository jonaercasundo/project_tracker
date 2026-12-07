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
            $table->unsignedBigInteger('implementation_item_id')->nullable()->after('project_item_id');
            $table->unsignedBigInteger('implementation_package_id')->nullable()->after('implementation_item_id');
            $table->unsignedBigInteger('implementation_keystage_id')->nullable()->after('implementation_package_id');
            $table->index(
                ['company_id', 'ppl_form_id', 'implementation_package_id', 'implementation_item_id'],
                'ppl_factory_cost_impl_allocation_index'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ppl_factory_cost_lines', function (Blueprint $table): void {
            $table->dropIndex('ppl_factory_cost_impl_allocation_index');
            $table->dropColumn(['implementation_item_id', 'implementation_package_id', 'implementation_keystage_id']);
        });
    }
};
