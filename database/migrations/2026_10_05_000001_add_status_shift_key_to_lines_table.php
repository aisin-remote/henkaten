<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('lines', function (Blueprint $table) {
            $table->string('status_shift_key')->nullable()->after('status_material');
        });
    }

    public function down()
    {
        Schema::table('lines', function (Blueprint $table) {
            $table->dropColumn('status_shift_key');
        });
    }
};
