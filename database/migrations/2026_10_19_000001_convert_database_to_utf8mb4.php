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
 * Sebagian server lama membatasi index InnoDB hingga 767 byte, bukan 3072.
 * Index kolom standar Laravel dan index komposit panjang dirapikan lebih dulu
 * agar konversi tetap bisa dijalankan di kedua batas tersebut.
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
        $this->siapkanIndexUntukServerLama();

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

    private function siapkanIndexUntukServerLama(): void
    {
        foreach ([
            ['failed_jobs', 'uuid'],
            ['jobs', 'queue'],
            ['password_resets', 'email'],
        ] as [$tabel, $kolom]) {
            $this->pendekkanKolomIndex($tabel, $kolom);
        }

        if ($this->indexAda('system_settings', 'system_settings_origin_id_key_unique')) {
            if (DB::selectOne('SELECT 1 FROM `system_settings` WHERE CHAR_LENGTH(`origin_id`) > 36 LIMIT 1')) {
                throw new \RuntimeException('system_settings.origin_id berisi nilai lebih dari 36 karakter; index unik tidak diubah agar keunikan data tetap terjaga.');
            }

            // UUID origin hanya 36 karakter; index penuh ini tetap diperlukan foreign key.
            if (! $this->indexAda('system_settings', 'system_settings_origin_id_legacy_index')) {
                DB::statement('ALTER TABLE `system_settings` ADD INDEX `system_settings_origin_id_legacy_index` (`origin_id`)');
            }

            DB::statement(
                'ALTER TABLE `system_settings` DROP INDEX `system_settings_origin_id_key_unique`, '
                .'ADD UNIQUE INDEX `system_settings_origin_id_key_unique` (`origin_id`(36), `key`)'
            );
        }

        // Prefix 180 menjaga index komposit di bawah batas lama 767 byte; UUID yang dipakai hanya 36 karakter.
        $this->ubahIndex('henkatens', 'henkatens_line_done_date_index', '`line_id`(180), `is_done`, `date`');
        $this->ubahIndex('line_status_events', 'line_status_events_lookup', '`line_id`(180), `type`, `changed_at`');
    }

    private function pendekkanKolomIndex(string $tabel, string $kolom): void
    {
        $info = DB::selectOne(
            'SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$tabel, $kolom]
        );

        if (! $info || strtolower($info->DATA_TYPE) !== 'varchar' || (int) $info->CHARACTER_MAXIMUM_LENGTH <= 191) {
            return;
        }

        $nilaiTerlaluPanjang = DB::selectOne(
            "SELECT 1 FROM `{$tabel}` WHERE CHAR_LENGTH(`{$kolom}`) > 191 LIMIT 1"
        );
        if ($nilaiTerlaluPanjang) {
            throw new \RuntimeException("{$tabel}.{$kolom} memiliki data lebih dari 191 karakter; kolom tidak dipotong agar data tetap utuh.");
        }

        $nullability = $info->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';
        $charset = $info->CHARACTER_SET_NAME ? " CHARACTER SET {$info->CHARACTER_SET_NAME}" : '';
        $collation = $info->COLLATION_NAME ? " COLLATE {$info->COLLATION_NAME}" : '';
        $default = $info->COLUMN_DEFAULT === null
            ? ''
            : ' DEFAULT '.DB::connection()->getPdo()->quote((string) $info->COLUMN_DEFAULT);

        DB::statement(
            "ALTER TABLE `{$tabel}` MODIFY `{$kolom}` VARCHAR(191){$charset}{$collation} {$nullability}{$default}"
        );
    }

    private function ubahIndex(string $tabel, string $nama, string $kolom): void
    {
        if ($this->indexAda($tabel, $nama)) {
            DB::statement("ALTER TABLE `{$tabel}` DROP INDEX `{$nama}`, ADD INDEX `{$nama}` ({$kolom})");
        }
    }

    private function indexAda(string $tabel, string $nama): bool
    {
        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$tabel, $nama]
        );
    }
};
