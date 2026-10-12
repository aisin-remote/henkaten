<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE minimum_skills MODIFY pos VARCHAR(191) NOT NULL');
        }

        // Driver lain (sqlite di test) dilewati: ->change() butuh doctrine/dbal
        // yang tidak dipasang, dan sqlite tidak punya MODIFY COLUMN. Tipe di
        // sqlite dinamis, jadi kolomnya tetap menerima string apa pun.
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE minimum_skills MODIFY pos ENUM('1','2','lastman') NOT NULL");
        }
    }
};
