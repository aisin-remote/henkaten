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
        // A legacy ALTER can rebuild the table and validate its other outgoing
        // and incoming foreign keys, including the attendance references.
        $planningReferences = ['shift_id' => 'shifts', 'employee_id' => 'employees', 'line_id' => 'lines'];
        $references = [
            'employee_active' => $planningReferences + ['pos_id' => 'positions'],
            'pic_active' => $planningReferences,
            'mh_active' => $planningReferences,
            'attendance' => ['employee_active_id' => 'employee_active'],
            'pic_attendance' => ['pic_active_id' => 'pic_active'],
        ];
        $drops = $changes = $adds = [];
        foreach ($references as $name => $columns) {
            $table = $grammar->wrapTable($name);
            foreach ($columns as $column => $parentTable) {
                $label = $name.'.'.$column;
                $child = $db->selectOne($metadata, [$prefix.$name, $column], false);
                $parent = $db->selectOne($metadata, [$prefix.$parentTable, 'id'], false);
                if (!$child || !$parent || !in_array($child->data_type, ['char', 'varchar'], true)
                    || !in_array($parent->data_type, ['char', 'varchar'], true)
                    || !preg_match('/^[a-zA-Z0-9_]+$/D', (string) $parent->charset)
                    || !preg_match('/^[a-zA-Z0-9_]+$/D', (string) $parent->collation)) {
                    throw new RuntimeException('Struktur relasi planning tidak dikenali: '.$label);
                }

                $keys = $db->select('SELECT CONSTRAINT_NAME AS name, REFERENCED_TABLE_SCHEMA AS parent_schema,
                    REFERENCED_TABLE_NAME AS parent_table, REFERENCED_COLUMN_NAME AS parent_column
                    FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                    AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$prefix.$name, $column], false);
                if (count($keys) > 1 || ($keys && ($keys[0]->parent_schema !== $db->getDatabaseName()
                    || $keys[0]->parent_table !== $prefix.$parentTable || $keys[0]->parent_column !== 'id'))) {
                    throw new RuntimeException('Foreign key planning tidak sesuai: '.$label.'. Periksa definisinya sebelum migration.');
                }

                $charset = $parent->charset;
                $collation = $parent->collation;
                $mismatch = $child->charset !== $charset || $child->collation !== $collation;
                if (!$mismatch && $keys) {
                    continue;
                }

                // Keep UUIDs within the legacy InnoDB index limit when converting to utf8mb4.
                $width = $mismatch ? min(191, (int) $child->max_length) : (int) $child->max_length;
                $parentSql = $grammar->wrapTable($parentTable);
                $columnSql = $grammar->wrap($column);
                $value = "CONVERT(p.{$columnSql} USING {$charset}) COLLATE {$collation}";
                if ($db->selectOne("SELECT p.id FROM {$table} p WHERE p.{$columnSql} IS NOT NULL
                    AND (CHAR_LENGTH(p.{$columnSql}) > ? OR NOT EXISTS (SELECT 1 FROM {$parentSql} s WHERE s.id = {$value})) LIMIT 1",
                    [$width], false)) {
                    throw new RuntimeException('Referensi planning tidak terdaftar atau ID terlalu panjang: '.$label.'. Periksa data sebelum migration.');
                }

                $key = $grammar->wrap($keys[0]->name ?? $prefix.$name.'_'.$column.'_foreign');
                if ($keys) {
                    $drops[$table][] = "DROP FOREIGN KEY {$key}";
                }
                if ($mismatch) {
                    $nullable = $child->nullable === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL';
                    $changes[$table][] = "MODIFY {$columnSql} VARCHAR({$width}) CHARACTER SET {$charset} COLLATE {$collation} {$nullable}";
                }
                $adds[$table][] = "ADD CONSTRAINT {$key} FOREIGN KEY ({$columnSql}) REFERENCES {$parentSql} (`id`) ON DELETE CASCADE ON UPDATE CASCADE";
            }
        }

        if (!$adds) {
            return;
        }

        // Legacy MySQL may reject a table rename even while dropping an invalid
        // key. All affected references were checked above. Pause application writes
        // while temporarily suspending checks on this migration connection only.
        $db->statement('SET SESSION foreign_key_checks = 0');
        try {
            foreach ([$drops, $changes] as $phase) {
                foreach ($phase as $table => $operations) {
                    $db->statement("ALTER TABLE {$table} ".implode(', ', $operations));
                }
            }
        } finally {
            $db->statement('SET SESSION foreign_key_checks = 1');
        }

        // Recreate with checks enabled so MySQL validates the existing rows too.
        // If interrupted, the next run detects and restores missing constraints.
        foreach ($adds as $table => $operations) {
            $db->statement("ALTER TABLE {$table} ".implode(', ', $operations));
        }
    }

    public function down(): void
    {
        // Keep the repaired relationships and compatible character sets.
    }
};
