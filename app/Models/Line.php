<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Line extends Model
{
    use HasFactory;
    use HasUuids;
    
    protected $table = 'lines';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('lines.is_active', true);
    }

    public function henkaten()
    {
        return $this->hasMany(Henkaten::class, 'line_id');
    }
    
    public function position()
    {
        return $this->hasMany(Position::class);
    }

    public function employeeActive()
    {
        return $this->hasMany(EmployeeActive::class);
    }

    public function origin()
    {
        return $this->belongsTo(Origin::class);
    }

    /**
     * Line sebelum dan sesudah $id, untuk tombol pindah di halaman detail.
     *
     * Urutannya natural (DCAA2 sebelum DCAA10), bukan alfabet biasa, supaya
     * "berikutnya" berarti hal yang sama dengan urutan di halaman monitor.
     *
     * Ujungnya null, tidak memutar ke awal: tombol yang tidak ada memberi tahu
     * pemakai bahwa dia memang sudah di line pertama atau terakhir.
     *
     * @param  iterable  $lines  line dalam satu origin
     * @return array{0: ?static, 1: ?static}
     */
    public static function tetangga($lines, $id): array
    {
        $urut = collect($lines)
            ->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))
            ->values();

        $i = $urut->search(fn ($line) => $line->id === $id);

        return $i === false ? [null, null] : [$urut->get($i - 1), $urut->get($i + 1)];
    }
}
