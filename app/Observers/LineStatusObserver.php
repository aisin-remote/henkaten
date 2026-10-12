<?php

namespace App\Observers;

use App\Models\Line;
use App\Models\LineStatusEvent;
use App\Models\Shift;
use App\Services\LineStatusService;
use Carbon\Carbon;

/**
 * Mencatat setiap perpindahan status 4M ke line_status_events.
 *
 * KENAPA OBSERVER, BUKAN DI DALAM LineStatusService.
 *
 * LineStatusService::sync() hanya memanggil setAttribute — ia tidak menyimpan.
 * Penyimpanannya tersebar di lima tempat: syncShift(), satu di
 * DashboardController, dan tiga di HenkatenController. Menulis riwayat di
 * kelimanya berarti lima tempat yang harus dijaga tetap sama, dan jalur baru
 * yang ditambahkan nanti akan diam-diam tidak tercatat.
 *
 * Observer pada model Line menangkap semua jalur sekaligus, termasuk perubahan
 * status yang dilakukan tanpa melewati service sama sekali.
 *
 * Memakai event `updated`, bukan `updating`: riwayat hanya boleh ditulis kalau
 * penyimpanannya benar-benar berhasil. Kalau transaksi di sekelilingnya batal,
 * baris riwayat ikut batal karena berada di koneksi yang sama.
 */
class LineStatusObserver
{
    /**
     * Line baru langsung dapat titik awal.
     *
     * Tanpa ini, line yang statusnya belum pernah berpindah tidak punya satu
     * pun event — dan penggeser waktu menampilkannya sebagai "belum ada
     * riwayat" selamanya, padahal statusnya jelas ada di tabel lines. Itu yang
     * terjadi pada 48 dari 51 line sebelum baris ini ada.
     */
    public function created(Line $line): void
    {
        $this->tulis($line, collect(LineStatusService::TYPES)
            ->mapWithKeys(fn ($type) => [$type => [
                'dari' => null,
                'ke' => (string) $line->getAttribute('status_' . $type),
            ]])
            ->filter(fn ($nilai) => $nilai['ke'] !== '')
            ->all());
    }

    public function updated(Line $line): void
    {
        $berubah = $this->statusYangBerubah($line);

        if ($berubah === []) {
            return;
        }

        $this->tulis($line, $berubah);
    }

    /**
     * @param  array<string, array{dari: ?string, ke: string}>  $berubah
     */
    private function tulis(Line $line, array $berubah): void
    {
        if ($berubah === []) {
            return;
        }

        $saat = Carbon::now();
        $shift = Shift::currentProductionAt($saat);

        foreach ($berubah as $type => $nilai) {
            LineStatusEvent::create([
                'line_id' => $line->getKey(),
                'type' => $type,
                'from_status' => $nilai['dari'],
                'to_status' => $nilai['ke'],
                'shift_id' => $shift?->getKey(),
                'shift_key' => $shift?->occurrenceKey($saat),
                'changed_at' => $saat,
            ]);
        }
    }

    /**
     * Kolom status_* yang nilainya benar-benar berpindah pada penyimpanan ini.
     *
     * getChanges() dipakai, bukan isDirty(): setelah save, isDirty() sudah
     * kosong — yang tersisa hanyalah daftar perubahan yang betul-betul ditulis.
     *
     * @return array<string, array{dari: ?string, ke: string}>
     */
    private function statusYangBerubah(Line $line): array
    {
        $hasil = [];

        foreach (LineStatusService::TYPES as $type) {
            $kolom = 'status_' . $type;

            if (! array_key_exists($kolom, $line->getChanges())) {
                continue;
            }

            $dari = $line->getOriginal($kolom);
            $ke = $line->getAttribute($kolom);

            // Nilai sama tapi beda tipe (null vs "") bukan perpindahan status.
            if ((string) $dari === (string) $ke) {
                continue;
            }

            $hasil[$type] = [
                'dari' => $dari === null ? null : (string) $dari,
                'ke' => (string) $ke,
            ];
        }

        return $hasil;
    }
}
