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

    public static function signed($value): bool
    {
        return filled($value) && $value !== '0';
    }

    public function scopeLeaderSigned($query)
    {
        return $query->whereNotNull('ldr')->whereNotIn('ldr', ['', '0']);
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
        $terisi = fn ($q, $kolom) => $q->whereNotNull($kolom)->whereNotIn($kolom, ['', '0']);

        return $query->leaderSigned()->where(function ($q) use ($terisi) {
            $q->where('status', 'Leader')->orWhere(function ($a) use ($terisi) {
                $terisi($a->where('status', 'Supervisor'), 'spv');
            })->orWhere(function ($a) use ($terisi) {
                $terisi($terisi($a->where('status', 'Manager'), 'spv'), 'mgr');
            });
        });
    }
}
