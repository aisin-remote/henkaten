<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('origins', 'is_active')) {
            $this->changeOrigins(fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('origins', 'is_active')) {
            $this->changeOrigins(fn (Blueprint $table) => $table->dropColumn('is_active'));
        }
    }

    private function changeOrigins(Closure $change): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            Schema::table('origins', $change);

            return;
        }

        // An ALTER can rebuild the parent table on legacy MySQL installations.
        $checks = (int) $connection->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled;
        $connection->statement('SET SESSION foreign_key_checks = 0');
        try {
            Schema::table('origins', $change);
        } finally {
            $connection->statement("SET SESSION foreign_key_checks = {$checks}");
        }
    }
};
