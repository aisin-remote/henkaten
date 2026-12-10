<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;

class Employee extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'employees';

    protected $guarded = ['id'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereRaw('LOWER(employees.status) = ?', ['active']);
    }

    public function supervisorPivot()
    {
        return $this->hasMany(Pivot::class, 'supervisor_id');
    }
    
    public function firstPicPivot()
    {
        return $this->hasMany(Pivot::class, 'first_pic_id');
    }
    
    public function secondPicPivot()
    {
        return $this->hasMany(Pivot::class, 'second_pic_id');
    }
    
    public function employeeActive()
    {
        return $this->hasMany(EmployeeActive::class);
    }

    public function picActive()
    {
        return $this->hasMany(PicActive::class);
    }
    
    public function mhActive()
    {
        return $this->hasMany(MhActive::class);
    }

    public function manBefore()
    {
        return $this->hasMany(Troubleshoot::class, 'employee_before_id');
    }
    
    public function manAfter()
    {
        return $this->hasMany(Troubleshoot::class, 'employee_after_id');
    }
    
    public function picBefore()
    {
        return $this->hasMany(Troubleshoot::class, 'pic_before_id');
    }
    
    public function picAfter()
    {
        return $this->hasMany(Troubleshoot::class, 'pic_after_id');
    }
    
    public function troubleshoot()
    {
        return $this->hasMany(Troubleshoot::class);
    }
    
    public function employeeSkill()
    {
        return $this->hasMany(EmployeeSkill::class);
    }

    public function qualificationLevels(): Collection
    {
        return $this->employeeSkill->pluck('skill')->filter()
            ->groupBy(fn (Skill $skill) => $skill->qualificationKey())
            ->map(fn ($skills) => (int) $skills->max('level'));
    }

    public function minimumSkillError(Line $line, string $pos, Collection $requirements): ?string
    {
        if ($this->origin_id !== $line->origin_id) {
            return 'Operator pada pos '.$pos.' tidak sesuai dengan origin line!';
        }
        $levels = $this->qualificationLevels();
        foreach ($requirements as $requirement) {
            $skill = $requirement->skill;
            if (! $skill) {
                return 'Minimum skill pos '.$pos.' tidak valid. Periksa Master Minimum Skill!';
            }
            $actual = $levels->get($skill->qualificationKey());
            $minimum = (int) $skill->level;
            if ($actual === null || $actual < $minimum) {
                $level = $actual === null ? 'belum memiliki skill ini' : 'level '.$actual;
                return 'Pos '.$pos.': '.$this->name.' ('.$skill->name.') '.$level.'; minimum level '.$minimum.'.';
            }
        }

        return null;
    }

    public function origin()
    {
        return $this->belongsTo(Origin::class);
    }
}
