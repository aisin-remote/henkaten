<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Naikkan seluruh database dari utf8mb3 ke utf8mb4.
 *
 * KENAPA.
 * 'utf8' di MySQL bukan UTF-8 penuh — itu utf8mb3, maksimal 3 byte per huruf.
 * Semua emoji berwarna butuh 4 byte, jadi ditolak dengan:
 *
 *   SQLSTATE[22007]: Incorrect string value: '\xF0\x9F\x93\x8A ...'
 *
 * Yang kena bukan cuma pesan WhatsApp lewat jobs.payload. henkatens.abnormality
 * dan troubleshoots.troubleshoot juga utf8mb3 — satu emoji yang diketik
 * operator di lantai produksi akan menggagalkan penyimpanan laporannya.
 *
 * Dan karena job WhatsApp di-dispatch dengan afterCommit(), penolakan insert ke
 * jobs.payload terjadi SAAT commit, lalu mendarat di blok catch milik
 * penyimpanan henkaten — pemakai melihat "Gagal" padahal datanya sudah masuk.
 *
 * AMAN DIJALANKAN.
 * Diperiksa di MySQL 8.0.30 dengan innodb_default_row_format = dynamic (batas
 * kunci index 3072 byte). Kolom ber-index terpanjang 255 karakter = 1020 byte
 * di utf8mb4; tidak satu pun melewati batas.
 *
 * Konversi ini hanya memperluas daya tampung: tidak ada data lama yang berubah,
 * karena utf8mb3 adalah himpunan bagian utf8mb4.
 */
return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() !== 'mysql') {
            return; // sqlite di test tidak mengenal charset
        }

        $db = DB::getDatabaseName();

        DB::statement("ALTER DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        /*
         * Pemeriksaan foreign key dimatikan selama konversi.
         *
         * Tabel diubah satu per satu, jadi di tengah jalan ada induk yang masih
         * utf8mb3 sementara anaknya sudah utf8mb4 — MySQL menolak itu dengan
         * "Referencing column ... are incompatible", walau keadaannya cuma
         * sementara.
         *
         * Aman di sini karena yang berubah hanya charset: tidak ada baris yang
         * ditambah, dihapus, atau diubah nilainya, jadi tidak ada relasi yang
         * bisa menjadi yatim. Dikembalikan lewat finally supaya tetap menyala
         * walau ada ALTER yang gagal di tengah.
         */
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($this->tabelUtf8mb3($db) as $tabel) {
                DB::statement("ALTER TABLE `{$tabel}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function down()
    {
        // Sengaja tidak dibalik: menurunkan kembali ke utf8mb3 akan MEMOTONG
        // karakter 4-byte yang sudah terlanjur tersimpan. Kalau benar-benar
        // perlu, lakukan manual setelah memastikan tidak ada data 4-byte.
    }

    /** @return array<int, string> */
    private function tabelUtf8mb3(string $db): array
    {
        return array_map(
            fn ($baris) => $baris->TABLE_NAME,
            DB::select(
                "SELECT TABLE_NAME
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ?
                   AND TABLE_TYPE = 'BASE TABLE'
                   AND TABLE_COLLATION NOT LIKE 'utf8mb4%'",
                [$db]
            )
        );
    }
};
