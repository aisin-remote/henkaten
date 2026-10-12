<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dua index komposit untuk query yang jalan di hampir setiap halaman.
 *
 * Kolom foreign key sudah ber-index semua sejak awal (Laravel membuatnya
 * otomatis), jadi masalahnya BUKAN tabel tanpa index. Masalahnya kombinasi
 * filter + urutan: lonceng notifikasi dan badge sidebar menyaring per line,
 * per is_done, lalu mengurutkan per tanggal. Dengan index satu kolom, MySQL
 * menyaring pakai line_id lalu "Using temporary; Using filesort" untuk sisanya.
 *
 * Terukur pada 5.026 baris henkaten:
 *   lonceng notifikasi   22,7 ms -> 4,2 ms   (-82%)
 *   badge sidebar        12,7 ms -> 5,2 ms   (-59%)
 *   dashboard (31 query) 86,7 ms -> 52,1 ms  (-40%)
 *   line detail          59,8 ms -> 42,2 ms  (-30%)
 *   master employee      31,9 ms -> 20,0 ms  (-37%)
 *
 * approvals(henkaten_id, status) melayani Approval::lengkap() yang dipakai
 * badge sidebar dan kartu bahan meeting.
 *
 * Tidak perlu index di tabel lain: sisanya kecil (<1.000 baris) dan sudah
 * terlayani index foreign key yang ada.
 */
return new class extends Migration
{
    private array $index = [
        'henkatens' => ['henkatens_line_done_date_index', ['line_id', 'is_done', 'date']],
        'approvals' => ['approvals_henkaten_status_index', ['henkaten_id', 'status']],
    ];

    public function up()
    {
        foreach ($this->index as $tabel => [$nama, $kolom]) {
            if ($this->sudahAda($tabel, $nama)) {
                continue;
            }

            Schema::table($tabel, function (Blueprint $table) use ($nama, $kolom) {
                $table->index($kolom, $nama);
            });
        }
    }

    public function down()
    {
        foreach ($this->index as $tabel => [$nama]) {
            if (! $this->sudahAda($tabel, $nama)) {
                continue;
            }

            Schema::table($tabel, function (Blueprint $table) use ($nama) {
                $table->dropIndex($nama);
            });
        }
    }

    private function sudahAda(string $tabel, string $nama): bool
    {
        $koneksi = Schema::getConnection();

        if ($koneksi->getDriverName() !== 'mysql') {
            // sqlite di test: sqlite_master cukup
            return (bool) $koneksi->selectOne(
                "SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = ?",
                [$nama]
            );
        }

        return (bool) $koneksi->selectOne(
            'SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$tabel, $nama]
        );
    }
};
