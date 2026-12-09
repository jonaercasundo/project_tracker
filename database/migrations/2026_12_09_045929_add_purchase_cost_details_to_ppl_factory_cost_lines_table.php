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
        Schema::table('ppl_factory_cost_lines', function (Blueprint $table): void {
            $table->string('purchase_origin', 20)->nullable()->after('supplier_name');
            $table->decimal('tax_amount', 15, 4)->nullable()->after('exchange_rate_php');
            $table->decimal('withholding_amount', 15, 4)->nullable()->after('tax_amount');
            $table->decimal('shipping_amount', 15, 4)->nullable()->after('withholding_amount');
            $table->decimal('brokerage_amount', 15, 4)->nullable()->after('shipping_amount');
            $table->string('other_cost_label', 100)->nullable()->after('brokerage_amount');
            $table->decimal('other_cost_amount', 15, 4)->nullable()->after('other_cost_label');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ppl_factory_cost_lines') && DB::table('ppl_factory_cost_lines')
            ->where(function ($query): void {
                $query->whereNotNull('purchase_origin')->orWhereNotNull('tax_amount')->orWhereNotNull('withholding_amount')
                    ->orWhereNotNull('shipping_amount')->orWhereNotNull('brokerage_amount')
                    ->orWhereNotNull('other_cost_label')->orWhereNotNull('other_cost_amount');
            })->exists()) {
            throw new RuntimeException('Purchase cost details exist; preserve them before rolling back this migration.');
        }

        Schema::table('ppl_factory_cost_lines', function (Blueprint $table): void {
            $table->dropColumn([
                'purchase_origin', 'tax_amount', 'withholding_amount', 'shipping_amount',
                'brokerage_amount', 'other_cost_label', 'other_cost_amount',
            ]);
        });
    }
};
