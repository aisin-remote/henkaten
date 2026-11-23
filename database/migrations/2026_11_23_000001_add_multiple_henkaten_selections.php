<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('henkatens', function (Blueprint $table) {
            $table->text('categories')->nullable();
            $table->longText('henkaten_tables')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('henkatens', fn (Blueprint $table) => $table->dropColumn(['categories', 'henkaten_tables']));
    }
};
