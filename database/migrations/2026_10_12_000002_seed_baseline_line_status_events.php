<?php

use App\Models\Line;
use App\Models\LineStatusEvent;
use App\Models\Shift;
use App\Services\LineStatusService;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Str;

/**
 * Titik awal riwayat status untuk line yang belum punya.
 *
 * Observer hanya menulis saat status BERPINDAH, jadi line yang statusnya tidak
 * berubah sejak observer dipasang tidak punya satu pun event. Akibatnya
 * penggeser waktu di halaman Line menampilkannya sebagai "belum ada riwayat"
 * untuk SEMUA waktu, termasuk sekarang — padahal statusnya jelas terbaca di
 * tabel lines. Terjadi pada 48 dari 51 line.
 *
 * Dicatat dengan changed_at = SEKARANG dan from_status = null, bukan ditarik
 * mundur ke updated_at line-nya. Kita tahu keadaan sekarang; kapan keadaan itu
 * mulai berlaku tidak diketahui, dan menebaknya membuat riwayat berbohong —
 * hal yang sengaja dihindari di LineStatusHistory::reduce().
 *
 * Aman diulang: hanya mengisi kombinasi line+tipe yang memang belum ada.
 */
return new class extends Migration
{
    public function up()
    {
        $saat = Carbon::now();
        $shift = Shift::currentProductionAt($saat);

        $sudahAda = LineStatusEvent::query()
            ->get(['line_id', 'type'])
            ->groupBy('line_id')
            ->map(fn ($baris) => $baris->pluck('type')->unique()->all());

        $baris = [];

        foreach (Line::all() as $line) {
            $punya = $sudahAda->get($line->getKey(), []);

            foreach (LineStatusService::TYPES as $type) {
                if (in_array($type, $punya, true)) {
                    continue;
                }

                $status = (string) $line->getAttribute('status_' . $type);

                if ($status === '') {
                    continue;
                }

                $baris[] = [
                    'id' => (string) Str::uuid(),
                    'line_id' => $line->getKey(),
                    'type' => $type,
                    'from_status' => null,
                    'to_status' => $status,
                    'shift_id' => $shift?->getKey(),
                    'shift_key' => $shift?->occurrenceKey($saat),
                    'changed_at' => $saat,
                    'created_at' => $saat,
                    'updated_at' => $saat,
                ];
            }
        }

        foreach (array_chunk($baris, 200) as $potong) {
            LineStatusEvent::insert($potong);
        }
    }

    public function down()
    {
        // Titik awal tidak dihapus: tidak ada cara membedakannya dari event
        // asli tanpa menandainya, dan menghapus riwayat lebih berbahaya
        // daripada meninggalkan beberapa baris.
    }
};
