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
        if (Schema::hasColumn('project_information', 'project_name')) {
            Schema::table('project_information', fn (Blueprint $table) => $table->text('project_name')->change());
        }

        if (Schema::hasColumn('projects', 'project_name')) {
            $projectNameColumn = collect(Schema::getColumns('projects'))->firstWhere('name', 'project_name');
            Schema::table('projects', function (Blueprint $table) use ($projectNameColumn): void {
                $column = $table->text('project_name');
                if ($projectNameColumn['nullable'] ?? false) {
                    $column->nullable();
                }
                $column->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['project_information', 'projects'] as $tableName) {
            if (Schema::hasColumn($tableName, 'project_name')
                && DB::table($tableName)->whereNotNull('project_name')->whereRaw('length(project_name) > 255')->exists()) {
                throw new RuntimeException("Cannot shrink {$tableName}.project_name while values longer than 255 characters exist.");
            }
        }

        if (Schema::hasColumn('project_information', 'project_name')) {
            Schema::table('project_information', fn (Blueprint $table) => $table->string('project_name', 255)->change());
        }

        if (Schema::hasColumn('projects', 'project_name')) {
            $projectNameColumn = collect(Schema::getColumns('projects'))->firstWhere('name', 'project_name');
            Schema::table('projects', function (Blueprint $table) use ($projectNameColumn): void {
                $column = $table->string('project_name', 255);
                if ($projectNameColumn['nullable'] ?? false) {
                    $column->nullable();
                }
                $column->change();
            });
        }
    }
};
