<?php

namespace App\Services;

use App\Models\Henkaten;
use App\Models\Line;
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

    public function sync(Line $line, string $type, string $fallback = 'running'): string
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown 4M type [$type].");
        }

        $status = self::resolve(
            Henkaten::where('line_id', $line->id)
                ->where('4M', $type)
                ->where('is_done', '0')
                ->pluck('status'),
            $fallback
        );

        $line->setAttribute('status_'.$type, $status);

        return $status;
    }

    public function syncAll(Line $line, string $fallback = 'running'): array
    {
        if (! in_array($fallback, ['running', 'off'], true)) {
            throw new InvalidArgumentException("Unknown line fallback [$fallback].");
        }

        $statuses = [];

        foreach (self::TYPES as $type) {
            $statuses[$type] = $this->sync($line, $type, $fallback);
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

    public function syncShift(?Carbon $at = null): int
    {
        $at ??= Carbon::now();
        $shift = Shift::currentProductionAt($at);

        if (! $shift) {
            return 0;
        }

        $shiftKey = $shift->occurrenceKey($at);
        $updatedStatuses = 0;

        $lineIds = Line::whereNull('status_shift_key')
            ->orWhere('status_shift_key', '!=', $shiftKey)
            ->pluck('id');

        foreach ($lineIds as $lineId) {
            $updatedStatuses += DB::transaction(function () use ($lineId, $shiftKey) {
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

                $this->syncAll($line);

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

        if ($updatedStatuses > 0) {
            $this->notifier->afterCommit();
        }

        return $updatedStatuses;
    }
}
