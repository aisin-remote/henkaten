<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HenkatenManPeriod extends Model
{
    protected $primaryKey = 'henkaten_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'starts_at' => 'datetime',
        'expected_end_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function incident()
    {
        return $this->belongsTo(Henkaten::class, 'henkaten_id');
    }

    public function scopeActiveAt($query, $at)
    {
        return $query->whereNull('ended_at')->where('starts_at', '<=', $at)
            ->where('expected_end_at', '>', $at);
    }

    public function isOpenAt($at): bool
    {
        return !$this->ended_at && $this->expected_end_at->gt($at);
    }

    public function scopeForCase($query, string $id)
    {
        return $query->where(fn ($group) => $group->where('henkaten_id', $id)->orWhere('parent_id', $id));
    }
}
