<?php

namespace Database\Seeders;

use App\Models\Origin;
use Illuminate\Database\Seeder;

class OriginSeeder extends Seeder
{
    public const DEFAULT_ORIGINS = [
        'DC',
        'MA',
        'ASSY',
        'ELECTRIC',
    ];

    public function run(): void
    {
        foreach (self::DEFAULT_ORIGINS as $name) {
            $existing = Origin::where('name', $name)->first();

            if (! $existing) {
                Origin::create([
                    'name' => $name,
                    'is_active' => true,
                ]);
            } elseif (! $existing->is_active) {
                $existing->update(['is_active' => true]);
            }
        }
    }
}
