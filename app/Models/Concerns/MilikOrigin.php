<?php

namespace App\Models\Concerns;

/**
 * Dokumen yang dipisah per plant: OPL, Standard, Skill Matrix.
 *
 * origin_id yang null berarti "berlaku semua plant", bukan "tanpa pemilik" —
 * itu keadaan dokumen yang sudah ada sebelum pemisahan ini, dan dokumen seperti
 * itu harus tetap terlihat oleh semua orang, bukan hilang dari semuanya.
 */
trait MilikOrigin
{
    public function scopeMilikOrigin($query, $originId)
    {
        return $query->where(fn ($q) => $q->where('origin_id', $originId)->orWhereNull('origin_id'));
    }

    public function origin()
    {
        return $this->belongsTo(\App\Models\Origin::class);
    }
}
