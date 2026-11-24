<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MachineMapPosition extends Model
{
    protected $primaryKey = 'machine_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
