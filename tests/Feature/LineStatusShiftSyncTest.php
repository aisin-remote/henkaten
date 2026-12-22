<?php

namespace Tests\Feature;

use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Services\DashboardNotifier;
use App\Services\LineStatusService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class LineStatusShiftSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('shifts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->time('time_start');
            $table->time('time_end');
            $table->timestamps();
        });
        Schema::create('origins', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('lines', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('origin_id');
            $table->string('name');
            $table->string('status_man')->default('running');
            $table->string('status_method')->default('running');
            $table->string('status_machine')->default('running');
            $table->string('status_material')->default('running');
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_10_05_000001_add_status_shift_key_to_lines_table.php');
        $migration->up();

        // Observer status line menulis ke tabel ini tiap kali status berubah.
        $migration = require database_path('migrations/2026_10_08_000001_create_line_status_events_table.php');
        $migration->up();

        Schema::create('henkaten_managements', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('origin_id');
            $table->string('4M')->nullable();
            $table->string('henkaten_item')->nullable();
            $table->timestamps();
        });
        Schema::create('henkatens', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('4M');
            $table->string('status');
            $table->string('shift_id');
            $table->string('line_id');
            $table->string('category')->nullable();
            $table->string('henkaten_management_id');
            $table->string('abnormality')->nullable();
            $table->timestamp('date');
            $table->string('is_done');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_17_000002_create_henkaten_man_periods.php'))->up();
        Schema::create('troubleshoots', function (Blueprint $table) {
            $table->string('henkaten_id');
        });
        Schema::create('approvals', function (Blueprint $table) {
            $table->string('henkaten_id');
            $table->string('ldr')->nullable();
        });
    }

    public function test_all_origins_keep_unsolved_status_and_reset_after_it_is_solved(): void
    {
        $this->createShift('shift-1', 'Shift 1', '06:00:00', '14:15:00');
        $shift2 = $this->createShift('shift-2', 'Shift 2', '14:16:00', '22:15:00');
        $this->createShift('shift-3', 'Shift 3', '22:16:00', '06:00:00');

        $dc = $this->createLineWithOpenStop('origin-dc', 'DC', 'DC Line', $shift2);
        $electric = $this->createLineWithOpenStop('origin-electric', 'ELECTRIC', 'Electric Line', $shift2);

        $notifier = Mockery::mock(DashboardNotifier::class);
        $notifier->shouldReceive('afterCommit')->once();
        $service = new LineStatusService($notifier);

        $this->assertSame(0, $service->syncShift(Carbon::parse('2026-10-05 14:16:00')));
        $this->assertSame('stop', $dc->fresh()->status_man);
        $this->assertSame('stop', $electric->fresh()->status_man);

        Henkaten::query()->update(['is_done' => '1']);
        Line::query()->update(['status_man' => 'henkaten']);

        $this->assertSame(2, $service->syncShift(Carbon::parse('2026-10-05 22:16:00')));
        $this->assertSame('running', $dc->fresh()->status_man);
        $this->assertSame('running', $electric->fresh()->status_man);
    }

    public function test_sync_all_uses_fallback_without_overriding_an_open_problem(): void
    {
        $shift = $this->createShift('shift-1', 'Shift 1', '06:00:00', '14:15:00');
        $line = $this->createLineWithOpenStop('origin-dc', 'DC', 'DC Line', $shift);

        $service = new LineStatusService(Mockery::mock(DashboardNotifier::class));
        $statuses = $service->syncAll($line, 'off');

        $this->assertSame('stop', $statuses['man']);
        $this->assertSame('off', $statuses['method']);
        $this->assertSame('off', $statuses['material']);
        $this->assertSame('off', $statuses['machine']);
    }

    public function test_midnight_keeps_shift_three_and_six_am_resets_once(): void
    {
        $shift1 = $this->createShift('shift-1', 'Shift 1', '06:00:00', '14:15:00');
        $this->createShift('shift-2', 'Shift 2', '14:16:00', '22:15:00');
        $shift3 = $this->createShift('shift-3', 'Shift 3', '22:16:00', '06:00:00');
        $line = $this->createLineWithOpenStop('origin-dc', 'DC', 'DC Line', $shift3);
        $line->update(['status_shift_key' => '2026-10-05:shift-3']);

        $notifier = Mockery::mock(DashboardNotifier::class);
        $notifier->shouldReceive('afterCommit')->once();
        $service = new LineStatusService($notifier);

        $this->assertSame(0, $service->syncShift(Carbon::parse('2026-10-05 23:59:59')));
        $this->assertSame(0, $service->syncShift(Carbon::parse('2026-10-06 00:00:00')));
        $this->assertSame(0, $service->syncShift(Carbon::parse('2026-10-06 05:59:59')));
        $this->assertSame('2026-10-05:shift-3', $line->fresh()->status_shift_key);

        Henkaten::query()->update(['is_done' => '1']);
        $line->update(['status_man' => 'henkaten']);

        $this->assertSame(1, $service->syncShift(Carbon::parse('2026-10-06 06:00:00')));
        $this->assertSame('running', $line->fresh()->status_man);
        $this->assertSame('2026-10-06:'.$shift1->id, $line->fresh()->status_shift_key);
        $this->assertSame(0, $service->syncShift(Carbon::parse('2026-10-06 06:00:00')));
    }

    private function createShift(string $id, string $name, string $start, string $end): Shift
    {
        return Shift::forceCreate([
            'id' => $id,
            'name' => $name,
            'time_start' => $start,
            'time_end' => $end,
        ]);
    }

    private function createLineWithOpenStop(string $originId, string $originName, string $lineName, Shift $shift): Line
    {
        $origin = Origin::forceCreate([
            'id' => $originId,
            'name' => $originName,
        ]);

        $line = Line::forceCreate([
            'id' => $originId.'-line',
            'origin_id' => $origin->id,
            'name' => $lineName,
            'status_man' => 'stop',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'status_shift_key' => '2026-10-05:shift-1',
        ]);

        $management = HenkatenManagement::forceCreate([
            'id' => $originId.'-management',
            'origin_id' => $origin->id,
            '4M' => 'man',
            'henkaten_item' => 'Test',
        ]);

        Henkaten::forceCreate([
            'id' => $originId.'-henkaten',
            '4M' => 'man',
            'status' => 'stop',
            'shift_id' => $shift->id,
            'line_id' => $line->id,
            'category' => 'Other',
            'henkaten_management_id' => $management->id,
            'abnormality' => 'Test',
            'date' => '2026-10-05 14:16:00',
            'is_done' => '0',
        ]);

        return $line;
    }
}
