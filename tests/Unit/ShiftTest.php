<?php

namespace Tests\Unit;

use App\Models\Shift;
use Carbon\Carbon;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    /** @dataProvider productionShiftProvider */
    public function test_it_resolves_one_production_shift_without_gaps(string $time, string $expected): void
    {
        $shift = Shift::resolveProduction($this->productionShifts(), Carbon::parse("2026-10-05 {$time}"));

        $this->assertSame($expected, $shift->name);
    }

    public function productionShiftProvider(): array
    {
        return [
            ['05:59:59', 'Shift 3'],
            ['06:00:00', 'Shift 1'],
            ['14:15:59', 'Shift 1'],
            ['14:16:00', 'Shift 2'],
            ['22:15:59', 'Shift 2'],
            ['22:16:00', 'Shift 3'],
            ['23:59:59', 'Shift 3'],
            ['01:00:00', 'Shift 3'],
        ];
    }

    public function test_overnight_shift_uses_the_date_on_which_it_started(): void
    {
        $shift = $this->shift('shift-3', 'Shift 3', '22:16:00', '06:00:00');

        $this->assertTrue($shift->isActiveAt(Carbon::parse('2026-10-06 01:00:00')));
        $this->assertFalse($shift->isActiveAt(Carbon::parse('2026-10-06 06:00:00')));
        $this->assertSame('2026-10-05:shift-3', $shift->occurrenceKey(Carbon::parse('2026-10-06 01:00:00')));
    }

    public function test_it_detects_overlapping_work_patterns_including_overnight_shifts(): void
    {
        $shift1 = $this->shift('shift-1', 'Shift 1', '06:00:00', '14:15:00');
        $shift2 = $this->shift('shift-2', 'Shift 2', '14:16:00', '22:15:00');
        $shift3 = $this->shift('shift-3', 'Shift 3', '22:16:00', '06:00:00');
        $long1 = $this->shift('long-1', 'Shift 1 Long', '06:00:00', '18:00:00');
        $long3 = $this->shift('long-3', 'Shift 3 Long', '18:30:00', '06:00:00');
        $nonShift = $this->shift('non-shift', 'Non Shift', '07:15:00', '16:20:00');

        $this->assertTrue($shift1->overlaps($long1));
        $this->assertTrue($shift2->overlaps($long1));
        $this->assertTrue($shift2->overlaps($long3));
        $this->assertTrue($shift3->overlaps($long3));
        $this->assertTrue($nonShift->overlaps($shift1));
        $this->assertTrue($nonShift->overlaps($shift2));
        $this->assertFalse($shift1->overlaps($shift2));
        $this->assertFalse($long1->overlaps($long3));
    }

    public function test_it_has_clear_labels_for_line_badges(): void
    {
        $this->assertSame('Shift 1', $this->shift('s1', 'Shift 1', '06:00:00', '14:15:00')->displayLabel());
        $this->assertSame('Non Shift', $this->shift('ns', 'Non Shift', '07:15:00', '16:20:00')->displayLabel());
        $this->assertSame('Long Shift 1', $this->shift('ls1', 'Shift 1 Long', '06:00:00', '18:00:00')->displayLabel());
        $this->assertSame('Long Shift 3', $this->shift('ls3', 'Shift 3 Long', '18:30:00', '06:00:00')->displayLabel());
    }

    private function productionShifts(): array
    {
        return [
            $this->shift('shift-1', 'Shift 1', '06:00:00', '14:15:00'),
            $this->shift('shift-2', 'Shift 2', '14:16:00', '22:15:00'),
            $this->shift('shift-3', 'Shift 3', '22:16:00', '06:00:00'),
        ];
    }

    private function shift(string $id, string $name, string $start, string $end): Shift
    {
        return (new Shift())->forceFill([
            'id' => $id,
            'name' => $name,
            'time_start' => $start,
            'time_end' => $end,
        ]);
    }
}
