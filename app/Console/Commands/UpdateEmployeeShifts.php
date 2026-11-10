<?php

namespace App\Console\Commands;

use App\Services\WeeklyPlanningRotation;
use Illuminate\Console\Command;

class UpdateEmployeeShifts extends Command
{
    protected $signature = 'employee:update-shifts';
    protected $description = 'Rotate last week planning without duplicating occupied positions';

    public function handle(WeeklyPlanningRotation $rotation)
    {
        $result = $rotation->rotate();
        $this->info("Planning: {$result['created']} created, {$result['skipped']} skipped.");

        return self::SUCCESS;
    }
}
