<?php

namespace Tests\Feature;

use App\Models\EmployeeActive;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlanningShiftBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('shifts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->time('time_start');
            $table->time('time_end');
            $table->timestamps();
        });
        Schema::create('employee_active', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('employee_id');
            $table->string('shift_id');
            $table->string('line_id')->nullable();
            $table->string('pos_id')->nullable();
            $table->date('active_from');
            $table->date('expired_at');
            $table->timestamps();
        });

        $this->createShift('shift-1', 'Shift 1', '06:00:00', '14:15:00');
        $this->createShift('shift-3', 'Shift 3', '22:16:00', '06:00:00');

        $this->createPlanning('planning-shift-1', 'employee-shift-1', 'shift-1');
        $this->createPlanning('planning-shift-3', 'employee-shift-3', 'shift-3');
    }

    public function test_planned_employees_remain_visible_across_midnight_and_shift_handover(): void
    {
        $this->assertSame(['employee-shift-3'], $this->visibleEmployeesAt('2026-10-05 23:59:59'));
        $this->assertSame(['employee-shift-3'], $this->visibleEmployeesAt('2026-10-06 00:00:00'));
        $this->assertSame(['employee-shift-3'], $this->visibleEmployeesAt('2026-10-06 05:59:59'));
        $this->assertSame(['employee-shift-1'], $this->visibleEmployeesAt('2026-10-06 06:00:00'));
    }

    public function test_it_rejects_an_overlapping_shift_on_the_same_line_and_position(): void
    {
        $longShift = $this->createShift('long-1', 'Shift 1 Long', '06:00:00', '18:00:00');
        $shift2 = $this->createShift('shift-2', 'Shift 2', '14:16:00', '22:15:00');
        $shift3 = Shift::findOrFail('shift-3');
        $this->createPlanning('planning-long-1', 'employee-long-1', $longShift->id, 'line-1', 'pos-1');

        $conflict = EmployeeActive::findPositionConflict(
            'line-1',
            $shift2,
            '2026-10-05',
            '2026-10-06',
            ['pos-1']
        );

        $this->assertSame('planning-long-1', $conflict?->id);
        $this->assertNull(EmployeeActive::findPositionConflict(
            'line-1',
            $shift2,
            '2026-10-05',
            '2026-10-06',
            ['pos-2']
        ));
        $this->assertNull(EmployeeActive::findPositionConflict(
            'line-1',
            $shift3,
            '2026-10-05',
            '2026-10-06',
            ['pos-1']
        ));
    }

    private function visibleEmployeesAt(string $dateTime): array
    {
        $at = Carbon::parse($dateTime);
        $shiftIds = Shift::activeAt($at)->pluck('id');

        return EmployeeActive::query()
            ->plannedAt($at)
            ->whereIn('shift_id', $shiftIds)
            ->pluck('employee_id')
            ->all();
    }

    private function createShift(string $id, string $name, string $start, string $end): Shift
    {
        return Shift::forceCreate([
            'id' => $id,
            'name' => $name,
            'time_start' => $start,
            'time_end' => $end,
        ]);
    }

    private function createPlanning(
        string $id,
        string $employeeId,
        string $shiftId,
        ?string $lineId = null,
        ?string $positionId = null
    ): void
    {
        EmployeeActive::forceCreate([
            'id' => $id,
            'employee_id' => $employeeId,
            'shift_id' => $shiftId,
            'line_id' => $lineId,
            'pos_id' => $positionId,
            'active_from' => '2026-10-05',
            'expired_at' => '2026-10-06',
        ]);
    }
}
