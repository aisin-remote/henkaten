<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PicActive extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'pic_active';

    protected $guarded = ['id'];

    public function scopePlannedAt(Builder $query, ?Carbon $at = null): Builder
    {
        $date = ($at ?? Carbon::now())->toDateString();

        return $query
            ->whereDate('active_from', '<=', $date)
            ->whereDate('expired_at', '>=', $date);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function line()
    {
        return $this->belongsTo(Line::class);
    }

    public function attendance()
    {
        return $this->hasMany(PicAttendance::class);
    }
}
