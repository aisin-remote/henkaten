<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Shift extends Model
{
    use HasFactory;
    use HasUuids;

    public const PRODUCTION_NAMES = ['Shift 1', 'Shift 2', 'Shift 3'];

    protected $table = 'shifts';

    protected $guarded = ['id'];

    public function employeeActive()
    {
        return $this->hasMany(EmployeeActive::class);
    }

    public function picActive()
    {
        return $this->hasMany(PicActive::class);
    }

    public function mhActive()
    {
        return $this->hasMany(MhActive::class);
    }

    public function henkaten()
    {
        return $this->hasMany(Henkaten::class);
    }

    public static function activeAt(?Carbon $at = null): Collection
    {
        $at ??= Carbon::now();

        return static::all()
            ->filter(fn (Shift $shift) => $shift->isActiveAt($at))
            ->values();
    }

    public static function currentProductionAt(?Carbon $at = null): ?Shift
    {
        $at ??= Carbon::now();

        return static::resolveProduction(
            static::whereIn('name', self::PRODUCTION_NAMES)->get(),
            $at
        );
    }

    public static function resolveProduction(iterable $shifts, Carbon $at): ?Shift
    {
        $now = self::secondsSinceMidnight($at->format('H:i:s'));

        return collect($shifts)
            ->filter(fn (Shift $shift) => in_array($shift->name, self::PRODUCTION_NAMES, true))
            ->sortBy(function (Shift $shift) use ($now) {
                $start = self::secondsSinceMidnight($shift->time_start);

                return ($now - $start + 86400) % 86400;
            })
            ->first();
    }

    public function isActiveAt(Carbon $at): bool
    {
        $now = self::secondsSinceMidnight($at->format('H:i:s'));
        $start = self::secondsSinceMidnight($this->time_start);
        $end = self::secondsSinceMidnight($this->time_end);

        if ($start === $end) {
            return true;
        }

        return $start < $end
            ? $now >= $start && $now < $end
            : $now >= $start || $now < $end;
    }

    public function occurrenceKey(Carbon $at): string
    {
        return $this->occurrenceDate($at)->toDateString().':'.$this->id;
    }

    public function occurrenceDate(Carbon $at): Carbon
    {
        $startedAt = $at->copy()->startOfDay();

        if (self::secondsSinceMidnight($at->format('H:i:s')) < self::secondsSinceMidnight($this->time_start)) {
            $startedAt->subDay();
        }

        return $startedAt;
    }

    public function boundsOn(Carbon $date): array
    {
        $start = $date->copy()->setTimeFromTimeString($this->time_start);
        $end = $date->copy()->setTimeFromTimeString($this->time_end);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function displayLabel(): string
    {
        return match ($this->name) {
            'Shift 1 Long' => 'Long Shift 1',
            'Shift 3 Long' => 'Long Shift 3',
            default => $this->name,
        };
    }

    public function overlaps(Shift $other): bool
    {
        foreach ($this->dailyRanges() as [$start, $end]) {
            foreach ($other->dailyRanges() as [$otherStart, $otherEnd]) {
                if (max($start, $otherStart) < min($end, $otherEnd)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function dailyRanges(): array
    {
        $start = self::secondsSinceMidnight($this->time_start);
        $end = self::secondsSinceMidnight($this->time_end);

        if ($start === $end) {
            return [[0, 86400]];
        }

        return $start < $end
            ? [[$start, $end]]
            : [[$start, 86400], [0, $end]];
    }

    private static function secondsSinceMidnight($time): int
    {
        $parts = array_map('intval', explode(':', substr((string) $time, 0, 8)));

        return ($parts[0] * 3600) + (($parts[1] ?? 0) * 60) + ($parts[2] ?? 0);
    }
}
