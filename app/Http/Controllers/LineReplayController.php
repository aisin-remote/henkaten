<?php

namespace App\Http\Controllers;

use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\Shift;
use App\Services\CurrentAttendance;
use App\Services\LineStatusHistory;
use App\Services\ShiftTimeline;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Membaca keadaan satu line pada titik waktu tertentu.
 *
 * Dipisah dari DashboardController yang sudah besar: ini satu-satunya hal yang
 * dikerjakannya, dan jawabannya JSON untuk penggeser waktu di halaman Line.
 */
class LineReplayController extends Controller
{
    public function __construct(
        private LineStatusHistory $riwayat,
        private CurrentAttendance $attendance,
    ) {
    }

    public function timeline(Request $request, string $lineId, ShiftTimeline $timeline): JsonResponse
    {
        $line = $this->lineFor($request, $lineId);

        return response()->json($timeline->forLine($line, now()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function state(Request $request, string $lineId): JsonResponse
    {
        $line = $this->lineFor($request, $lineId);
        $validated = $request->validate(['at' => 'nullable|string|max:64|date']);

        /*
         * Dikonversi ke zona aplikasi, BUKAN dipakai apa adanya.
         *
         * Penggeser mengirim at.toISOString() yang selalu UTC ("...08:11:18Z").
         * Carbon mempertahankan zona itu, lalu query membandingkannya dengan
         * changed_at yang tersimpan sebagai waktu lokal — jadi meleset 7 jam
         * dan seluruh riwayat 7 jam terakhir terbaca "belum tercatat".
         */
        $at = isset($validated['at'])
            ? Carbon::parse($validated['at'], config('app.timezone'))->setTimezone(config('app.timezone'))
            : Carbon::now();

        // Tidak ada gunanya menanyakan masa depan; dibatasi ke sekarang supaya
        // penggeser tidak bisa menampilkan keadaan yang belum terjadi.
        if ($at->isFuture()) {
            $at = Carbon::now();
        }

        $perTipe = $this->riwayat->stateAtForLine($line->id, $at);
        $tercatat = array_values(array_filter($perTipe));

        return response()->json([
            'line' => ['id' => $line->id, 'name' => $line->name],
            'at' => $at->toIso8601String(),
            'ada_riwayat' => $tercatat !== [],
            'status' => $perTipe,
            'terburuk' => $tercatat === [] ? null : LineStatusHistory::worst($tercatat),
            'operator' => $this->rosterPada($line, $at),
        ]);
    }

    private function rosterPada(Line $line, Carbon $at): array
    {
        $query = EmployeeActive::with(['employee:id,name,npk', 'pos:id,pos'])->where('line_id', $line->id);

        return $this->attendance->planning($query, $at, Shift::activeAt($at), includeOpenEnded: true)
            ->select(['employee_id', 'pos_id'])
            ->get()
            ->map(fn ($a) => [
                'nama' => $a->employee->name ?? '-',
                'npk' => $a->employee->npk ?? null,
                'pos' => $a->pos->pos ?? null,
            ])
            ->sortBy('pos', SORT_NATURAL)
            ->values()
            ->all();
    }

    /**
     * Rentang shift atau tanggal pilihan, beserta perubahan 4M di dalamnya.
     */
    public function range(Request $request, string $lineId): JsonResponse
    {
        $line = $this->lineFor($request, $lineId);
        $scope = $request->validate([
            'period' => 'nullable|in:current,previous',
            'day' => 'nullable|date_format:Y-m-d|before_or_equal:today',
        ]);
        [$dari, $sampai] = $this->riwayat->rangeLine($line->id);
        $now = Carbon::now();
        $shifts = Shift::whereIn('name', Shift::PRODUCTION_NAMES)->get();
        $current = Shift::resolveProduction($shifts, $now);
        $currentStart = $current ? $current->boundsOn($current->occurrenceDate($now))[0] : null;
        $before = $currentStart?->copy()->subSecond();
        $previous = $before ? Shift::resolveProduction($shifts, $before) : null;
        $period = $scope['period'] ?? 'current';
        $shift = null;

        if (isset($scope['day'])) {
            $start = Carbon::parse($scope['day'], config('app.timezone'))->startOfDay();
            $end = $start->copy()->endOfDay()->min($now);
        } elseif ($period === 'previous' && $previous) {
            [$start, $end] = $previous->boundsOn($previous->occurrenceDate($before));
            $end = $end->subSecond()->min($before);
            $shift = $previous->displayLabel();
        } else {
            $start = $currentStart ?? $now->copy()->startOfDay();
            $end = $now;
            $shift = $current?->displayLabel();
        }

        $events = $this->riwayat->eventsForLine($line->id, $start, $end);

        return response()->json([
            'dari' => $dari?->toIso8601String(),
            'sampai' => $sampai?->toIso8601String(),
            'sekarang' => $now->toIso8601String(),
            'start' => $start->toIso8601String(),
            'end' => $end->toIso8601String(),
            'shift' => $shift,
            'previous_available' => $previous !== null,
            'opening_alerts' => $this->riwayat->openingAlertsForLine($line->id, $start, $end),
            'events' => $events->take(100)->map(fn ($event) => [
                'at' => $event->changed_at->toIso8601String(), 'type' => $event->type, 'status' => $event->to_status,
            ])->values(),
            'events_truncated' => $events->count() > 100,
        ]);
    }

    private function lineFor(Request $request, string $lineId): Line
    {
        return Line::whereIn('origin_id', $request->user()->activeOriginIds())->findOrFail($lineId, ['id', 'name']);
    }
}
