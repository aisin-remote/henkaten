<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // done_by sudah dibuat di create_troubleshoots_table; tanpa penjagaan ini
        // migrate dari nol gagal "duplicate column".
        Schema::table('troubleshoots', function (Blueprint $table) {
            $table->string('pic_safety')->after('result_check')->nullable();
            $table->string('pic_quality')->after('after_treatment')->nullable();

            if (!Schema::hasColumn('troubleshoots', 'done_by')) {
                $table->string('done_by')->after('photo')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('troubleshoots', function (Blueprint $table) {
            //
        });
    }
};
