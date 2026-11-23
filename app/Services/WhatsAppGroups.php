<?php

namespace App\Services;

use App\Models\Origin;
use App\Models\SystemSetting;

class WhatsAppGroups
{
    public static function all(bool $includeInactive = false): array
    {
        $originIds = ($includeInactive ? Origin::query() : Origin::active())->pluck('id')->all();
        $defaults = array_intersect_key(config('services.whatsapp.groups', []), array_flip($originIds));
        $overrides = SystemSetting::where('key', SystemSetting::WHATSAPP_GROUP_ID)
            ->whereIn('origin_id', $originIds)->pluck('value', 'origin_id')->all();

        // An explicitly empty override disables this origin, including its server default.
        return array_filter(array_replace($defaults, $overrides));
    }

    public static function forOrigin(?string $originId): ?string
    {
        return $originId ? (self::all()[$originId] ?? null) : null;
    }
}
