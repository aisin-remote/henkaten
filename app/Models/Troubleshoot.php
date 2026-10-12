<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Troubleshoot extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'troubleshoots';

    protected $guarded = ['id'];

    public function henkaten()
    {
        return $this->belongsTo(Henkaten::class);    
    }

    /**
     * Isian yang pernah dipakai di satu line, untuk <datalist> di modal
     * troubleshoot.
     *
     * Part diketik bebas, dan hasilnya 495 nilai unik dengan ejaan yang
     * berbeda-beda untuk barang yang sama — "D72f", "OPN D72F", "TCC D72F".
     * Menawarkan yang sudah pernah dipakai menekan itu tanpa memaksa master
     * data baru: yang belum ada tetap boleh diketik.
     *
     * Per line, bukan global: part line DC bukan part line ASIP. Yang terbanyak
     * 67 nilai, jadi cukup ditanam di halaman tanpa endpoint sendiri.
     *
     * @return array<string, \Illuminate\Support\Collection>
     */
    public static function saranIsian($lineId): array
    {
        $kolom = ['part', 'pic_quality', 'pic_safety', 'done_by'];

        $baris = static::whereHas('henkaten', fn ($q) => $q->where('line_id', $lineId))
            ->select($kolom)
            ->distinct()
            ->get();

        return collect($kolom)
            ->mapWithKeys(fn ($k) => [$k => $baris->pluck($k)
                ->map(fn ($nilai) => trim((string) $nilai))
                ->filter()
                ->unique(fn ($nilai) => mb_strtolower($nilai))
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values()])
            ->all();
    }

    public function manBefore()
    {
        return $this->belongsTo(Employee::class, 'employee_before_id');
    }
    
    public function manAfter()
    {
        return $this->belongsTo(Employee::class, 'employee_after_id');
    }
    
    public function picBefore()
    {
        return $this->belongsTo(Employee::class, 'pic_before_id');
    }
    
    public function picAfter()
    {
        return $this->belongsTo(Employee::class, 'pic_after_id');
    }
    
    public function employee()
    {
        return $this->belongsTo(Employee::class, 'done_by_id');
    }
}
