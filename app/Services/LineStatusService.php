<?php

namespace App\Services;

use App\Models\Henkaten;
use App\Models\Line;
use App\Models\HenkatenManPeriod;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LineStatusService
{
    public const TYPES = ['man', 'method', 'material', 'machine'];

    public function __construct(private DashboardNotifier $notifier)
    {
    }

    public function sync(Line $line, string $type, string $fallback = 'running', ?Carbon $at = null): string
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown 4M type [$type].");
        }

        $incidents = Henkaten::where('line_id', $line->id)->where('4M', $type)->operationallyOpen($at);
        $status = self::resolve($incidents->pluck('status'), $fallback);

        $line->setAttribute('status_'.$type, $status);

        return $status;
    }

    public function syncAll(Line $line, string $fallback = 'running', ?Carbon $at = null): array
    {
        if (! in_array($fallback, ['running', 'off'], true)) {
            throw new InvalidArgumentException("Unknown line fallback [$fallback].");
        }

        $statuses = [];

        foreach (self::TYPES as $type) {
            $statuses[$type] = $this->sync($line, $type, $fallback, $at);
        }

        return $statuses;
    }

    public static function resolve(iterable $statuses, string $fallback = 'running'): string
    {
        $statuses = collect($statuses);

        if ($statuses->contains('stop')) {
            return 'stop';
        }

        if ($statuses->contains('henkaten')) {
            return 'henkaten';
        }

        return $fallback;
    }

    public function endManPeriod(Henkaten $incident, Carbon $at, bool $scheduled = false): int
    {
        return DB::transaction(function () use ($incident, $at, $scheduled) {
            $lines = Line::where('origin_id', $incident->line->origin_id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $periods = HenkatenManPeriod::forCase($incident->id)->with('incident')->lockForUpdate()->get();
            $main = $periods->firstWhere('henkaten_id', $incident->id);
            if (!$main || $main->ended_at || ($scheduled && $main->expected_end_at->gt($at))) {
                return 0;
            }
            abort_if($main->starts_at->gt($at), 422, 'Periode belum dimulai.');
            $endedAt = $main->expected_end_at->lt($at) ? $main->expected_end_at : $at;
            foreach ($periods as $period) {
                if (!$period->ended_at) {
                    $period->update(['ended_at' => $endedAt]);
                    $period->incident?->touch();
                }
            }
            $changed = 0;
            foreach ($periods->pluck('incident.line_id')->filter()->unique() as $lineId) {
                if ($line = $lines->get($lineId)) {
                    $this->sync($line, 'man', 'running', $at);
                    if ($line->isDirty('status_man')) {
                        $line->save();
                        $changed++;
                    }
                }
            }
            if (!$scheduled) {
                $this->notifier->afterCommit();
            }
            return $changed;
        });
    }

    public function syncShift(?Carbon $at = null): int
    {
        $at ??= Carbon::now();
        $updatedStatuses = 0;
        $expired = HenkatenManPeriod::whereNull('parent_id')->whereNull('ended_at')
            ->where('expected_end_at', '<=', $at)->with('incident.line')->get();
        foreach ($expired as $period) {
            if ($period->incident?->line) {
                $updatedStatuses += $this->endManPeriod($period->incident, $at, true);
            }
        }
        // Repair a stale RUNNING status even if this shift was already synced.
        // Only revisit affected types so a retained status elsewhere is untouched.
        $activeTypes = Henkaten::operationallyOpen($at)
            ->where(function ($cases) {
                $cases->whereHas('manPeriod');
                foreach (['machine', 'method', 'material'] as $type) {
                    $cases->orWhere(fn ($q) => $q->where('4M', $type)
                        ->whereHas('line', fn ($line) => $line->where('status_'.$type, 'running')));
                }
            })->distinct()->get(['line_id', '4M'])->groupBy('line_id');
        foreach ($activeTypes as $lineId => $cases) {
            $updatedStatuses += DB::transaction(function () use ($lineId, $cases, $at) {
                $line = Line::whereKey($lineId)->lockForUpdate()->first();
                if (!$line) {
                    return 0;
                }
                foreach ($cases->pluck('4M') as $type) {
                    $this->sync($line, $type, $line->{'status_'.$type}, $at);
                }
                if (!$line->isDirty()) {
                    return 0;
                }
                $line->save();
                return 1;
            });
        }
        $shift = Shift::currentProductionAt($at);

        if (! $shift) {
            if ($updatedStatuses > 0 || $expired->isNotEmpty()) {
                $this->notifier->afterCommit();
            }
            return $updatedStatuses;
        }

        $shiftKey = $shift->occurrenceKey($at);
        $lineIds = Line::whereNull('status_shift_key')
            ->orWhere('status_shift_key', '!=', $shiftKey)
            ->pluck('id');

        foreach ($lineIds as $lineId) {
            $updatedStatuses += DB::transaction(function () use ($lineId, $shiftKey, $at) {
                $line = Line::whereKey($lineId)->lockForUpdate()->first();

                if (! $line || $line->status_shift_key === $shiftKey) {
                    return 0;
                }

                // The first run only records the active shift, so deployment cannot
                // unexpectedly clear an in-progress Henkaten halfway through a shift.
                if ($line->status_shift_key === null) {
                    $line->status_shift_key = $shiftKey;
                    $line->save();

                    return 0;
                }

                $this->syncAll($line, 'running', $at);

                $statusChanged = $line->isDirty([
                    'status_man',
                    'status_method',
                    'status_material',
                    'status_machine',
                ]);

                $line->status_shift_key = $shiftKey;
                $line->save();

                return $statusChanged ? 1 : 0;
            });
        }

        if ($updatedStatuses > 0 || $expired->isNotEmpty()) {
            $this->notifier->afterCommit();
        }

        return $updatedStatuses;
    }
}
