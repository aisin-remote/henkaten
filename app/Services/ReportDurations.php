<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportDurations
{
    public static function summarize(Collection $records, ?Carbon $asOf = null): array
    {
        $asOf ??= now();
        $times = $records->mapWithKeys(function ($record) use ($asOf) {
            $handling = self::seconds($record['date'], $record['handled_at']);
            $complete = (bool) $record['approval_lengkap'];
            $pending = $handling !== null && ! $complete;

            return [$record['id'] => [
                'handling' => $handling,
                'approval' => $handling !== null
                    ? self::seconds($record['handled_at'], $pending ? $asOf : $record['approved_at']) : null,
                'resolution' => $complete ? self::seconds($record['date'], $record['approved_at']) : null,
                'approval_pending' => $pending,
            ]];
        });

        $averages = [];
        foreach (['handling', 'approval', 'resolution'] as $stage) {
            $seconds = $times->when($stage === 'approval', fn ($rows) => $rows->where('approval_pending', false))
                ->pluck($stage)->filter(fn ($value) => $value !== null);
            $averages[$stage] = [
                'hours' => $seconds->isNotEmpty() ? round($seconds->avg() / 3600, 1) : null,
                'count' => $seconds->count(),
            ];
        }

        return ['averages' => $averages, 'records' => $times];
    }

    private static function seconds(mixed $from, mixed $to): ?int
    {
        if (blank($from) || blank($to)) {
            return null;
        }

        try {
            $seconds = Carbon::parse($from)->diffInSeconds(Carbon::parse($to), false);
        } catch (\Exception) {
            return null;
        }

        return $seconds >= 0 ? $seconds : null;
    }
}
