<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Origin extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'origins';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function inactiveIds(): array
    {
        $attributes = request()->attributes;
        $key = self::class.'.inactiveIds';
        if (! $attributes->has($key)) {
            $attributes->set($key, static::where('is_active', false)->pluck('id')->all());
        }

        return $attributes->get($key);
    }

    public function line()
    {
        return $this->hasMany(Line::class);
    }

    public function employee()
    {
        return $this->hasMany(Employee::class);
    }

    public function user()
    {
        return $this->hasMany(User::class);
    }
    
    public function pivot()
    {
        return $this->hasMany(Pivot::class);
    }
}
