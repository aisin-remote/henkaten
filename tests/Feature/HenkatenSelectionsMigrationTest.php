<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HenkatenSelectionsMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('sqlite');
        Schema::create('henkatens', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('category')->nullable();
        });
        DB::table('henkatens')->insert(['id' => 'legacy', 'category' => 'Other']);
    }

    public function test_reruns_preserve_existing_incidents_and_selections(): void
    {
        $migration = $this->migration();
        $migration->up();
        $values = ['categories' => '["Cost Issue","Quality Issue"]', 'henkaten_tables' => '[{"id":"table-1","table_no":"HK-01"}]'];
        DB::table('henkatens')->where('id', 'legacy')->update($values);
        $migration->up();
        $this->assertSame('Other', DB::table('henkatens')->value('category'));
        foreach ($values as $column => $value) {
            $this->assertSame($value, DB::table('henkatens')->value($column));
        }
    }

    /** @dataProvider partialColumns */
    public function test_partially_applied_migration_only_adds_the_missing_column(string $column): void
    {
        Schema::table('henkatens', fn (Blueprint $table) => $table->text($column)->nullable());
        DB::table('henkatens')->update([$column => '["keep"]']);
        $this->migration()->up();
        $this->assertTrue(Schema::hasColumns('henkatens', ['categories', 'henkaten_tables']));
        $this->assertSame('["keep"]', DB::table('henkatens')->value($column));
        $this->assertSame('Other', DB::table('henkatens')->value('category'));
    }

    public static function partialColumns(): array
    {
        return [['categories'], ['henkaten_tables']];
    }

    public function test_rollback_is_repeatable_and_preserves_legacy_columns_and_rows(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('henkatens', 'categories'));
        $this->assertFalse(Schema::hasColumn('henkatens', 'henkaten_tables'));
        $this->assertSame('Other', DB::table('henkatens')->value('category'));
    }

    private function migration()
    {
        return require database_path('migrations/2026_11_23_000001_add_multiple_henkaten_selections.php');
    }
}
