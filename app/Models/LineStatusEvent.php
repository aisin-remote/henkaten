<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu perpindahan status 4M pada sebuah line.
 *
 * Hanya ditambah. Tidak ada jalur update atau delete di aplikasi — kalau
 * riwayatnya bisa diubah, ia berhenti menjadi riwayat.
 */
class LineStatusEvent extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'line_status_events';

    protected $guarded = ['id'];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function line()
    {
        return $this->belongsTo(Line::class);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }
}
