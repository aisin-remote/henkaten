<?php

namespace App\Services;

use App\Models\Henkaten;
use App\Models\HenkatenReference;
use App\Models\Machine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class HenkatenNumber
{
    public static function assign(Henkaten $incident, ?Machine $machine = null): HenkatenReference
    {
        return DB::transaction(function () use ($incident, $machine) {
            $date = Carbon::parse($incident->created_at ?? $incident->date ?? now())
                ->timezone(config('app.timezone'))->toDateString();
            // Upsert takes an exclusive lock; INSERT IGNORE can deadlock on lock promotion.
            DB::table('henkaten_number_sequences')->upsert([['date' => $date, 'last_number' => 0]], ['date'], ['date']);
            $counter = DB::table('henkaten_number_sequences')->where('date', $date)->lockForUpdate()->first();
            $existing = HenkatenReference::whereKey($incident->id)->lockForUpdate()->first();
            if ($existing) {
                $incident->setRelation('reference', $existing);

                return $existing;
            }
            $number = $counter->last_number + 1;
            DB::table('henkaten_number_sequences')->where('date', $date)->update(['last_number' => $number]);
            $reference = HenkatenReference::create([
                'henkaten_id' => $incident->id,
                'case_number' => 'HK-'.str_replace('-', '', $date).'-'.str_pad($number, 3, '0', STR_PAD_LEFT),
                'machine_id' => $machine?->id, 'machine_code' => $machine?->code, 'machine_name' => $machine?->name,
                'line_name' => $incident->line?->name,
            ]);
            $incident->setRelation('reference', $reference);

            return $reference;
        }, 3);
    }
}
