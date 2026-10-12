<?php

namespace App\Models;

use App\Models\Concerns\MilikOrigin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Opl extends Model
{
    use HasFactory;
    use HasUuids;
    use MilikOrigin;

    protected $table = 'opl';

    protected $guarded = ['id'];
}
