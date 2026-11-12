<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $definition = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'origins'");
            if (str_contains(strtolower($definition->sql), 'check ("name" in')) {
                DB::transaction(function () {
                    DB::statement("ALTER TABLE origins ADD COLUMN open_name VARCHAR(255) NOT NULL DEFAULT ''");
                    DB::statement('UPDATE origins SET open_name = name');
                    DB::statement('ALTER TABLE origins DROP COLUMN name');
                    DB::statement('ALTER TABLE origins RENAME COLUMN open_name TO name');
                });
            }

            return;
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $connection = DB::connection();
        $nameColumn = $connection->selectOne("SHOW FULL COLUMNS FROM origins WHERE Field = 'name'", [], false);
        if (str_starts_with(strtolower($nameColumn->Type), 'enum(')
            || (preg_match('/^varchar\((\d+)\)$/i', $nameColumn->Type, $size) && (int) $size[1] < 255)) {
            $collation = $nameColumn->Collation;
            if (! preg_match('/\A[a-zA-Z0-9_]+\z/', (string) $collation)) {
                throw new RuntimeException('Collation origins.name tidak dapat dipertahankan.');
            }

            $checks = (int) $connection->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled;
            // MySQL 5.7 can revalidate incoming legacy keys during the table copy, even though only name changes.
            $connection->statement('SET SESSION foreign_key_checks = 0');
            try {
                $connection->statement("ALTER TABLE origins MODIFY name VARCHAR(255) COLLATE {$collation} NOT NULL");
            } finally {
                $connection->statement("SET SESSION foreign_key_checks = {$checks}");
            }
        }

        // A single-origin foreign key cannot represent the UUID lists already used by the application.
        $foreignKeys = DB::select("SELECT CONSTRAINT_NAME AS name FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'origin_id'
            AND REFERENCED_TABLE_NAME = 'origins'");
        foreach ($foreignKeys as $foreignKey) {
            Schema::table('users', fn (Blueprint $table) => $table->dropForeign($foreignKey->name));
        }

        $accessColumn = DB::selectOne("SHOW COLUMNS FROM users WHERE Field = 'origin_id'");
        if (in_array(strtolower($accessColumn->Type), ['text', 'mediumtext', 'longtext', 'json'], true)) {
            return;
        }

        foreach (collect(DB::select('SHOW INDEX FROM users'))->groupBy('Key_name') as $columns) {
            $index = $columns->first();
            if ($columns->count() === 1 && $index->Column_name === 'origin_id'
                && (int) $index->Non_unique === 1 && $index->Sub_part === null) {
                Schema::table('users', fn (Blueprint $table) => $table->dropIndex($index->Key_name));
            }
        }

        DB::statement('ALTER TABLE users MODIFY origin_id TEXT '.($accessColumn->Null === 'YES' ? 'NULL' : 'NOT NULL'));
    }

    public function down(): void
    {
        // Keep names and access lists created after this migration; the old types cannot store them.
    }
};
