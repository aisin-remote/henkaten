<?php

namespace App\Services;

use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\PicActive;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WeeklyPlanningRotation
{
    private const DEFAULT_TARGETS = [
        'Shift 1' => 'Shift 3',
        'Shift 2' => 'Shift 1',
        'Shift 3' => 'Shift 2',
        'Shift 1 Long' => 'Shift 3 Long',
        'Shift 3 Long' => 'Shift 1 Long',
        'Non Shift' => 'Non Shift',
    ];

    public function targets(Collection $shifts): array
    {
        $byName = $shifts->keyBy('name');
        $defaults = [];
        foreach (self::DEFAULT_TARGETS as $source => $target) {
            if (isset($byName[$source], $byName[$target])) {
                $defaults[$byName[$source]->id] = $byName[$target]->id;
            }
        }

        return array_replace($defaults, DB::table('planning_rotation_rules')->pluck('target_shift_id', 'source_shift_id')->all());
    }

    public function saveTargets(array $targets): void
    {
        $rows = [];
        foreach ($targets as $source => $target) {
            $rows[] = ['source_shift_id' => $source, 'target_shift_id' => $target];
        }

        DB::table('planning_rotation_rules')->upsert($rows, ['source_shift_id'], ['target_shift_id']);
    }

    public function rotate(bool $elc = false): array
    {
        $start = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();
        $previousEnd = $start->copy()->subDay()->toDateString();
        $start = $start->toDateString();
        $shifts = Shift::all()->keyBy('id');
        $targets = $this->targets($shifts);

        $counts = ['created' => 0, 'skipped' => 0];
        $elcOrigin = config('planning.elc_origin_id');
        $lines = Line::query()
            ->active()
            ->when($elc, fn ($query) => $query->where('origin_id', $elcOrigin))
            ->when(! $elc && $elcOrigin, fn ($query) => $query->where('origin_id', '<>', $elcOrigin))
            ->orderBy('id')
            ->pluck('id');

        foreach ($lines as $lineId) {
            $result = DB::transaction(function () use ($lineId, $shifts, $targets, $start, $end, $previousEnd) {
                // Lock the parent even when the destination has no planning rows yet.
                $line = Line::active()->whereKey($lineId)->lockForUpdate()->first();
                $counts = ['created' => 0, 'skipped' => 0];
                if (!$line) {
                    return $counts;
                }
                $positionIds = $line->position()->pluck('id')->all();

                foreach ([EmployeeActive::class, PicActive::class, MhActive::class] as $model) {
                    $sources = $model::where('line_id', $lineId)
                        ->whereHas('employee', fn ($employee) => $employee->active())
                        ->whereDate('active_from', '<=', $previousEnd)
                        ->whereDate('expired_at', '>=', $previousEnd)
                        ->orderBy('created_at')->orderBy('id')
                        ->get();
                    $existing = $model::where('line_id', $lineId)
                        ->whereDate('active_from', '<=', $end)
                        ->whereDate('expired_at', '>=', $start)
                        ->with('shift')->get();
                    $ambiguousPositions = $model === EmployeeActive::class
                        ? $sources->groupBy(fn ($source) => $source->shift_id.'|'.$source->pos_id)
                            ->filter(fn ($group) => $group->pluck('employee_id')->unique()->count() > 1)
                            ->keys()->all()
                        : [];

                    if ($ambiguousPositions) {
                        Log::warning('Planning rotation skipped positions with conflicting operators', [
                            'line_id' => $lineId,
                            'source_week_end' => $previousEnd,
                            'positions' => $ambiguousPositions,
                        ]);
                    }

                    foreach ($sources as $source) {
                        $target = $shifts->get($targets[$source->shift_id] ?? '');

                        if (! $target || ($model === EmployeeActive::class && (
                            ! in_array($source->pos_id, $positionIds, true)
                            || in_array($source->shift_id.'|'.$source->pos_id, $ambiguousPositions, true)
                        ))) {
                            $counts['skipped']++;
                            continue;
                        }

                        $occupied = $existing->contains(function ($assignment) use ($model, $source, $target) {
                            if (! $assignment->shift?->overlaps($target)) {
                                return false;
                            }

                            return $model !== EmployeeActive::class
                                || $assignment->pos_id === $source->pos_id;
                        });
                        $employeePlanned = $model === EmployeeActive::class && $model::where('employee_id', $source->employee_id)
                            ->whereDate('active_from', '<=', $end)
                            ->whereDate('expired_at', '>=', $start)
                            ->exists();

                        // Keep manual planning and skip duplicate/conflicting source rows.
                        if ($occupied || $employeePlanned) {
                            $counts['skipped']++;
                            continue;
                        }

                        $attributes = [
                            'employee_id' => $source->employee_id,
                            'line_id' => $lineId,
                            'shift_id' => $target->id,
                            'active_from' => $start,
                            'expired_at' => $end,
                        ];

                        if ($model === EmployeeActive::class) {
                            $attributes['pos_id'] = $source->pos_id;
                        }

                        $created = $model::create($attributes);
                        $existing->push($created->setRelation('shift', $target));
                        $counts['created']++;
                    }
                }

                return $counts;
            });

            $counts['created'] += $result['created'];
            $counts['skipped'] += $result['skipped'];
        }

        return $counts;
    }
}
