<?php

namespace App\Console\Commands;

use App\Services\WeeklyPlanningRotation;
use Illuminate\Console\Command;

class UpdateEmployeeShiftsElc extends Command
{
    protected $signature = 'employee:update-shifts-elc';
    protected $description = 'Rotate ELC planning without duplicating occupied positions';

    public function handle(WeeklyPlanningRotation $rotation)
    {
        $result = $rotation->rotate(true);
        $this->info("Planning ELC: {$result['created']} created, {$result['skipped']} skipped.");

        return self::SUCCESS;
    }
}
