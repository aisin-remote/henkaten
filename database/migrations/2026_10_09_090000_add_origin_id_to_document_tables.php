<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pisahkan dokumen per plant: OPL, Standard, dan Skill Matrix.
 *
 * Ketiganya satu-satunya master yang isinya cuma id + berkas, tanpa satu pun
 * relasi ke origin — jadi berkas DC terlihat oleh BODY, PPIC, dan semuanya.
 *
 * Nullable, dan baris lama DIBIARKAN null: itu berarti "berlaku semua plant",
 * bukan "tanpa pemilik". Kalau dipaksa punya pemilik, 5 dokumen yang sudah ada
 * harus ditebak jatahnya ke siapa, dan yang salah tebak jadi hilang dari layar
 * orang yang selama ini memakainya.
 */
return new class extends Migration
{
    private array $tabel = ['opl', 'standards', 'skill_matrix'];

    public function up()
    {
        foreach ($this->tabel as $nama) {
            if (Schema::hasColumn($nama, 'origin_id')) {
                continue;
            }

            Schema::table($nama, function (Blueprint $table) {
                $table->string('origin_id', 191)->nullable()->after('id');
                $table->foreign('origin_id')->references('id')->on('origins')
                    ->onDelete('CASCADE')->onUpdate('CASCADE');
            });
        }
    }

    public function down()
    {
        foreach ($this->tabel as $nama) {
            if (!Schema::hasColumn($nama, 'origin_id')) {
                continue;
            }

            Schema::table($nama, function (Blueprint $table) use ($nama) {
                // sqlite tidak punya DROP FOREIGN KEY; di sana dropColumn sudah cukup
                if (Schema::getConnection()->getDriverName() === 'mysql') {
                    $table->dropForeign($nama . '_origin_id_foreign');
                }
                $table->dropColumn('origin_id');
            });
        }
    }
};
