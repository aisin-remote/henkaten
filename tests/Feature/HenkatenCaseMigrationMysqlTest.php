<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HenkatenCaseMigrationMysqlTest extends TestCase
{
    private ?string $database = null;
    private string $originalConnection = 'sqlite';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_MIGRATION_TESTS') !== '1') {
            $this->markTestSkipped('Aktifkan RUN_MYSQL_MIGRATION_TESTS=1 untuk MySQL lokal terisolasi.');
        }
        $mysql = config('database.connections.mysql');
        if (! in_array($mysql['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->markTestSkipped('Pengujian hanya boleh memakai MySQL lokal.');
        }
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.case_admin' => array_replace($mysql, ['database' => 'information_schema', 'prefix' => ''])]);
        $database = 'henkaten_case_test_'.bin2hex(random_bytes(5));
        DB::connection('case_admin')->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8 COLLATE utf8_unicode_ci");
        $this->database = $database;
        config(['database.connections.case_test' => array_replace($mysql, ['database' => $database, 'prefix' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]);
        DB::setDefaultConnection('case_test');
        DB::statement('CREATE TABLE `lines` (id VARCHAR(191) PRIMARY KEY, name VARCHAR(100)) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci');
        DB::statement('CREATE TABLE henkatens (id VARCHAR(191) PRIMARY KEY, line_id VARCHAR(191), `date` DATETIME,
            created_at DATETIME, updated_at DATETIME, FOREIGN KEY (line_id) REFERENCES `lines`(id)) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_unicode_ci');
        DB::table('lines')->insert(['id' => 'line-1', 'name' => 'LEGACY LINE']);
        foreach (range(1, 4) as $i) {
            DB::table('henkatens')->insert(['id' => 'case-'.$i, 'line_id' => 'line-1', 'date' => '2026-11-24 08:00:00',
                'created_at' => '2026-11-24 08:00:00', 'updated_at' => '2026-11-24 08:00:00']);
        }
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            if (! preg_match('/^henkaten_case_test_[a-f0-9]{10}$/D', $this->database)) {
                throw new \RuntimeException('Nama schema pengujian tidak valid.');
            }
            DB::purge('case_test');
            DB::setDefaultConnection($this->originalConnection);
            DB::connection('case_admin')->statement("DROP DATABASE `{$this->database}`");
        }
        parent::tearDown();
    }

    public function test_migration_preserves_legacy_foreign_keys_and_can_be_retried(): void
    {
        $migration = require database_path('migrations/2026_11_24_000001_create_machines_and_case_references.php');
        $before = DB::selectOne('SHOW CREATE TABLE henkatens')->{'Create Table'};
        $migration->up();
        $migration->up();
        $mapMigration = require database_path('migrations/2026_11_24_000002_create_machine_map_positions.php');
        $mapMigration->up();
        $mapMigration->up();
        $this->assertSame($before, DB::selectOne('SHOW CREATE TABLE henkatens')->{'Create Table'});
        $this->assertSame(4, DB::table('henkatens')->count());
        $this->assertSame('InnoDB', DB::selectOne("SHOW TABLE STATUS LIKE 'henkaten_number_sequences'")->Engine);
        $this->assertSame('InnoDB', DB::selectOne("SHOW TABLE STATUS LIKE 'machine_map_positions'")->Engine);
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled);
    }

    public function test_concurrent_allocators_serialize_the_daily_counter_and_same_case_is_idempotent(): void
    {
        $migration = require database_path('migrations/2026_11_24_000001_create_machines_and_case_references.php');
        $migration->up();
        $worker = tempnam(sys_get_temp_dir(), 'hk-case-test-');
        file_put_contents($worker, <<<'PHP'
<?php
$input = json_decode(stream_get_contents(STDIN), true);
require $input['root'].'/vendor/autoload.php';
$app = require $input['root'].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.worker' => $input['connection'], 'database.default' => 'worker']);
try {
    $incident = App\Models\Henkaten::findOrFail($input['id']);
    Illuminate\Support\Facades\DB::transaction(function () use ($incident) {
        $reference = App\Services\HenkatenNumber::assign($incident);
        usleep(150000);
        echo $reference->case_number;
    });
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage());
    exit(1);
}
PHP);
        $processes = [];
        try {
            foreach (['case-1', 'case-2', 'case-3', 'case-4', 'case-1'] as $id) {
                $process = proc_open([PHP_BINARY, $worker], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $this->assertIsResource($process);
                fwrite($pipes[0], json_encode(['root' => base_path(), 'id' => $id, 'connection' => config('database.connections.case_test')]));
                fclose($pipes[0]);
                $processes[] = [$process, $pipes];
            }
            $numbers = [];
            foreach ($processes as [$process, $pipes]) {
                $numbers[] = stream_get_contents($pipes[1]);
                $errors = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                $this->assertSame(0, proc_close($process), $errors);
            }
            $processes = [];
            $this->assertSame($numbers[0], $numbers[4]);
            $this->assertCount(4, array_unique($numbers));
            $this->assertSame(4, (int) DB::table('henkaten_number_sequences')->value('last_number'));
            $this->assertSame(4, DB::table('henkaten_references')->count());
        } finally {
            foreach ($processes as [$process, $pipes]) {
                if (is_resource($process)) proc_terminate($process);
                foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
                if (is_resource($process)) proc_close($process);
            }
            unlink($worker);
        }
    }
}
