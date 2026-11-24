<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Separate tables avoid rebuilding legacy henkatens and its foreign keys.
        if (! Schema::hasTable('machines')) {
            Schema::create('machines', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->uuid('id')->primary();
                $table->string('code', 100)->unique();
                $table->string('name');
                $table->string('origin_id', 191)->index();
                $table->string('line_id', 191)->index();
                $table->string('position', 100)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('henkaten_number_sequences')) {
            Schema::create('henkaten_number_sequences', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->date('date')->primary();
                $table->unsignedInteger('last_number')->default(0);
            });
        }
        if (! Schema::hasTable('henkaten_references')) {
            Schema::create('henkaten_references', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->string('henkaten_id', 191)->primary();
                $table->string('case_number', 32)->unique();
                $table->uuid('machine_id')->nullable()->index();
                $table->string('machine_code', 100)->nullable();
                $table->string('machine_name')->nullable();
                $table->string('line_name')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('henkaten_references');
        Schema::dropIfExists('henkaten_number_sequences');
        Schema::dropIfExists('machines');
    }
};
