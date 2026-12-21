<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HenkatenSelectionsMigrationMysqlTest extends TestCase
{
    private ?string $testDatabase = null;

    private string $originalConnection = 'sqlite';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_MIGRATION_TESTS') !== '1') {
            $this->markTestSkipped('Aktifkan RUN_MYSQL_MIGRATION_TESTS=1 untuk MySQL lokal terisolasi.');
        }
        $mysql = config('database.connections.mysql');
        if (! in_array($mysql['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->markTestSkipped('Pengujian ini hanya boleh memakai MySQL lokal.');
        }
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.selection_admin' => array_replace($mysql, ['database' => 'information_schema', 'prefix' => ''])]);
        $database = 'henkaten_selection_test_'.bin2hex(random_bytes(5));
        DB::connection('selection_admin')->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8 COLLATE utf8_unicode_ci");
        $this->testDatabase = $database;
        config(['database.connections.selection_test' => array_replace($mysql, ['database' => $database, 'prefix' => ''])]);
        DB::setDefaultConnection('selection_test');
    }

    protected function tearDown(): void
    {
        if ($this->testDatabase !== null) {
            if (! preg_match('/^henkaten_selection_test_[a-f0-9]{10}$/D', $this->testDatabase)) {
                throw new \RuntimeException('Nama schema pengujian tidak valid.');
            }
            DB::purge('selection_test');
            DB::setDefaultConnection($this->originalConnection);
            DB::connection('selection_admin')->statement("DROP DATABASE `{$this->testDatabase}`");
        }
        parent::tearDown();
    }

    public function test_legacy_foreign_keys_and_data_survive_the_alter_and_checks_are_restored(): void
    {
        $this->legacyTables();
        $duringAlter = [];
        DB::listen(function (QueryExecuted $query) use (&$duringAlter) {
            if (str_starts_with(strtolower($query->sql), 'alter table `henkatens`')) {
                $duringAlter[] = $this->checks();
            }
        });
        $this->migration()->up();
        $this->assertNotEmpty($duringAlter);
        $this->assertSame([0], array_values(array_unique($duringAlter)));
        $this->assertSame(1, $this->checks());
        $this->assertSame('Other', DB::table('henkatens')->value('category'));
        $this->assertSame(1, DB::table('approvals')->count());
        $this->assertTrue(Schema::hasColumns('henkatens', ['categories', 'henkaten_tables']));
        $this->expectException(QueryException::class);
        DB::table('approvals')->insert(['id' => 'invalid', 'henkaten_id' => 'missing']);
    }

    public function test_partial_migration_can_be_retried_without_rewriting_existing_values(): void
    {
        $this->legacyTables();
        DB::statement('ALTER TABLE henkatens ADD categories TEXT NULL');
        DB::table('henkatens')->update(['categories' => '["Cost Issue","Quality Issue"]']);
        $this->migration()->up();
        $this->migration()->up();
        $this->assertSame('["Cost Issue","Quality Issue"]', DB::table('henkatens')->value('categories'));
        $this->assertSame(1, $this->checks());
        $this->assertSame(1, DB::table('henkatens')->count());
    }

    public function test_session_checks_are_restored_even_when_alter_fails(): void
    {
        DB::statement("CREATE VIEW henkatens AS SELECT 'legacy' AS id");
        try {
            $this->migration()->up();
            $this->fail('ALTER pada view seharusnya ditolak MySQL.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('henkatens', $exception->getMessage());
        }
        $this->assertSame(1, $this->checks());
    }

    public function test_existing_disabled_session_state_is_preserved_and_rollback_restores_checks(): void
    {
        $this->legacyTables();
        DB::statement('SET SESSION foreign_key_checks = 0');
        $this->migration()->up();
        $this->assertSame(0, $this->checks());
        DB::statement('SET SESSION foreign_key_checks = 1');
        $this->migration()->down();
        $this->assertSame(1, $this->checks());
        $this->assertFalse(Schema::hasColumn('henkatens', 'categories'));
        $this->assertSame('Other', DB::table('henkatens')->value('category'));
        $this->assertSame(1, DB::table('approvals')->count());
    }

    public function test_line_active_flag_preserves_legacy_references_and_is_safe_to_retry(): void
    {
        DB::statement('CREATE TABLE origins (id VARCHAR(191) PRIMARY KEY) ENGINE=InnoDB');
        DB::statement('CREATE TABLE `lines` (id VARCHAR(191) PRIMARY KEY, origin_id VARCHAR(191) NOT NULL,
            FOREIGN KEY (origin_id) REFERENCES origins(id)) ENGINE=InnoDB');
        DB::statement('CREATE TABLE positions (id VARCHAR(191) PRIMARY KEY, line_id VARCHAR(191) NOT NULL,
            FOREIGN KEY (line_id) REFERENCES `lines`(id)) ENGINE=InnoDB');
        DB::table('origins')->insert(['id' => 'origin-1']);
        DB::table('lines')->insert(['id' => 'line-1', 'origin_id' => 'origin-1']);
        DB::table('positions')->insert(['id' => 'pos-1', 'line_id' => 'line-1']);

        $duringAlter = [];
        DB::listen(function (QueryExecuted $query) use (&$duringAlter) {
            if (str_starts_with(strtolower($query->sql), 'alter table `lines`')) {
                $duringAlter[] = $this->checks();
            }
        });

        $migration = require database_path('migrations/2026_12_10_000002_add_active_flag_to_lines.php');
        $migration->up();
        $this->assertSame(1, (int) DB::table('lines')->value('is_active'));
        DB::table('lines')->update(['is_active' => false]);
        $migration->up();
        $this->assertSame(0, (int) DB::table('lines')->value('is_active'));
        $migration->down();

        $this->assertSame([0, 0], $duringAlter);
        $this->assertSame(1, $this->checks());
        $this->assertFalse(Schema::hasColumn('lines', 'is_active'));
        $this->assertSame('origin-1', DB::table('lines')->value('origin_id'));
        $this->assertSame('line-1', DB::table('positions')->value('line_id'));
        $this->expectException(QueryException::class);
        DB::table('positions')->insert(['id' => 'bad-pos', 'line_id' => 'missing']);
    }

    public function test_line_active_flag_restores_session_checks_if_alter_fails(): void
    {
        DB::statement("CREATE VIEW `lines` AS SELECT 'legacy' AS id");
        $migration = require database_path('migrations/2026_12_10_000002_add_active_flag_to_lines.php');
        try {
            $migration->up();
            $this->fail('ALTER pada view seharusnya ditolak MySQL.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('alter table `lines`', strtolower($exception->getSql()));
        }
        $this->assertSame(1, $this->checks());
    }

    public function test_pivot_repair_matches_parent_collations_and_preserves_briefing_data(): void
    {
        $this->legacyPivots();
        $before = DB::table('pivots')->first();
        $migration = require database_path('migrations/2026_12_17_000001_repair_pivot_foreign_keys.php');
        $migration->up();
        $migration->up();

        $this->assertEquals($before, DB::table('pivots')->first());
        $this->assertSame(1, $this->checks());
        $this->assertEquals(6, DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $this->testDatabase)->where('TABLE_NAME', 'pivots')
            ->whereNotNull('REFERENCED_TABLE_NAME')->count());

        foreach (['supervisor_id' => 'employees', 'first_pic_id' => 'employees', 'second_pic_id' => 'employees',
            'origin_id' => 'origins', 'theme_id' => 'themes', 'yell_id' => 'yells'] as $column => $parent) {
            $query = 'SELECT COLLATION_NAME AS collation FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?';
            $this->assertSame(DB::selectOne($query, [$parent, 'id'])->collation,
                DB::selectOne($query, ['pivots', $column])->collation);
        }

        DB::table('pivots')->insert(['id' => 'new-briefing', 'supervisor_id' => 'employee-1',
            'first_pic_id' => 'employee-1', 'second_pic_id' => 'employee-1', 'origin_id' => 'origin-1']);
        $this->expectException(QueryException::class);
        DB::table('pivots')->insert(['id' => 'invalid', 'supervisor_id' => 'missing']);
    }

    public function test_pivot_repair_stops_before_schema_changes_when_a_reference_is_orphaned(): void
    {
        $this->legacyPivots();
        DB::statement('SET SESSION foreign_key_checks = 0');
        DB::table('pivots')->update(['second_pic_id' => 'missing']);
        DB::statement('SET SESSION foreign_key_checks = 1');
        $before = DB::selectOne('SHOW CREATE TABLE pivots')->{'Create Table'};

        try {
            (require database_path('migrations/2026_12_17_000001_repair_pivot_foreign_keys.php'))->up();
            $this->fail('Orphaned briefing should prevent schema changes.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('second_pic_id', $exception->getMessage());
        }

        $this->assertSame($before, DB::selectOne('SHOW CREATE TABLE pivots')->{'Create Table'});
        $this->assertSame('missing', DB::table('pivots')->value('second_pic_id'));
        $this->assertSame(1, $this->checks());
    }

    public function test_planning_shift_repair_preserves_existing_assignments_and_restores_foreign_keys(): void
    {
        $this->legacyPlanningShifts();
        $legacyShiftKeyExists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $this->testDatabase)->where('TABLE_NAME', 'employee_active')
            ->where('CONSTRAINT_NAME', 'employee_active_shift_id_foreign')->exists();
        $duringAlter = [];
        DB::listen(function (QueryExecuted $query) use (&$duringAlter) {
            if (str_starts_with(strtolower($query->sql), 'alter table')) {
                $duringAlter[] = [$query->sql, $this->checks()];
            }
        });
        $migration = require database_path('migrations/2026_12_21_000001_repair_planning_shift_foreign_keys.php');
        $migration->up();
        $alterCount = count($duringAlter);
        $migration->up();
        $this->assertSame($alterCount, count($duringAlter));
        $this->assertNotEmpty($duringAlter);
        foreach ($duringAlter as [$sql, $checks]) {
            $this->assertSame(str_contains($sql, 'ADD CONSTRAINT') ? 1 : 0, $checks);
        }
        if ($legacyShiftKeyExists) {
            $this->assertNotEmpty(array_filter($duringAlter, fn ($entry) => str_contains($entry[0], 'DROP FOREIGN KEY `employee_active_shift_id_foreign`')));
        }

        foreach (['employee_active', 'pic_active', 'mh_active'] as $table) {
            $this->assertSame('shift-1', DB::table($table)->where('id', 'old')->value('shift_id'));
            $this->assertSame('utf8mb4_unicode_ci', DB::selectOne('SELECT COLLATION_NAME AS collation
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
                [$table, 'shift_id'])->collation);
            DB::table($table)->insert(['id' => 'new', 'shift_id' => 'shift-1']);
            try {
                DB::table($table)->insert(['id' => 'invalid', 'shift_id' => 'missing']);
                $this->fail('The repaired foreign key must reject unknown shifts.');
            } catch (QueryException $exception) {
                $this->assertSame(1452, (int) $exception->errorInfo[1]);
            }
            $this->assertSame(2, DB::table($table)->count());
        }
        $this->assertSame('old', DB::table('attendance')->where('id', 'scan')->value('employee_active_id'));
        $this->assertSame('old', DB::table('pic_attendance')->where('id', 'scan')->value('pic_active_id'));
        $this->assertSame('employee-1', DB::table('employee_active')->where('id', 'old')->value('employee_id'));
        $this->assertSame('utf8mb4_unicode_ci', DB::selectOne('SELECT COLLATION_NAME AS collation
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
            ['employee_active', 'employee_id'])->collation);
        $this->assertSame(12, DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $this->testDatabase)
            ->whereNotNull('REFERENCED_TABLE_NAME')->count());
        $this->assertSame(1, $this->checks());
    }

    public function test_planning_shift_repair_preserves_tables_if_an_old_assignment_has_no_shift(): void
    {
        $this->legacyPlanningShifts();
        DB::table('mh_active')->update(['shift_id' => 'missing']);
        $before = DB::selectOne('SHOW CREATE TABLE employee_active')->{'Create Table'};

        try {
            (require database_path('migrations/2026_12_21_000001_repair_planning_shift_foreign_keys.php'))->up();
            $this->fail('Orphaned assignments must be investigated before changing the schema.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('mh_active', $exception->getMessage());
        }

        $this->assertSame($before, DB::selectOne('SHOW CREATE TABLE employee_active')->{'Create Table'});
        $this->assertSame('missing', DB::table('mh_active')->value('shift_id'));
        $this->assertSame(1, $this->checks());
    }

    public function test_planning_shift_repair_restores_checks_and_can_retry_when_ddl_is_interrupted(): void
    {
        $this->legacyPlanningShifts();
        $migration = require database_path('migrations/2026_12_21_000001_repair_planning_shift_foreign_keys.php');
        $interrupt = true;
        DB::listen(function (QueryExecuted $query) use (&$interrupt) {
            if ($interrupt && str_starts_with(strtolower($query->sql), 'alter table')) {
                $interrupt = false;
                throw new \RuntimeException('Simulated interrupted DDL');
            }
        });

        try {
            $migration->up();
            $this->fail('The migration should have been interrupted.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated interrupted DDL', $exception->getMessage());
        }

        $this->assertSame(1, $this->checks());
        $migration->up();
        $this->assertSame(1, $this->checks());
        $this->assertSame('shift-1', DB::table('employee_active')->where('id', 'old')->value('shift_id'));
        $this->assertSame(12, DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $this->testDatabase)
            ->whereNotNull('REFERENCED_TABLE_NAME')->count());
    }

    private function legacyPlanningShifts(): void
    {
        DB::statement('CREATE TABLE shifts (id CHAR(36) PRIMARY KEY) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci');
        DB::table('shifts')->insert(['id' => 'shift-1']);
        DB::statement('CREATE TABLE employees (id CHAR(36) PRIMARY KEY) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        DB::table('employees')->insert(['id' => 'employee-1']);
        foreach (['lines' => 'line-1', 'positions' => 'pos-1'] as $table => $id) {
            DB::statement("CREATE TABLE `{$table}` (id CHAR(36) PRIMARY KEY) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci");
            DB::table($table)->insert(['id' => $id]);
        }
        foreach (['employee_active', 'pic_active', 'mh_active'] as $table) {
            DB::statement("CREATE TABLE {$table} (id CHAR(36) PRIMARY KEY, shift_id VARCHAR(191) NOT NULL,
                employee_id VARCHAR(191), line_id VARCHAR(191), FOREIGN KEY (line_id) REFERENCES `lines`(id) ON DELETE CASCADE ON UPDATE CASCADE)
                ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci");
            DB::table($table)->insert(['id' => 'old', 'shift_id' => 'shift-1', 'employee_id' => 'employee-1', 'line_id' => 'line-1']);
        }
        DB::statement('ALTER TABLE employee_active ADD pos_id VARCHAR(191), ADD FOREIGN KEY (pos_id) REFERENCES positions(id) ON DELETE CASCADE ON UPDATE CASCADE');
        DB::table('employee_active')->update(['pos_id' => 'pos-1']);
        DB::statement('CREATE TABLE attendance (id CHAR(36) PRIMARY KEY, employee_active_id VARCHAR(191),
            FOREIGN KEY (employee_active_id) REFERENCES employee_active(id) ON DELETE CASCADE ON UPDATE CASCADE)
            ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci');
        DB::table('attendance')->insert(['id' => 'scan', 'employee_active_id' => 'old']);
        DB::statement('CREATE TABLE pic_attendance (id CHAR(36) PRIMARY KEY, pic_active_id VARCHAR(191))
            ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        DB::table('pic_attendance')->insert(['id' => 'scan', 'pic_active_id' => 'old']);

        // Keep one healthy existing key alongside the incompatible ones.
        DB::statement('ALTER TABLE employee_active MODIFY employee_id VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        DB::statement('ALTER TABLE employee_active ADD CONSTRAINT employee_active_employee_id_foreign
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE');
        DB::statement('ALTER TABLE employee_active ADD CONSTRAINT employee_active_shift_id_foreign
            FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE CASCADE ON UPDATE CASCADE');

        // Reproduce a legacy parent conversion leaving an existing incompatible key.
        DB::statement('SET SESSION foreign_key_checks = 0');
        try {
            DB::statement('ALTER TABLE shifts MODIFY id CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
        } catch (QueryException $exception) {
            // Newer MySQL versions reject the inconsistent state. Exercise a missing key instead.
            DB::statement('ALTER TABLE employee_active DROP FOREIGN KEY employee_active_shift_id_foreign');
            DB::statement('ALTER TABLE shifts MODIFY id CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
        } finally {
            DB::statement('SET SESSION foreign_key_checks = 1');
        }
    }

    private function legacyPivots(): void
    {
        foreach (['employees' => 'utf8mb4_unicode_ci', 'origins' => 'utf8mb4_unicode_ci',
            'themes' => 'utf8_unicode_ci', 'yells' => 'utf8mb4_unicode_ci'] as $table => $collation) {
            $charset = explode('_', $collation, 2)[0];
            DB::statement("CREATE TABLE {$table} (id CHAR(36) PRIMARY KEY) ENGINE=InnoDB CHARACTER SET {$charset} COLLATE {$collation}");
        }
        foreach (['employees' => 'employee-1', 'origins' => 'origin-1', 'themes' => 'theme-1', 'yells' => 'yell-1'] as $table => $id) {
            DB::table($table)->insert(['id' => $id]);
        }
        DB::statement('CREATE TABLE pivots (id CHAR(36) PRIMARY KEY, supervisor_id VARCHAR(255),
            first_pic_id VARCHAR(255), second_pic_id VARCHAR(255), origin_id VARCHAR(191), theme_id VARCHAR(255), yell_id VARCHAR(255),
            active_date DATE, custom_theme VARCHAR(255)) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci');
        // Some legacy engines keep incompatible constraints after a parent conversion with checks disabled.
        // Reproduce that state where supported; on other versions missing keys are repaired too.
        DB::statement('SET SESSION foreign_key_checks = 0');
        try {
            foreach (['supervisor_id' => 'employees', 'first_pic_id' => 'employees', 'second_pic_id' => 'employees',
                'origin_id' => 'origins', 'theme_id' => 'themes', 'yell_id' => 'yells'] as $column => $parent) {
                try {
                    DB::statement("ALTER TABLE pivots ADD CONSTRAINT pivots_{$column}_foreign FOREIGN KEY ({$column}) REFERENCES {$parent}(id) ON DELETE CASCADE ON UPDATE CASCADE");
                } catch (QueryException $exception) {
                    if ($parent === 'themes') {
                        throw $exception;
                    }
                }
            }
            DB::table('pivots')->insert(['id' => 'old-briefing', 'supervisor_id' => 'employee-1', 'first_pic_id' => 'employee-1',
                'second_pic_id' => 'employee-1', 'origin_id' => 'origin-1', 'theme_id' => 'theme-1', 'yell_id' => 'yell-1',
                'active_date' => '2026-12-16', 'custom_theme' => 'Keep this value']);
        } finally {
            DB::statement('SET SESSION foreign_key_checks = 1');
        }
    }

    private function legacyTables(): void
    {
        DB::statement('CREATE TABLE henkaten_managements (id VARCHAR(191) PRIMARY KEY) ENGINE=InnoDB');
        DB::statement("CREATE TABLE henkatens (id VARCHAR(191) PRIMARY KEY, category ENUM('Other') NULL,
            henkaten_management_id VARCHAR(191) NULL, FOREIGN KEY (henkaten_management_id) REFERENCES henkaten_managements(id)) ENGINE=InnoDB");
        DB::statement('CREATE TABLE approvals (id VARCHAR(191) PRIMARY KEY, henkaten_id VARCHAR(191),
            FOREIGN KEY (henkaten_id) REFERENCES henkatens(id)) ENGINE=InnoDB');
        DB::table('henkaten_managements')->insert(['id' => 'table-1']);
        DB::table('henkatens')->insert(['id' => 'legacy', 'category' => 'Other', 'henkaten_management_id' => 'table-1']);
        DB::table('approvals')->insert(['id' => 'approval-1', 'henkaten_id' => 'legacy']);
    }

    private function checks(): int
    {
        return (int) DB::connection()->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled', [], false)->enabled;
    }

    private function migration()
    {
        return require database_path('migrations/2026_11_23_000001_add_multiple_henkaten_selections.php');
    }
}
