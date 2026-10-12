<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('origin_id', 191);
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->foreign('origin_id')->references('id')->on('origins')->cascadeOnDelete();
            $table->unique(['origin_id', 'key']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('system_settings');
    }
};
