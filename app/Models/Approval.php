<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Approval extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'approvals';

    protected $guarded = ['id'];

    public function henkaten()
    {
        return $this->belongsTo(Henkaten::class, 'henkaten_id');
    }

    /**
     * Approval yang sudah lengkap MENURUT LEVELNYA SENDIRI.
     *
     * Persetujuan di sini bertingkat, dan kolom status yang menentukan sampai
     * mana: Leader cukup ldr, Supervisor perlu ldr+spv, Manager perlu ketiganya.
     * Datanya konsisten penuh — dari 5.023 baris, yang berstatus Leader tidak
     * satu pun pernah mengisi spv/mgr, dan memang tidak perlu.
     *
     * Menuntut ketiganya pada semua baris membuat ~83% riwayat terhitung sebagai
     * belum selesai padahal sudah beres.
     *
     * Baris berstatus kosong TIDAK dianggap lengkap. Sempat dikira data lama,
     * ternyata sebaliknya: ke-54 baris semacam itu di produksi semuanya
     * is_done = 0 dan yang terbaru dibuat hari ini. Status kosong berarti belum
     * ada seorang pun yang menyetujui — justru yang paling perlu terhitung.
     */
    public function scopeLengkap($query)
    {
        $terisi = fn ($q, $kolom) => $q->whereNotNull($kolom)->where($kolom, '!=', '');

        return $query->where(function ($q) use ($terisi) {
            $q->where(function ($a) use ($terisi) {
                $terisi($a->where('status', 'Leader'), 'ldr');
            })->orWhere(function ($a) use ($terisi) {
                $terisi($terisi($a->where('status', 'Supervisor'), 'ldr'), 'spv');
            })->orWhere(function ($a) use ($terisi) {
                $terisi($terisi($terisi($a->where('status', 'Manager'), 'ldr'), 'spv'), 'mgr');
            });
        });
    }
}
