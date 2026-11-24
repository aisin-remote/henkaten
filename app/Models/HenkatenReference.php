<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HenkatenReference extends Model
{
    protected $primaryKey = 'henkaten_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
