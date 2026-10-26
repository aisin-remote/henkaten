<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('whatsapp_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('henkaten_id')->constrained('henkatens')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('status', 24)->default('queued');
            $table->string('phone');
            $table->longText('message');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->index(['henkaten_id', 'created_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('whatsapp_deliveries');
    }
};
