<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ProjectAwardSynchronizationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SyncProjectListToBidding extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'projects:sync-bidding-from-project-list {--apply : Copy linked Project List details into bidding records}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Preview or synchronize linked Project List details into bidding records.';

    /**
     * Execute the console command.
     */
    public function handle(ProjectAwardSynchronizationService $synchronization): int
    {
        if (! Schema::hasColumn('projects', 'project_information_id')) {
            $this->components->error('This command requires the explicit projects.project_information_id relationship column.');

            return self::FAILURE;
        }

        $projects = Project::query()
            ->whereNotNull('project_information_id')
            ->whereHas('bidding')
            ->orderBy('project_id');
        $count = (clone $projects)->count();

        if (! $this->option('apply')) {
            $this->info("Dry run: {$count} linked Project List record(s) can synchronize to bidding.");
            $this->line('Run with --apply to copy project code, name, reference, agency, ABC, contract amount, and project dates.');

            return self::SUCCESS;
        }

        $synchronized = 0;
        $failed = 0;
        $projects->chunkById(100, function ($records) use ($synchronization, &$synchronized, &$failed): void {
            foreach ($records as $record) {
                try {
                    DB::transaction(function () use ($record, $synchronization): void {
                        $locked = Project::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                        $synchronization->syncFromProject($locked, []);
                    }, 3);
                    $synchronized++;
                } catch (Throwable $exception) {
                    $failed++;
                    $this->components->error("Project #{$record->getKey()}: {$exception->getMessage()}");
                }
            }
        }, 'projects.project_id', 'project_id');

        $this->info("Synchronized {$synchronized} project(s); {$failed} require review.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
