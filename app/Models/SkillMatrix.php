<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use App\Models\Concerns\MilikOrigin;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SkillMatrix extends Model
{
    use HasFactory;
    use HasUuids;
    use MilikOrigin;

    protected $table = 'skill_matrix';

    protected $guarded = ['id'];
}
