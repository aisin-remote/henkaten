<?php

namespace App\Services;

use App\Models\Line;
use App\Models\LineStatusEvent;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Membaca keadaan status 4M pada satu titik waktu.
 *
 * Pasangan dari LineStatusObserver: observer yang menulis, ini yang membaca.
 */
class LineStatusHistory
{
    public function stateAtForLine(string $lineId, Carbon $at): array
    {
        $state = DB::query();

        foreach (LineStatusService::TYPES as $type) {
            $state->selectSub(LineStatusEvent::query()->select('to_status')
                ->where('line_id', $lineId)->where('type', $type)->where('changed_at', '<=', $at)
                ->orderByDesc('changed_at')->orderByDesc('id')->limit(1), $type);
        }

        return (array) $state->first();
    }

    public function eventsForLine(string $lineId, Carbon $start, Carbon $end): Collection
    {
        return LineStatusEvent::where('line_id', $lineId)
            ->whereBetween('changed_at', [$start, $end])->whereNotNull('from_status')
            ->orderByDesc('changed_at')->orderByDesc('id')->limit(101)
            ->get(['type', 'to_status', 'changed_at']);
    }

    public function openingAlertsForLine(string $lineId, Carbon $start, Carbon $end): array
    {
        $alerts = [];
        foreach (LineStatusService::TYPES as $type) {
            $history = LineStatusEvent::where('line_id', $lineId)->where('type', $type);
            $event = $history->clone()->where('changed_at', '<', $start)
                ->orderByDesc('changed_at')->orderByDesc('id')->first();
            $carried = $event !== null;
            $event ??= $history->whereBetween('changed_at', [$start, $end])
                ->orderBy('changed_at')->orderBy('id')->first();

            if (!$event || (!$carried && $event->from_status !== null)
                || !in_array($event->to_status, ['henkaten', 'stop'], true)) {
                continue;
            }

            $alerts[] = ['type' => $type, 'status' => $event->to_status,
                'at' => $event->changed_at->toIso8601String(), 'carried' => $carried];
        }

        return $alerts;
    }

    /**
     * Keadaan tiap line pada waktu $at.
     *
     * @return Collection<string, array<string, string>>  line_id => [type => status]
     */
    public function stateAt(Carbon $at, ?string $originId = null): Collection
    {
        $lineIds = Line::query()
            ->when($originId, fn($q) => $q->where('origin_id', $originId))
            ->pluck('id');

        if ($lineIds->isEmpty()) {
            return collect();
        }

        /*
         * Diambil kandidatnya dulu, lalu diringkas di PHP.
         *
         * Pakai MAX(changed_at) saja tidak cukup: changed_at presisinya detik,
         * jadi dua penyimpanan dalam detik yang sama menghasilkan nilai MAX
         * kembar dan barisnya ikut dua-duanya. Pemenangnya ditentukan di
         * reduce() memakai urutan yang stabil.
         */
        $events = LineStatusEvent::query()
            ->whereIn('line_id', $lineIds)
            ->where('changed_at', '<=', $at)
            ->orderBy('changed_at')
            ->orderBy('id')
            ->get(['line_id', 'type', 'to_status', 'changed_at', 'id'])
            ->map(fn($e) => [
                'line_id' => $e->line_id,
                'type' => $e->type,
                'to_status' => $e->to_status,
                'changed_at' => $e->changed_at,
                'id' => $e->id,
            ]);

        return self::reduce($events, $lineIds->all());
    }

    /**
     * Ringkas daftar event menjadi keadaan terakhir per line & tipe.
     *
     * Fungsi murni — tanpa database, supaya logikanya bisa diuji langsung.
     * Event diasumsikan SUDAH terurut menaik; yang belakangan menang.
     *
     * Line yang belum punya event sama sekali tidak dimunculkan, bukan diisi
     * 'running'. Tidak tercatat dan "berjalan normal" adalah dua hal berbeda,
     * dan menyamakannya membuat riwayat berbohong untuk masa sebelum pencatatan
     * dimulai.
     *
     * @param  iterable<array{line_id: string, type: string, to_status: string}>  $events
     * @param  array<string>  $lineIds  dipakai hanya untuk menjaga urutan keluaran
     * @return Collection<string, array<string, string>>
     */
    public static function reduce(iterable $events, array $lineIds = []): Collection
    {
        $state = [];

        foreach ($events as $e) {
            $state[$e['line_id']][$e['type']] = $e['to_status'];
        }

        if ($lineIds === []) {
            return collect($state);
        }

        // Urutan keluaran mengikuti urutan line yang diminta, bukan urutan
        // kemunculan event — supaya tampilannya tidak melompat-lompat.
        $urut = [];
        foreach ($lineIds as $id) {
            if (isset($state[$id])) {
                $urut[$id] = $state[$id];
            }
        }

        return collect($urut);
    }

    /**
     * Status terburuk dari beberapa tipe — aturannya sama dengan
     * LineStatusService::resolve(), dipakai ulang agar tidak ada dua definisi.
     */
    public static function worst(array $statuses, string $fallback = 'running'): string
    {
        /*
         * Tidak ada stop/henkaten TAPI juga tidak ada yang running berarti
         * line-nya mati — bukan berjalan normal.
         *
         * resolve() memakai fallback 'running' karena di sana ia MENGHITUNG
         * status line dari daftar henkaten yang terbuka: tidak ada masalah =
         * jalan. Di sini kita MEMBACA status yang sudah tercatat, dan empat
         * 'off' yang terbaca sebagai 'running' itu kebohongan yang terlihat.
         */
        if ($statuses !== [] && ! in_array('running', $statuses, true)) {
            $fallback = 'off';
        }

        return LineStatusService::resolve($statuses, $fallback);
    }

    /**
     * Rentang riwayat SATU line, untuk batas penggeser di halaman line.
     *
     * Dipisah dari range() yang memakai origin: penggeser di halaman line hanya
     * bicara tentang line itu. Memakai batas se-origin membuat sebagian besar
     * penggeser jatuh di waktu yang line ini memang belum punya datanya, dan
     * semuanya tampil sebagai "belum tercatat".
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function rangeLine(string $lineId): array
    {
        $q = LineStatusEvent::query()->where('line_id', $lineId);

        $min = $q->clone()->min('changed_at');
        $max = $q->clone()->max('changed_at');

        return [
            $min ? Carbon::parse($min) : null,
            $max ? Carbon::parse($max) : null,
        ];
    }

    /**
     * Rentang waktu yang punya riwayat, untuk menentukan batas penggeser.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function range(?string $originId = null): array
    {
        $q = LineStatusEvent::query();

        if ($originId) {
            $q->whereIn('line_id', Line::where('origin_id', $originId)->pluck('id'));
        }

        $min = $q->clone()->min('changed_at');
        $max = $q->clone()->max('changed_at');

        return [
            $min ? Carbon::parse($min) : null,
            $max ? Carbon::parse($max) : null,
        ];
    }
}
