<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat perubahan status 4M tiap line.
 *
 * Kolom status_man / status_method / status_machine / status_material di tabel
 * lines selalu DITIMPA setiap sinkron, jadi hanya menyimpan keadaan sekarang.
 * Tanpa riwayat, pertanyaan "jam 09:40 tadi line ini kenapa" tidak bisa dijawab
 * sama sekali.
 *
 * Tabel ini HANYA DITAMBAH — tidak pernah di-update atau dihapus. Satu baris =
 * satu perpindahan status. Keadaan pada waktu T dibaca dengan mengambil baris
 * terakhir yang changed_at <= T untuk tiap line & tipe.
 *
 * Perkiraan ukuran: 6 line x 4 tipe x beberapa perubahan per shift — puluhan
 * baris per hari, jadi tidak perlu partisi atau pemangkasan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('line_status_events', function (Blueprint $table) {
            $table->uuid('id', 191)->primary();

            $table->string('line_id', 191);
            $table->enum('type', ['man', 'method', 'machine', 'material']);

            // null saat baris pertama untuk line+tipe itu: sebelumnya tidak
            // tercatat, bukan berarti statusnya kosong.
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);

            // Shift saat perubahan terjadi. Disimpan apa adanya, bukan dihitung
            // ulang saat dibaca: batas shift bisa berubah di kemudian hari dan
            // riwayat tidak boleh ikut bergeser.
            $table->string('shift_id', 191)->nullable();
            $table->string('shift_key', 64)->nullable();

            $table->timestamp('changed_at')->useCurrent();
            $table->timestamps();

            $table->foreign('line_id')->references('id')->on('lines')
                ->onDelete('CASCADE')->onUpdate('CASCADE');

            // Pola baca utama: "keadaan line X pada waktu T" dan "riwayat satu
            // line dalam rentang waktu".
            $table->index(['line_id', 'type', 'changed_at'], 'line_status_events_lookup');
            $table->index('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('line_status_events');
    }
};
