<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $addCategories = ! Schema::hasColumn('henkatens', 'categories');
        $addTables = ! Schema::hasColumn('henkatens', 'henkaten_tables');
        if (! $addCategories && ! $addTables) {
            return;
        }

        $this->alter(function (Blueprint $table) use ($addCategories, $addTables) {
            if ($addCategories) {
                $table->text('categories')->nullable();
            }
            if ($addTables) {
                $table->longText('henkaten_tables')->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(['categories', 'henkaten_tables'],
            fn ($column) => Schema::hasColumn('henkatens', $column)));
        if ($columns) {
            $this->alter(fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }

    private function alter(Closure $callback): void
    {
        $connection = Schema::getConnection();
        $checks = $connection->getDriverName() === 'mysql'
            ? (int) $connection->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled
            : null;
        if ($checks !== null) {
            // Older MySQL versions revalidate legacy foreign keys while copying the table.
            $connection->statement('SET SESSION foreign_key_checks = 0');
        }
        try {
            Schema::table('henkatens', $callback);
        } finally {
            if ($checks !== null) {
                $connection->statement("SET SESSION foreign_key_checks = {$checks}");
            }
        }
    }
};
