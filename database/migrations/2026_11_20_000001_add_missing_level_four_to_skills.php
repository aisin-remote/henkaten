<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $groups = DB::table('skills')->select('origin_id', 'name')
                ->groupBy('origin_id', 'name')
                ->havingRaw("SUM(CASE WHEN level = '4' THEN 1 ELSE 0 END) = 0")
                ->get();

            foreach ($groups as $group) {
                $levels = DB::table('skills')->where('origin_id', $group->origin_id)->where('name', $group->name)
                    ->lockForUpdate()->pluck('level')
                    ->map(fn ($level) => (string) $level)->sort()->values()->all();

                if ($levels !== ['0', '1', '2', '3'] && $levels !== ['1', '2', '3']) {
                    continue;
                }

                // Do not renumber existing levels: employee/minimum skills may already reference them.
                DB::table('skills')->insert([
                    'id' => (string) Str::orderedUuid(),
                    'origin_id' => $group->origin_id,
                    'name' => $group->name,
                    'level' => '4',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Keep level 4: employee and planning data can reference it after deployment.
    }
};
