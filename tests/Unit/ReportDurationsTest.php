<?php

namespace Tests\Unit;

use App\Services\ReportDurations;
use Carbon\Carbon;
use Tests\TestCase;

class ReportDurationsTest extends TestCase
{
    public function test_handling_includes_pending_cases_but_approval_average_only_includes_completed_cases(): void
    {
        $result = ReportDurations::summarize(collect([
            $this->record('closed', '2026-10-01 08:00', '2026-10-01 10:00', '2026-10-01 14:00', true),
            $this->record('pending', '2026-10-01 09:00', '2026-10-01 13:00', '2026-10-01 09:00', false),
            $this->record('unhandled', '2026-10-01 07:00', null, null, false),
        ]), Carbon::parse('2026-10-01 18:00'));

        $this->assertSame(['hours' => 3.0, 'count' => 2], $result['averages']['handling']);
        $this->assertSame(['hours' => 4.0, 'count' => 1], $result['averages']['approval']);
        $this->assertSame(['hours' => 6.0, 'count' => 1], $result['averages']['resolution']);
        $this->assertSame(5 * 3600, $result['records']['pending']['approval']);
        $this->assertTrue($result['records']['pending']['approval_pending']);
        $this->assertNull($result['records']['pending']['resolution']);
        $this->assertNull($result['records']['unhandled']['handling']);
        $this->assertNull($result['records']['unhandled']['approval']);
    }

    public function test_missing_and_invalid_dates_are_excluded_while_zero_duration_remains_valid(): void
    {
        $result = ReportDurations::summarize(collect([
            $this->record('zero', '2026-10-01 08:00', '2026-10-01 08:00', '2026-10-01 08:00', true),
            $this->record('missing', null, null, null, true),
            $this->record('invalid', 'not a date', '2026-10-01 08:00', null, false),
            $this->record('backwards', '2026-10-01 10:00', '2026-10-01 09:00', '2026-10-01 08:00', true),
        ]), Carbon::parse('2026-10-01 18:00'));

        foreach ($result['averages'] as $average) {
            $this->assertSame(['hours' => 0.0, 'count' => 1], $average);
        }
        $this->assertNull($result['records']['backwards']['handling']);
        $this->assertNull($result['records']['backwards']['approval']);
        $this->assertNull($result['records']['backwards']['resolution']);
    }

    public function test_empty_report_has_no_averages(): void
    {
        $result = ReportDurations::summarize(collect(), Carbon::parse('2026-10-01 18:00'));

        foreach ($result['averages'] as $average) {
            $this->assertSame(['hours' => null, 'count' => 0], $average);
        }
        $this->assertTrue($result['records']->isEmpty());
    }

    private function record(string $id, ?string $date, ?string $handledAt, ?string $approvedAt, bool $complete): array
    {
        return ['id' => $id, 'date' => $date, 'handled_at' => $handledAt,
            'approved_at' => $approvedAt, 'approval_lengkap' => $complete];
    }
}
