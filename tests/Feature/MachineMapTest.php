<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Machine;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use App\Services\HenkatenNumber;
use App\Services\LineMapLayout;
use App\Services\MachineMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MachineMapTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Line $line;
    private User $user;
    private array $layout;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create(['name' => 'DCAA01', 'origin_id' => $this->origin->id, 'photo' => 'AS1.png', 'total_emp' => 2,
            'status_man' => 'running', 'status_machine' => 'running', 'status_material' => 'running', 'status_method' => 'running']);
        $this->user = User::create(['name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'origin_id' => $this->origin->id, 'password' => bcrypt('test')]);
        $this->actingAs($this->user);
        $this->layout = LineMapLayout::forPhoto($this->line->photo);
    }

    private function object(int $id): array
    {
        $object = collect($this->layout['objects'])->firstWhere('id', $id);
        return ['map_object_id' => $id, 'map_key' => MachineMap::targetKey($this->line, $this->layout, $object)];
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['code' => 'ASSET-001', 'name' => 'Test machine', 'line_id' => $this->line->id,
            'origin_id' => $this->origin->id, 'is_active' => true], $changes);
    }

    private function machine(int $objectId = 0, array $changes = []): Machine
    {
        $machine = Machine::create($this->payload($changes));
        MachineMap::bind($machine, $this->line, $objectId, $this->object($objectId)['map_key']);
        return $machine;
    }

    private function incident(Machine $machine, string $status = 'henkaten'): Henkaten
    {
        $incident = Henkaten::create(['line_id' => $this->line->id, '4M' => 'machine', 'status' => $status,
            'date' => now(), 'is_done' => '0', 'abnormality' => 'Test problem']);
        HenkatenNumber::assign($incident, $machine);
        Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        return $incident;
    }

    public function test_live_map_only_sends_geometry_on_change_or_rotation_and_checks_origin(): void
    {
        $machine = $this->machine();
        $url = route('line.map.live', $this->line);
        $first = $this->getJson($url.'?arah=0')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('machines.0.history_url', route('machines.history', $machine));
        $key = $first->json('scene');
        $this->assertStringContainsString('data-arah="0"', $first->json('iso'));
        $this->assertStringNotContainsString('id="henkatenHistory"', $first->getContent());

        $incident = $this->incident($machine, 'stop');
        $this->line->update(['status_method' => 'henkaten', 'status_material' => 'stop', 'status_man' => 'henkaten']);
        $next = $this->getJson($url.'?arah=0&scene='.$key)->assertOk()
            ->assertJsonPath('statuses.machine', 'stop')->assertJsonPath('statuses.method', 'henkaten')
            ->assertJsonPath('statuses.material', 'stop')->assertJsonPath('statuses.man', 'henkaten')
            ->assertJsonPath('overall', 'STOP')->assertJsonPath('machines.0.url', route('henkaten.show', $incident));
        $this->assertArrayNotHasKey('iso', $next->json());
        $this->assertStringContainsString('Test problem', $next->json('statusRows'));
        $rotated = $this->getJson($url.'?arah=2&rotate=1&scene='.$key)->assertOk()
            ->assertJsonPath('machines.0.status', 'stop')->assertJsonPath('scene', $key);
        $this->assertStringContainsString('data-arah="2"', $rotated->json('iso'));
        $this->getJson($url.'?arah=4')->assertUnprocessable();
        $other = Line::create(['name' => 'Other', 'origin_id' => Origin::create(['name' => 'MA'])->id, 'photo' => 'AS1.png']);
        $this->getJson(route('line.map.live', $other).'?arah=0')->assertForbidden();
    }

    public function test_binding_object_zero_is_optional_reversible_and_shown_in_master(): void
    {
        $this->post(route('machines.store'), $this->payload($this->object(0)))
            ->assertSessionHasNoErrors()->assertRedirect(route('machines.index', $this->origin));
        $machine = Machine::sole();
        $this->assertSame(0, (int) $machine->mapPosition->object_id);
        $this->get(route('machines.index', $this->origin))->assertOk()->assertSee('machineMapObjects')->assertSee('Map · Objek 1');
        $this->patch(route('machines.update', $machine), $this->payload(['name' => 'Updated without changing map']))->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $machine->fresh()->mapPosition->object_id);
        $this->patch(route('machines.update', $machine), $this->payload(['map_object_id' => '', 'map_key' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($machine->fresh()->mapPosition);
        $this->assertDatabaseCount('machines', 1);
    }

    public function test_same_object_is_rejected_for_another_machine_without_saving_partial_master(): void
    {
        $this->machine();
        $this->post(route('machines.store'), $this->payload(['code' => 'ASSET-002'] + $this->object(0)))
            ->assertSessionHasErrors('map_object_id');
        $this->assertDatabaseCount('machines', 1);
        $this->assertDatabaseCount('machine_map_positions', 1);
        $this->post(route('machines.store'), $this->payload(['code' => 'ASSET-002'] + $this->object(1)))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('machines', 2);
    }

    /** @dataProvider invalidBindings */
    public function test_invalid_stale_or_missing_map_targets_do_not_save_partial_master(string $case): void
    {
        $selection = $this->object(0);
        if ($case === 'unknown') $selection['map_object_id'] = 999999;
        elseif ($case === 'key') $selection['map_key'] = str_repeat('a', 64);
        elseif ($case === 'array') $selection['map_object_id'] = ['0'];
        elseif ($case === 'negative') $selection['map_object_id'] = -1;
        elseif ($case === 'missing_key') unset($selection['map_key']);
        else $this->line->update(['photo' => 'not-a-known-plan.png']);
        $this->post(route('machines.store'), $this->payload($selection))->assertSessionHasErrors('map_object_id');
        $this->assertDatabaseCount('machines', 0);
        $this->assertDatabaseCount('machine_map_positions', 0);
    }

    public static function invalidBindings(): array
    {
        return array_map(fn ($case) => [$case], ['unknown', 'key', 'array', 'negative', 'missing_key', 'changed_photo']);
    }

    public function test_only_linked_machine_blinks_until_troubleshoot_and_required_approvals_are_complete(): void
    {
        $affected = $this->machine(0);
        $normal = $this->machine(1, ['code' => 'ASSET-002']);
        $incident = $this->incident($affected);
        $this->line->update(['status_machine' => 'henkaten']);
        $state = $this->getJson(route('machines.map-state', $this->line))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('henkaten', collect($state->json('machines'))->firstWhere('id', $affected->id)['status']);
        $this->assertSame('running', collect($state->json('machines'))->firstWhere('id', $normal->id)['status']);
        $this->assertSame('Menunggu troubleshoot', $state->json('machines.0.stage'));
        $this->assertSame(route('henkaten.show', $incident), $state->json('machines.0.url'));
        Troubleshoot::create(['henkaten_id' => $incident->id, 'troubleshoot' => 'Repaired', 'result_check' => 'ok',
            'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        $state = $this->getJson(route('machines.map-state', $this->line))->assertOk();
        $this->assertSame('Menunggu approval', collect($state->json('machines'))->firstWhere('id', $affected->id)['stage']);
        $incident->approval->update(['ldr' => 'Leader']);
        $state = $this->getJson(route('machines.map-state', $this->line))->assertOk();
        $marker = collect($state->json('machines'))->firstWhere('id', $affected->id);
        $this->assertSame('running', $marker['status']);
        $this->assertSame(0, $marker['open_count']);
        // The overall line may retain Henkaten until shift end; the machine alarm follows open cases.
        $this->assertSame('henkaten', $this->line->fresh()->status_machine);
        Http::assertNothingSent();
    }

    public function test_stop_wins_when_the_same_machine_has_multiple_open_cases_including_old_cases(): void
    {
        $machine = $this->machine();
        $old = $this->incident($machine, 'stop'); $old->update(['date' => now()->subMonths(2)]);
        $this->incident($machine);
        $this->getJson(route('machines.map-state', $this->line))->assertOk()
            ->assertJsonPath('machines.0.status', 'stop')->assertJsonPath('machines.0.open_count', 2)
            ->assertJsonPath('machines.0.url', route('henkaten.show', $old));
        $html = $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-machine-id="'.$machine->id.'" data-machine-status="stop"', $html);
        $this->assertStringContainsString('data-machine-alert="1"', $html);
        $this->assertStringContainsString('machine-map-live.js', $html);
        $this->assertStringContainsString('machine-map.css', $html);
        $this->assertStringContainsString('Jeda kedip', $html);
        foreach (range(1, 3) as $direction) {
            $html = $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id, 'arah' => $direction]))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/data-footprint="0"[^>]*data-machine-id="'.$machine->id.'"[^>]*data-machine-alert="1"/s', $html);
        }
    }

    public function test_handled_machine_stays_marked_as_done_until_the_shift_turns_over(): void
    {
        \App\Models\Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        \App\Models\Shift::create(['name' => 'Shift 2', 'time_start' => '14:16:00', 'time_end' => '22:15:00']);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-17 09:00:00'));

        $machine = $this->machine();
        $kasus = $this->incident($machine, 'stop');
        Troubleshoot::create(['henkaten_id' => $kasus->id, 'troubleshoot' => 'Diperbaiki', 'result_check' => 'ok',
            'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        $kasus->approval->update(['ldr' => 'Leader']);
        // is_done '1' itu yang disetel controller saat Leader menyetujui, dan itu
        // pula yang membuat visibleDuringShift() menjatuhkannya di shift berikutnya.
        $kasus->update(['is_done' => '1']);

        // Masih shift yang sama: mesinnya tetap ditandai, tapi sebagai sudah beres.
        $marker = collect($this->getJson(route('machines.map-state', $this->line))->assertOk()->json('machines'))
            ->firstWhere('id', $machine->id);
        $this->assertSame('selesai', $marker['status']);
        $this->assertSame(0, $marker['open_count']);  // 0 = tidak berkedip
        $this->assertSame(1, $marker['done_count']);
        $this->assertStringContainsString('Sudah ditangani', $marker['label']);
        $html = $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id]))
            ->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-footprint="0"[^>]*data-machine-status="selesai"[^>]*data-machine-alert="0"/s', $html);

        // Shift berikutnya: tandanya hilang sendiri, tanpa ada yang menghapusnya.
        $this->travelTo(\Carbon\Carbon::parse('2026-12-17 15:00:00'));
        $marker = collect($this->getJson(route('machines.map-state', $this->line))->assertOk()->json('machines'))
            ->firstWhere('id', $machine->id);
        $this->assertSame('running', $marker['status']);
        $this->assertSame(0, $marker['done_count']);
        $this->assertNull($marker['since']);
    }

    public function test_marker_reports_when_the_machine_first_went_abnormal_not_the_latest_case(): void
    {
        $machine = $this->machine();
        $lama = $this->incident($machine);
        $lama->update(['date' => now()->subHours(5)]);
        $baru = $this->incident($machine, 'stop');
        $jam = fn ($kasus) => \Illuminate\Support\Carbon::parse($kasus->fresh()->date)->toIso8601String();

        // Label di peta memberi tahu "sudah berapa lama abnormal". Kasus kedua
        // pada mesin yang sama tidak boleh menyetel ulang hitungan itu, jadi
        // yang dipakai kasus terbuka tertua -- bukan $focus yang terbaru.
        $this->getJson(route('machines.map-state', $this->line))->assertOk()
            ->assertJsonPath('machines.0.open_count', 2)
            ->assertJsonPath('machines.0.since', $jam($lama));

        // kalau yang tertua ditutup, hitungannya pindah ke yang tersisa
        $lama->delete();
        $this->getJson(route('machines.map-state', $this->line))->assertOk()
            ->assertJsonPath('machines.0.open_count', 1)
            ->assertJsonPath('machines.0.since', $jam($baru));
    }

    public function test_machine_marker_stage_matches_the_case_opened_by_its_link(): void
    {
        $machine = $this->machine();
        $stop = $this->incident($machine, 'stop');
        $stop->update(['date' => now()->subHour()]);
        Troubleshoot::create(['henkaten_id' => $stop->id, 'troubleshoot' => 'Repaired', 'result_check' => 'ok',
            'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        $unhandled = $this->incident($machine);

        $this->getJson(route('machines.map-state', $this->line))->assertOk()
            ->assertJsonPath('machines.0.status', 'stop')->assertJsonPath('machines.0.open_count', 2)
            ->assertJsonPath('machines.0.stage', 'Menunggu approval')
            ->assertJsonPath('machines.0.url', route('henkaten.show', $stop));

        $html = $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id]))
            ->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/<a class="machine-map-pin" href="'.preg_quote(route('henkaten.show', $stop), '/').'"[^>]*aria-label="[^"]*Menunggu approval[^"]*"/s',
            $html
        );

        $stop->approval->update(['ldr' => 'Leader']);
        $this->getJson(route('machines.map-state', $this->line))->assertOk()
            ->assertJsonPath('machines.0.status', 'henkaten')->assertJsonPath('machines.0.open_count', 1)
            ->assertJsonPath('machines.0.stage', 'Menunggu troubleshoot')
            ->assertJsonPath('machines.0.url', route('henkaten.show', $unhandled));
    }

    public function test_moving_machine_clears_the_binding_and_changed_geometry_never_points_to_a_different_object(): void
    {
        $machine = $this->machine();
        $position = $machine->mapPosition;
        $position->update(['target_key' => str_repeat('b', 64)]);
        $this->getJson(route('machines.map-state', $this->line))->assertOk()->assertExactJson(['machines' => []]);
        $position->update(['target_key' => $this->object(0)['map_key']]);
        $other = Line::create(['name' => 'DCAA02', 'origin_id' => $this->origin->id, 'photo' => 'AS1.png']);
        $this->patch(route('machines.update', $machine), $this->payload(['line_id' => $other->id]))->assertSessionHasNoErrors();
        $this->assertNull($machine->fresh()->mapPosition);
        $this->getJson(route('machines.map-state', $this->line))->assertOk()->assertExactJson(['machines' => []]);
    }

    public function test_unassigned_incidents_do_not_make_every_machine_blink_and_foreign_origin_is_forbidden(): void
    {
        $machine = $this->machine();
        Henkaten::create(['line_id' => $this->line->id, '4M' => 'machine', 'status' => 'stop', 'date' => now()]);
        $this->getJson(route('machines.map-state', $this->line))->assertOk()->assertJsonPath('machines.0.status', 'running');
        $other = Origin::create(['name' => 'MA']);
        $foreign = Line::create(['name' => 'MA001', 'origin_id' => $other->id, 'photo' => 'AS1.png']);
        $this->getJson(route('machines.map-state', $foreign))->assertForbidden();
        $this->user->update(['role' => 'JP']);
        $this->getJson(route('machines.map-state', $this->line))->assertOk();
        $this->patch(route('machines.update', $machine), $this->payload($this->object(1)))->assertForbidden();
        $this->assertSame(0, (int) $machine->fresh()->mapPosition->object_id);
    }

    public function test_map_migration_is_repeatable_and_does_not_alter_existing_tables(): void
    {
        $this->machine();
        DB::enableQueryLog(); DB::flushQueryLog();
        $migration = require database_path('migrations/2026_11_24_000002_create_machine_map_positions.php');
        $migration->up();
        foreach (DB::getQueryLog() as $query) $this->assertDoesNotMatchRegularExpression('/\b(alter|drop)\s+table\b/i', $query['query']);
        DB::disableQueryLog();
        $this->assertDatabaseCount('machine_map_positions', 1);
    }

    public function test_two_lines_can_reuse_the_same_drawing_without_sharing_machine_status(): void
    {
        $first = $this->machine();
        $this->incident($first, 'stop');
        $otherLine = Line::create(['name' => 'DCAA02', 'origin_id' => $this->origin->id, 'photo' => 'AS1.png']);
        $second = Machine::create($this->payload(['code' => 'ASSET-002', 'line_id' => $otherLine->id]));
        $object = collect($this->layout['objects'])->firstWhere('id', 0);
        MachineMap::bind($second, $otherLine, 0, MachineMap::targetKey($otherLine, $this->layout, $object));
        $this->getJson(route('machines.map-state', $this->line))->assertOk()->assertJsonPath('machines.0.status', 'stop');
        $this->getJson(route('machines.map-state', $otherLine))->assertOk()->assertJsonPath('machines.0.status', 'running');
        $this->assertDatabaseCount('machine_map_positions', 2);
    }
}
