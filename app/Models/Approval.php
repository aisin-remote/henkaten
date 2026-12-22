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

    protected $casts = [
        'jp_approved_at' => 'datetime',
        'ldr_ack_at' => 'datetime',
        'spv_ack_at' => 'datetime',
        'mgr_ack_at' => 'datetime',
        'approved_without_quality' => 'boolean',
        'is_legacy' => 'boolean',
    ];

    public function henkaten()
    {
        return $this->belongsTo(Henkaten::class, 'henkaten_id');
    }

    public static function signed($value): bool
    {
        return filled($value) && $value !== '0';
    }

    public function isOperationallyApproved(): bool
    {
        return $this->is_legacy
            ? self::signed($this->ldr)
            : (self::signed($this->jp) || self::signed($this->ldr));
    }

    public function acknowledgedByRole(string $role): bool
    {
        return match ($role) {
            'LDR' => self::signed($this->ldr),
            'SPV' => self::signed($this->spv),
            'MGR' => self::signed($this->mgr),
            default => false,
        };
    }

    /**
     * Penanda persetujuan tingkat operasional yang menutup status line.
     * Kasus baru ditutup oleh JP; kasus legacy tetap mengikuti kolom LDR.
     */
    public function scopeLeaderSigned($query)
    {
        return $query->where(function ($q) {
            $q->where(fn ($a) => $a->whereNotNull('ldr')->whereNotIn('ldr', ['', '0']))
                ->orWhere(fn ($a) => $a->whereNotNull('jp')->whereNotIn('jp', ['', '0']));
        });
    }

    /**
     * Approval yang sudah lengkap MENURUT alurnya sendiri.
     *
     * - Kasus baru (is_legacy = false): lengkap begitu JP menandatangani.
     *   LDR, SPV, dan MGR bersifat "Mengetahui" (non-blocking).
     * - Kasus legacy (is_legacy = true): mempertahankan aturan lama
     *   (Leader cukup ldr, Supervisor perlu ldr+spv, Manager perlu ketiganya).
     */
    public function scopeLengkap($query)
    {
        $terisi = fn ($q, $kolom) => $q->whereNotNull($kolom)->whereNotIn($kolom, ['', '0']);

        return $query->where(function ($root) use ($terisi) {
            $root->where(function ($modern) use ($terisi) {
                $terisi($modern->where('is_legacy', false), 'jp');
            })->orWhere(function ($legacy) use ($terisi) {
                $terisi($legacy->where('is_legacy', true), 'ldr')
                    ->where(function ($q) use ($terisi) {
                        $q->where('status', 'Leader')
                            ->orWhere(fn ($a) => $terisi($a->where('status', 'Supervisor'), 'spv'))
                            ->orWhere(fn ($a) => $terisi($terisi($a->where('status', 'Manager'), 'spv'), 'mgr'));
                    });
            });
        });
    }
}
