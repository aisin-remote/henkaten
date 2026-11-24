<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('machine_map_positions')) {
            Schema::create('machine_map_positions', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->uuid('machine_id')->primary();
                $table->string('line_id', 191)->index();
                $table->string('photo');
                $table->char('image_sha256', 64);
                $table->unsignedInteger('object_id');
                $table->char('target_key', 64)->unique();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_map_positions');
    }
};
