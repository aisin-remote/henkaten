<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeActive extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'employee_active';

    protected $guarded = ['id'];

    public function scopePlannedAt(Builder $query, ?Carbon $at = null): Builder
    {
        $date = ($at ?? Carbon::now())->toDateString();

        return $query
            ->whereDate('active_from', '<=', $date)
            ->whereDate('expired_at', '>=', $date);
    }

    public static function findPositionConflict(
        string $lineId,
        Shift $shift,
        string $activeFrom,
        string $expiredAt,
        array $positionIds,
        array $ignoredIds = []
    ): ?self {
        if ($positionIds === []) {
            return null;
        }

        return static::query()
            ->with('shift')
            ->where('line_id', $lineId)
            ->whereIn('pos_id', $positionIds)
            ->whereDate('active_from', '<=', $expiredAt)
            ->whereDate('expired_at', '>=', $activeFrom)
            ->when($ignoredIds, fn (Builder $query) => $query->whereNotIn('id', $ignoredIds))
            ->lockForUpdate()
            ->get()
            ->first(fn (EmployeeActive $assignment) => $assignment->shift?->overlaps($shift));
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }
    
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
    
    public function pos()
    {
        return $this->belongsTo(Position::class);
    }
    
    public function line()
    {
        return $this->belongsTo(Line::class);
    }

    public function attendance()
    {
        return $this->hasMany(Attendance::class);
    }
}
