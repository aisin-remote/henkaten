<?php

namespace App\Console\Commands;

use App\Services\LineStatusService;
use Illuminate\Console\Command;

class SyncLineStatusesForShift extends Command
{
    protected $signature = 'line-status:sync-shift';

    protected $description = 'Synchronize line statuses once when the production shift changes';

    public function handle(LineStatusService $statuses): int
    {
        $updated = $statuses->syncShift();

        $this->info("Synchronized line statuses; {$updated} line(s) changed.");

        return self::SUCCESS;
    }
}
