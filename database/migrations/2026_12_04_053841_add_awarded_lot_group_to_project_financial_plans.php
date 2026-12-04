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
        if (! Schema::hasColumn('project_financial_plans', 'lot_group_key')) {
            Schema::table('project_financial_plans', function (Blueprint $table): void {
                $table->string('lot_group_key', 255)->nullable()->after('lot_id');
            });
        }

        if (! Schema::hasIndex('project_financial_plans', 'ppl_company_project_lot_group_unique')) {
            Schema::table('project_financial_plans', function (Blueprint $table): void {
                $table->unique(['company_id', 'project_id', 'lot_group_key'], 'ppl_company_project_lot_group_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasIndex('project_financial_plans', 'ppl_company_project_lot_group_unique')) {
            Schema::table('project_financial_plans', function (Blueprint $table): void {
                $table->dropUnique('ppl_company_project_lot_group_unique');
            });
        }

        if (Schema::hasColumn('project_financial_plans', 'lot_group_key')) {
            Schema::table('project_financial_plans', function (Blueprint $table): void {
                $table->dropColumn('lot_group_key');
            });
        }
    }
};
