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

        if ((int) $db->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled !== 1) {
            throw new RuntimeException('Aktifkan foreign_key_checks sebelum memperbaiki relasi shift planning.');
        }

        $prefix = $db->getTablePrefix();
        $grammar = $db->getQueryGrammar();
        $metadata = 'SELECT CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation,
            CHARACTER_MAXIMUM_LENGTH AS max_length, DATA_TYPE AS data_type, IS_NULLABLE AS nullable
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?';
        $parent = $db->selectOne($metadata, [$prefix.'shifts', 'id'], false);
        if (!$parent || !in_array($parent->data_type, ['char', 'varchar'], true)
            || !preg_match('/^[a-zA-Z0-9_]+$/D', (string) $parent->charset)
            || !preg_match('/^[a-zA-Z0-9_]+$/D', (string) $parent->collation)) {
            throw new RuntimeException('Struktur master shift tidak dikenali.');
        }

        $charset = $parent->charset;
        $collation = $parent->collation;
        $parentSql = $grammar->wrapTable('shifts');
        $operations = [];
        foreach (['employee_active', 'pic_active', 'mh_active'] as $name) {
            $table = $grammar->wrapTable($name);
            $child = $db->selectOne($metadata, [$prefix.$name, 'shift_id'], false);
            if (!$child || !in_array($child->data_type, ['char', 'varchar'], true)) {
                throw new RuntimeException('Struktur shift_id tidak dikenali: '.$name);
            }

            $keys = $db->select('SELECT CONSTRAINT_NAME AS name, REFERENCED_TABLE_SCHEMA AS parent_schema,
                REFERENCED_TABLE_NAME AS parent_table, REFERENCED_COLUMN_NAME AS parent_column
                FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$prefix.$name, 'shift_id'], false);
            if (count($keys) > 1 || ($keys && ($keys[0]->parent_schema !== $db->getDatabaseName()
                || $keys[0]->parent_table !== $prefix.'shifts' || $keys[0]->parent_column !== 'id'))) {
                throw new RuntimeException('Foreign key shift tidak sesuai: '.$name.'. Periksa definisinya sebelum migration.');
            }

            $mismatch = $child->charset !== $charset || $child->collation !== $collation;
            if (!$mismatch && $keys) {
                continue;
            }

            // Keep UUIDs within the legacy InnoDB index limit when converting to utf8mb4.
            $width = $mismatch ? min(191, (int) $child->max_length) : (int) $child->max_length;
            $value = "CONVERT(p.shift_id USING {$charset}) COLLATE {$collation}";
            if ($db->selectOne("SELECT p.id FROM {$table} p WHERE p.shift_id IS NOT NULL
                AND (CHAR_LENGTH(p.shift_id) > ? OR NOT EXISTS (SELECT 1 FROM {$parentSql} s WHERE s.id = {$value})) LIMIT 1",
                [$width], false)) {
                throw new RuntimeException('Planning memiliki shift yang tidak terdaftar atau ID terlalu panjang: '.$name.'. Periksa data sebelum migration.');
            }

            $key = $grammar->wrap($keys[0]->name ?? $prefix.$name.'_shift_id_foreign');
            $statements = [];
            if ($keys) {
                $statements[] = "ALTER TABLE {$table} DROP FOREIGN KEY {$key}";
            }
            if ($mismatch) {
                $nullable = $child->nullable === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL';
                $statements[] = "ALTER TABLE {$table} MODIFY `shift_id` VARCHAR({$width}) CHARACTER SET {$charset} COLLATE {$collation} {$nullable}";
            }
            $statements[] = "ALTER TABLE {$table} ADD CONSTRAINT {$key} FOREIGN KEY (`shift_id`) REFERENCES {$parentSql} (`id`) ON DELETE CASCADE ON UPDATE CASCADE";
            $operations = array_merge($operations, $statements);
        }

        // Pause planning writes during MySQL DDL. A retry also restores a missing constraint.
        foreach ($operations as $statement) {
            $db->statement($statement);
        }
    }

    public function down(): void
    {
        // Keep the repaired relationships and compatible character sets.
    }
};
