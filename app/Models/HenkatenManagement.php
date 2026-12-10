<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class HenkatenManagement extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'henkaten_managements';

    protected $guarded = ['id'];

    public function henkaten()
    {
        return $this->hasMany(Henkaten::class);
    }
}
