<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WhatsAppDeliveryMigrationMysqlTest extends TestCase
{
    private ?string $testDatabase = null;
    private string $originalConnection = 'sqlite';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_MIGRATION_TESTS') !== '1') {
            $this->markTestSkipped('Aktifkan RUN_MYSQL_MIGRATION_TESTS=1 untuk pengujian MySQL lokal terisolasi.');
        }
        $mysql = config('database.connections.mysql');
        if (!in_array($mysql['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->markTestSkipped('Test ini hanya boleh memakai server MySQL lokal.');
        }
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.wa_migration_admin' => array_replace($mysql, ['database' => 'information_schema', 'prefix' => ''])]);
        $database = 'henkaten_wa_migration_test_'.bin2hex(random_bytes(5));
        DB::connection('wa_migration_admin')->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->testDatabase = $database;
        config(['database.connections.wa_migration_test' => array_replace($mysql, ['database' => $database, 'prefix' => ''])]);
        DB::setDefaultConnection('wa_migration_test');
    }

    protected function tearDown(): void
    {
        if ($this->testDatabase !== null) {
            // Hanya schema acak yang dibuat test ini; tidak pernah database project.
            if (!preg_match('/^henkaten_wa_migration_test_[a-f0-9]{10}$/D', $this->testDatabase)) {
                throw new \RuntimeException('Nama schema test tidak valid; cleanup dibatalkan.');
            }
            DB::purge('wa_migration_test');
            DB::setDefaultConnection($this->originalConnection);
            DB::connection('wa_migration_admin')->statement("DROP DATABASE `{$this->testDatabase}`");
        }
        parent::tearDown();
    }

    /** @dataProvider parentDefinitions */
    public function test_new_table_uses_the_parent_column_collation(string $collation, bool $varchar): void
    {
        $this->createParent($collation, $varchar);
        $this->migration()->up();
        $this->assertSame($this->collation('henkatens', 'id'), $this->collation('whatsapp_deliveries', 'henkaten_id'));
        $this->insertDelivery();
        DB::table('henkatens')->delete();
        $this->assertSame(0, DB::table('whatsapp_deliveries')->count());
    }

    public static function parentDefinitions(): array
    {
        return [['utf8_unicode_ci', false], ['utf8_unicode_ci', true], ['utf8mb4_general_ci', false]];
    }

    public function test_partial_table_is_repaired_and_reruns_preserve_its_rows(): void
    {
        $this->createParent('utf8mb4_unicode_ci', false);
        $this->migration()->up();
        $this->insertDelivery();
        Schema::table('whatsapp_deliveries', fn (Blueprint $table) => $table->dropForeign(['henkaten_id']));
        DB::statement('ALTER TABLE henkatens MODIFY id CHAR(36) CHARACTER SET utf8 COLLATE utf8_unicode_ci NOT NULL');
        $originalParentCollation = $this->collation('henkatens', 'id');
        $this->migration()->up();
        $this->migration()->up();
        $this->assertSame($originalParentCollation, $this->collation('henkatens', 'id'));
        $this->assertSame($originalParentCollation, $this->collation('whatsapp_deliveries', 'henkaten_id'));
        $this->assertSame('Pesan & emoji 🧪 tetap utuh', DB::table('whatsapp_deliveries')->value('message'));
        $this->assertSame(1, DB::table('whatsapp_deliveries')->count());
        $this->assertCount(1, DB::select("SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='whatsapp_deliveries' AND REFERENCED_TABLE_NAME='henkatens'"));
    }

    public function test_unsupported_parent_engine_is_reported_without_converting_it(): void
    {
        $this->createParent('utf8_unicode_ci', false, 'MyISAM');
        try {
            $this->migration()->up();
            $this->fail('Migration harus menolak engine yang tidak mendukung FK.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('engine InnoDB', $exception->getMessage());
        }
        $engine = DB::selectOne("SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='henkatens'");
        $this->assertSame('MyISAM', $engine->engine);
        $this->assertFalse(Schema::hasTable('whatsapp_deliveries'));
    }

    private function migration()
    {
        return require database_path('migrations/2026_10_26_000001_create_whatsapp_deliveries_table.php');
    }

    private function createParent(string $collation, bool $varchar, string $engine = 'InnoDB'): void
    {
        Schema::create('henkatens', function (Blueprint $table) use ($collation, $varchar, $engine) {
            $table->engine = $engine;
            $table->charset = str_starts_with($collation, 'utf8mb4') ? 'utf8mb4' : 'utf8';
            $table->collation = $collation;
            $varchar ? $table->string('id', 191)->primary() : $table->char('id', 36)->primary();
        });
    }

    private function collation(string $table, string $column): string
    {
        return DB::selectOne('SELECT COLLATION_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column])->name;
    }

    private function insertDelivery(): void
    {
        $id = '11111111-1111-4111-8111-111111111111';
        DB::table('henkatens')->insert(['id' => $id]);
        DB::table('whatsapp_deliveries')->insert(['id' => '22222222-2222-4222-8222-222222222222',
            'henkaten_id' => $id, 'kind' => 'incident', 'phone' => 'test@g.us', 'message' => 'Pesan & emoji 🧪 tetap utuh']);
    }
}
