<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HenkatenQualityInspection extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_NG_HOLD = 'ng_hold';

    public const SCOPE_PLANT_ONLY = 'plant_only';
    public const SCOPE_CROSS_PLANT = 'cross_plant';

    protected $table = 'henkaten_quality_inspections';

    protected $guarded = ['id'];

    protected $casts = [
        'inspected_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function henkaten()
    {
        return $this->belongsTo(Henkaten::class, 'henkaten_id');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isNgHold(): bool
    {
        return $this->status === self::STATUS_NG_HOLD;
    }

    public function isCrossPlantAllowed(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->judgement_scope === self::SCOPE_CROSS_PLANT;
    }

    public static function scopeBadgeLabel(string $state, ?string $originName = null): string
    {
        $origin = mb_strtoupper(trim((string) $originName)) ?: 'PLANT';

        return match ($state) {
            self::STATUS_APPROVED => 'Quality Approved (Cross-Plant OK)',
            self::STATUS_NG_HOLD => "NG HOLD · Internal {$origin} Only",
            'legacy' => 'Legacy',
            default => "INTERNAL {$origin} ONLY",
        };
    }
}
