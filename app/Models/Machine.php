<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Machine extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function line()
    {
        return $this->belongsTo(Line::class);
    }

    public function origin()
    {
        return $this->belongsTo(Origin::class);
    }

    public function mapPosition()
    {
        return $this->hasOne(MachineMapPosition::class);
    }
}
