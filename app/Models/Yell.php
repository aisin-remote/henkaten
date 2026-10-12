<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Yell extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'yells';

    protected $guarded = ['id'];

    /**
     * Yel-yel adalah jadwal bulanan: angka tanggalnya berulang setiap bulan.
     */
    public function scopeForCalendarDate(Builder $query, $date): Builder
    {
        return $query->whereDay('date', Carbon::parse($date)->day);
    }

    public function dayOfMonth(): int
    {
        return Carbon::parse($this->date)->day;
    }

    public function pivot()
    {
        return $this->hasMany(Pivot::class);
    }
}
