<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planning_rotation_rules', function (Blueprint $table) {
            $table->string('source_shift_id', 191)->primary();
            $table->string('target_shift_id', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_rotation_rules');
    }
};
