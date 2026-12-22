<?php

namespace Database\Seeders;

use App\Models\Shift;
use App\Services\WeeklyPlanningRotation;
use Illuminate\Database\Seeder;

class ShiftSeeder extends Seeder
{
    public const DEFAULT_SHIFTS = [
        ['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00'],
        ['name' => 'Shift 2', 'time_start' => '14:16:00', 'time_end' => '22:15:00'],
        ['name' => 'Shift 3', 'time_start' => '22:16:00', 'time_end' => '06:00:00'],
        ['name' => 'Shift 1 Long', 'time_start' => '06:00:00', 'time_end' => '18:00:00'],
        ['name' => 'Shift 3 Long', 'time_start' => '18:30:00', 'time_end' => '06:00:00'],
        ['name' => 'Non Shift', 'time_start' => '07:00:00', 'time_end' => '16:00:00'],
    ];

    public function run(): void
    {
        foreach (self::DEFAULT_SHIFTS as $data) {
            Shift::updateOrCreate(
                ['name' => $data['name']],
                [
                    'time_start' => $data['time_start'],
                    'time_end' => $data['time_end'],
                ]
            );
        }

        // Seed aturan rotasi mingguan bawaan (Shift 1 -> 3 -> 2 -> 1, Long 1 <-> 3, Non Shift tetap)
        $shifts = Shift::all();
        $rotation = app(WeeklyPlanningRotation::class);
        $rotation->saveTargets($rotation->targets($shifts));
    }
}
