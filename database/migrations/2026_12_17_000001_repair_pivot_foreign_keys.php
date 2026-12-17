<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $prefix = $db->getTablePrefix();
        $grammar = $db->getQueryGrammar();
        $table = $grammar->wrapTable('pivots');
        if ((int) $db->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled !== 1) {
            throw new RuntimeException('Aktifkan foreign_key_checks sebelum memperbaiki relasi briefing.');
        }

        $columns = [
            'supervisor_id' => 'employees', 'first_pic_id' => 'employees', 'second_pic_id' => 'employees',
            'origin_id' => 'origins', 'theme_id' => 'themes', 'yell_id' => 'yells',
        ];
        $drops = $changes = $adds = [];

        foreach ($columns as $column => $parentTable) {
            $metadata = 'SELECT CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation,
                CHARACTER_MAXIMUM_LENGTH AS max_length, DATA_TYPE AS data_type, IS_NULLABLE AS nullable
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?';
            $child = $db->selectOne($metadata, [$prefix.'pivots', $column], false);
            $parent = $db->selectOne($metadata, [$prefix.$parentTable, 'id'], false);
            if (!$child || !$parent || !in_array($child->data_type, ['char', 'varchar'], true)
                || !in_array($parent->data_type, ['char', 'varchar'], true) || $child->nullable !== 'YES'
                || !preg_match('/^[a-zA-Z0-9_]+$/D', (string) $parent->charset)
                || !preg_match('/^[a-zA-Z0-9_]+$/D', (string) $parent->collation)) {
                throw new RuntimeException('Struktur relasi briefing tidak dikenali: '.$column.'. Tidak ada data yang diubah.');
            }

            $keys = $db->select('SELECT CONSTRAINT_NAME AS name, REFERENCED_TABLE_SCHEMA AS parent_schema,
                REFERENCED_TABLE_NAME AS parent_table, REFERENCED_COLUMN_NAME AS parent_column
                FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$prefix.'pivots', $column], false);

            $schema = $db->getDatabaseName();
            if (count($keys) > 1 || ($keys && ($keys[0]->parent_schema !== $schema
                || $keys[0]->parent_table !== $prefix.$parentTable || $keys[0]->parent_column !== 'id'))) {
                throw new RuntimeException('Foreign key briefing tidak sesuai: '.$column.'. Periksa definisinya sebelum melanjutkan.');
            }

            $mismatch = $child->charset !== $parent->charset || $child->collation !== $parent->collation;
            if (!$mismatch && $keys) {
                continue;
            }

            // The legacy index limit can be 767 bytes. UUIDs fit in 191 characters even with utf8mb4.
            $width = min(191, (int) $child->max_length);
            $parentSql = $grammar->wrapTable($parentTable);
            $columnSql = $grammar->wrap($column);
            $charset = $parent->charset;
            $collation = $parent->collation;
            $value = "CONVERT(p.{$columnSql} USING {$charset}) COLLATE {$collation}";
            $bad = $db->selectOne("SELECT p.id FROM {$table} p WHERE p.{$columnSql} IS NOT NULL
                AND (CHAR_LENGTH(p.{$columnSql}) > ? OR NOT EXISTS (SELECT 1 FROM {$parentSql} r WHERE r.id = {$value})) LIMIT 1",
                [$mismatch ? $width : $child->max_length], false);
            if ($bad) {
                throw new RuntimeException('Data briefing tidak memiliki referensi yang valid atau terlalu panjang: '.$column.'. Perbaiki data sebelum migration.');
            }

            $key = $grammar->wrap($keys[0]->name ?? $prefix.'pivots_'.$column.'_foreign');
            if ($keys) {
                $drops[] = "DROP FOREIGN KEY {$key}";
            }
            if ($mismatch) {
                $changes[] = "MODIFY {$columnSql} VARCHAR({$width}) CHARACTER SET {$charset} COLLATE {$collation} NULL DEFAULT NULL";
            }
            $adds[] = "ADD CONSTRAINT {$key} FOREIGN KEY ({$columnSql}) REFERENCES {$parentSql} (`id`) ON DELETE CASCADE ON UPDATE CASCADE";
        }

        // Run with application writes paused: MySQL DDL commits independently.
        // If interrupted, the next run will also recreate constraints that are missing.
        foreach ([$drops, $changes, $adds] as $operations) {
            if ($operations) {
                $db->statement("ALTER TABLE {$table} ".implode(', ', $operations));
            }
        }
    }

    public function down(): void
    {
        // Do not restore the invalid foreign keys or incompatible character sets.
    }
};
