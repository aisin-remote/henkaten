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
