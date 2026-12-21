<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class ManpowerReport
{
    public static function summarize(Collection $incidents, Carbon $start, Carbon $until, ?Carbon $asOf = null): array
    {
        $asOf ??= now();
        $lines = [];
        $employees = [];
        $cases = 0;
        $seconds = 0;

        foreach ($incidents as $incident) {
            $period = $incident->manPeriod;
            if (!$period || $period->parent_id || $period->starts_at->gt($asOf) || $period->starts_at->gte($until)) {
                continue;
            }

            $actualEnd = min($period->ended_at ?? $period->expected_end_at, $asOf, $until);
            $actualStart = max($period->starts_at, $start);
            if ($actualEnd->lt($actualStart) || ($actualEnd->eq($start) && $period->starts_at->lt($start))) {
                continue;
            }

            $people = $incident->operatorReplacements->flatMap(fn ($replacement) => [
                ['id' => $replacement->employee_after_id, 'employee' => $replacement->manAfter],
                ['id' => $replacement->pic_after_id, 'employee' => $replacement->picAfter],
            ])->filter(fn ($entry) => filled($entry['id']))->unique('id');
            if ($people->isEmpty()) {
                continue;
            }

            $duration = $actualStart->diffInSeconds($actualEnd);
            $totalDuration = $duration * $people->count();
            $cases++;
            $seconds += $totalDuration;
            $lineId = $incident->line_id;
            $lines[$lineId] ??= ['name' => $incident->line?->name ?? 'Line tidak tersedia', 'count' => 0, 'seconds' => 0];
            $lines[$lineId]['count']++;
            $lines[$lineId]['seconds'] += $totalDuration;

            foreach ($people as $entry) {
                $id = $entry['id'];
                $employee = $entry['employee'];
                $employees[$id] ??= ['name' => $employee?->name ?? 'Karyawan tidak tersedia', 'npk' => $employee?->npk,
                    'count' => 0, 'seconds' => 0];
                $employees[$id]['count']++;
                $employees[$id]['seconds'] += $duration;
            }
        }

        $ranking = fn ($items) => collect($items)->sortBy([['count', 'desc'], ['seconds', 'desc'], ['name', 'asc']])->values();

        return [
            'cases' => $cases,
            'people' => count($employees),
            'seconds' => $seconds,
            'lines' => $ranking($lines),
            'employees' => $ranking($employees),
        ];
    }
}
