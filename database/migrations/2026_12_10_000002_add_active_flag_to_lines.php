<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lines', 'is_active')) {
            $this->alter(fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lines', 'is_active')) {
            $this->alter(fn (Blueprint $table) => $table->dropColumn('is_active'));
        }
    }

    private function alter(Closure $change): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'mysql') {
            Schema::table('lines', $change);

            return;
        }

        // Legacy MySQL can rebuild the parent table even when adding an unrelated column.
        $checks = (int) $connection->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled;
        $connection->statement('SET SESSION foreign_key_checks = 0');
        try {
            Schema::table('lines', $change);
        } finally {
            $connection->statement("SET SESSION foreign_key_checks = {$checks}");
        }
    }
};
