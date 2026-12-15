<?php

namespace App\Console\Commands;

use App\Services\MmcAttendanceSync;
use DomainException;
use Illuminate\Console\Command;

class SyncMmcAttendance extends Command
{
    protected $signature = 'hr:sync-attendance {--scheduled : Run only for a pending request or at midnight in Manila}';

    protected $description = 'Import MMC G1 attendance punches without modifying the terminal';

    public function handle(MmcAttendanceSync $sync): int
    {
        try {
            $count = $sync->run($this->option('scheduled'));
            if ($count !== null) {
                $this->info("Imported {$count} new punches.");
            }

            return self::SUCCESS;
        } catch (DomainException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
