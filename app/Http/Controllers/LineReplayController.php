<?php

namespace App\Http\Controllers;

use App\Models\Line;
use App\Services\LineStatusHistory;
use App\Services\LineStatusService;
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
    public function __construct(private LineStatusHistory $riwayat)
    {
    }

    /**
     * Keadaan line pada waktu $at.
     *
     * Dipanggil berulang saat penggeser digeser, jadi dijaga ringan: satu kueri
     * riwayat dan satu kueri roster, tanpa memuat ulang halaman.
     */
    public function state(Request $request, string $lineId): JsonResponse
    {
        $line = Line::findOrFail($lineId);

        /*
         * Dikonversi ke zona aplikasi, BUKAN dipakai apa adanya.
         *
         * Penggeser mengirim at.toISOString() yang selalu UTC ("...08:11:18Z").
         * Carbon mempertahankan zona itu, lalu query membandingkannya dengan
         * changed_at yang tersimpan sebagai waktu lokal — jadi meleset 7 jam
         * dan seluruh riwayat 7 jam terakhir terbaca "belum tercatat".
         */
        $at = $request->filled('at')
            ? Carbon::parse($request->string('at')->toString())->setTimezone(config('app.timezone'))
            : Carbon::now();

        // Tidak ada gunanya menanyakan masa depan; dibatasi ke sekarang supaya
        // penggeser tidak bisa menampilkan keadaan yang belum terjadi.
        if ($at->isFuture()) {
            $at = Carbon::now();
        }

        $semua = $this->riwayat->stateAt($at);
        $status = $semua[$line->id] ?? [];

        // Tipe yang belum pernah tercatat sengaja dikembalikan null, bukan
        // 'running' — agar tampilan bisa membedakan "normal" dari "belum ada
        // datanya", terutama untuk waktu sebelum pencatatan dimulai.
        $perTipe = [];
        foreach (LineStatusService::TYPES as $type) {
            $perTipe[$type] = $status[$type] ?? null;
        }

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

    /**
     * Siapa yang bertugas pada waktu itu.
     *
     * employee_active sudah menyimpan active_from & expired_at, jadi roster
     * historis bisa dibaca langsung tanpa tabel riwayat tambahan.
     *
     * @return array<int, array{nama: string, pos: ?string}>
     */
    private function rosterPada(Line $line, Carbon $at): array
    {
        $tanggal = $at->toDateString();

        return $line->employeeActive()
            ->with(['employee:id,name,npk', 'pos:id,pos'])
            ->whereDate('active_from', '<=', $tanggal)
            ->where(function ($q) use ($tanggal) {
                $q->whereNull('expired_at')->orWhereDate('expired_at', '>=', $tanggal);
            })
            ->get()
            ->map(fn($a) => [
                'nama' => $a->employee->name ?? '-',
                'npk' => $a->employee->npk ?? null,
                'pos' => $a->pos->pos ?? null,
            ])
            ->sortBy('pos')
            ->values()
            ->all();
    }

    /**
     * Rentang waktu yang punya riwayat — menentukan batas kiri & kanan penggeser.
     */
    public function range(string $lineId): JsonResponse
    {
        $line = Line::findOrFail($lineId);
        [$dari, $sampai] = $this->riwayat->rangeLine($line->id);

        return response()->json([
            'dari' => $dari?->toIso8601String(),
            'sampai' => $sampai?->toIso8601String(),
            'sekarang' => Carbon::now()->toIso8601String(),
        ]);
    }
}
