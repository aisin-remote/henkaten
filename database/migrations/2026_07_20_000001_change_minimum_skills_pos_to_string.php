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
            return;
        }

        Schema::table('minimum_skills', function (Blueprint $table) {
            $table->string('pos', 191)->change();
        });
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE minimum_skills MODIFY pos ENUM('1','2','lastman') NOT NULL");
            return;
        }

        Schema::table('minimum_skills', function (Blueprint $table) {
            $table->enum('pos', ['1', '2', 'lastman'])->change();
        });
    }
};
