<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Pivot extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'pivots';

    protected $guarded = ['id'];

    /** Ambil penanggung jawab terakhir yang berlaku sampai tanggal tersebut. */
    public static function briefingPerson(string $originId, string $relation, $date = null): ?Employee
    {
        $column = [
            'supervisor' => 'supervisor_id',
            'firstPic' => 'first_pic_id',
            'secondPic' => 'second_pic_id',
        ][$relation] ?? throw new \InvalidArgumentException('Jabatan briefing tidak dikenal.');

        $pivot = static::with($relation)
            ->where('origin_id', $originId)
            ->whereNotNull($column)
            ->when($date, fn ($query) => $query->whereDate('active_date', '<=', $date))
            ->orderByDesc('active_date')
            ->orderByDesc('updated_at')
            ->first();

        return $pivot?->getRelation($relation);
    }

    public function theme()
    {
        return $this->belongsTo(Theme::class);
    }
    
    public function supervisor()
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }
    
    public function firstPic()
    {
        return $this->belongsTo(Employee::class, 'first_pic_id');
    }
    
    public function secondPic()
    {
        return $this->belongsTo(Employee::class, 'second_pic_id');
    }

    public function origin()
    {
        return $this->belongsTo(Origin::class);
    }
}
