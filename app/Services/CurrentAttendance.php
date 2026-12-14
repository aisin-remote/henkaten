<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CurrentAttendance
{
    public function planning(Builder $query, Carbon $now, iterable $shifts, bool $includeOpenEnded = false): Builder
    {
        $query->whereIn('shift_id', collect($shifts)->pluck('id'));

        return $query->where(function (Builder $query) use ($now, $shifts, $includeOpenEnded) {
            foreach ($shifts as $shift) {
                $date = $shift->occurrenceDate($now);
                $query->orWhere(function (Builder $planned) use ($shift, $date, $includeOpenEnded) {
                    $planned->where('shift_id', $shift->id);
                    if (!$includeOpenEnded) {
                        $planned->plannedAt($date);
                        return;
                    }

                    $planned->whereDate('active_from', '<=', $date)
                        ->where(fn (Builder $end) => $end->whereNull('expired_at')->orWhereDate('expired_at', '>=', $date));
                });
            }
        });
    }

    public function loadRecords(Collection $assignments, Carbon $now): Collection
    {
        $assignments->load(['attendance' => fn ($query) => $query
            ->where('created_at', '>=', $now->copy()->subDay())
            ->where('created_at', '<=', $now)
            ->orderBy('created_at')->orderBy('id')]);

        foreach ($assignments as $assignment) {
            [$start, $end] = $assignment->shift->boundsOn($assignment->shift->occurrenceDate($now));
            $assignment->setRelation('attendance', $assignment->attendance->filter(fn ($record) =>
                $record->created_at->gte($start) && $record->created_at->lt($end))->values());
        }

        return $assignments;
    }
}
