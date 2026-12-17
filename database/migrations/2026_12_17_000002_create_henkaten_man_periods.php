<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $db = Schema::getConnection();
        $metadata = $db->getDriverName() === 'mysql' ? $db->selectOne(
            'SELECT CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$db->getTablePrefix().'henkatens', 'id']
        ) : null;
        Schema::create('henkaten_man_periods', function (Blueprint $table) use ($metadata) {
            $incident = $table->string('henkaten_id', 191)->primary();
            $parent = $table->string('parent_id', 191)->nullable()->index();
            if ($metadata) {
                $incident->charset($metadata->charset)->collation($metadata->collation);
                $parent->charset($metadata->charset)->collation($metadata->collation);
            }
            $table->dateTime('starts_at');
            $table->dateTime('expected_end_at');
            $table->dateTime('ended_at')->nullable();
            $table->index(['ended_at', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('henkaten_man_periods');
    }
};
