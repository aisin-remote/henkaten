<?php

namespace Tests\Feature;

use App\Exports\HenkatenExport;
use App\Models\Approval;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\HenkatenReference;
use App\Models\Line;
use App\Models\Machine;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Services\HenkatenNumber;
use App\Services\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class MachineAndCaseNumberTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Line $line;
    private HenkatenManagement $table;
    private Machine $machine;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-24 08:00:00', 'Asia/Jakarta'));
        Http::preventStrayRequests();
        config(['services.whatsapp.groups' => []]);
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = $this->line('DCAA01');
        $this->machine = Machine::create(['code' => 'DC-001', 'name' => 'Mesin sensor',
            'origin_id' => $this->origin->id, 'line_id' => $this->line->id, 'is_active' => true]);
        $this->table = HenkatenManagement::create(['origin_id' => $this->origin->id,
            '4M' => 'machine', 'table_no' => 'HK-01', 'henkaten_item' => 'Ganti sensor']);
        Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $this->user = User::create(['name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'password' => bcrypt('test'), 'origin_id' => $this->origin->id]);
        $this->actingAs($this->user);
        Approval::creating(function (Approval $approval) {
            $approval->status ??= 'Leader';
        });
    }

    private function line(string $name, ?Origin $origin = null): Line
    {
        return Line::create(['name' => $name, 'origin_id' => ($origin ?? $this->origin)->id,
            'photo' => 'AS1.png', 'total_emp' => 2, 'status_man' => 'running', 'status_machine' => 'running',
            'status_method' => 'running', 'status_material' => 'running']);
    }

    private function submit(array $changes = [])
    {
        $man = ($changes['type'] ?? null) === 'man' ? [
            'period_type' => 'unplanned', 'starts_at' => '2026-11-24T08:00', 'expected_end_at' => '2026-11-24T08:15',
            'troubleshoot' => 'Briefing', 'part' => 'Part', 'beforeTreatment' => 'ng', 'afterTreatment' => 'ok',
            'resultCheck' => 'ok', 'inspection' => 'no need', 'picQuality' => 'QA', 'picSafety' => 'Safety',
            'doneBy' => Employee::create(['name' => 'Leader', 'npk' => '123457', 'role' => 'JP',
                'status' => 'active', 'origin_id' => $this->origin->id, 'photo' => 'x.png'])->id,
        ] : [];
        $response = $this->post(route('dashboard.storeHenkaten'), array_replace([
            'origin' => $this->origin->id, 'line' => $this->line->id, 'type' => 'machine', 'status' => 'henkaten',
            'category' => ['Productivity Issue'], 'henkatenManagement' => [$this->table->id],
            'abnormality' => 'Sensor tidak mendeteksi', 'unplanned' => '11/24/2026 - 11/24/2026',
        ], $man, $changes));
        $this->assertNull(session('error'), (string) session('error'));

        return $response;
    }

    /** @dataProvider optionalMachine */
    public function test_machine_is_optional_for_every_type(string $type, array $input): void
    {
        if ($type === 'man') {
            $operator = Employee::create(['name' => 'Operator', 'npk' => '123458', 'role' => 'Operator',
                'status' => 'active', 'origin_id' => $this->origin->id, 'photo' => 'x.png']);
            $position = Position::create(['line_id' => $this->line->id, 'pos' => '1']);
            EmployeeActive::create(['line_id' => $this->line->id, 'employee_id' => $operator->id,
                'pos_id' => $position->id, 'shift_id' => Shift::sole()->id,
                'active_from' => '2026-11-23', 'expired_at' => '2026-11-29']);
        }
        $this->submit(['type' => $type] + $input)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incident = Henkaten::sole();
        $this->assertSame('HK-20261124-001', $incident->case_number);
        $this->assertNull($incident->reference->machine_id);
        $this->assertNull($incident->machine_label);
        $history = $this->get(route('history', ['originId' => $this->origin->id, 'incident' => $incident->id]))->assertOk();
        if ($type === 'machine') {
            $history->assertSeeInOrder(['id="'.$incident->id.'Abnormal"', '<span>Mesin</span>', 'Belum dicatat'], false);
        } else {
            $history->assertDontSee('<span>Mesin</span>', false);
        }
        Http::assertNothingSent();
    }

    public static function optionalMachine(): array
    {
        return [['machine', []], ['machine', ['machine_id' => '']], ['machine', ['machine_id' => null]],
            ['man', []], ['method', []], ['material', []]];
    }

    public function test_selected_machine_snapshot_and_number_reach_history_details_dashboard_report_export_and_whatsapp(): void
    {
        $this->submit(['machine_id' => $this->machine->id])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incident = Henkaten::with('reference', 'line')->sole();
        $this->assertSame($this->machine->id, $incident->reference->machine_id);
        $this->assertSame('DC-001 · Mesin sensor', $incident->machine_label);
        $this->get(route('history', ['originId' => $this->origin->id, 'incident' => $incident->id]))
            ->assertOk()->assertSeeInOrder(['id="'.$incident->id.'Abnormal"', '<span>Mesin</span>', '<strong>DC-001 · Mesin sensor</strong>'], false);
        foreach (['HK-20261124-001', 'DC-001'] as $search) {
            $this->get(route('history', ['originId' => $this->origin->id, 'q' => $search]))
                ->assertOk()->assertViewHas('henkatenHistory', fn ($rows) => $rows->total() === 1)
                ->assertSee('HK-20261124-001')->assertSee('DC-001');
        }
        $this->get(route('dashboard.index', $this->origin->id))->assertOk()->assertSee('HK-20261124-001');
        $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id]))
            ->assertOk()->assertSee('HK-20261124-001')->assertSee('DC-001');
        $this->get(route('dashboard.report', ['originId' => $this->origin->id, 'month' => '2026-11']))
            ->assertOk()->assertSee('HK-20261124-001')->assertSee('DC-001');
        $export = new HenkatenExport($this->origin->id);
        $this->assertSame(['HK-20261124-001', 'DC-001', 'Mesin sensor'], array_slice($export->map($export->collection()->sole()), -3));
        $message = WhatsAppMessage::incident($incident, 'Leader');
        $this->assertStringContainsString('NO KASUS      : HK-20261124-001', $message);
        $this->assertStringContainsString('MESIN         : DC-001 · Mesin sensor', $message);
        $this->assertStringContainsString('/henkaten/'.$incident->id, $message);
        Http::assertNothingSent();
    }

    /** @dataProvider rejectedMachine */
    public function test_invalid_machine_cannot_create_partial_incident(string $case): void
    {
        $changes = ['machine_id' => $this->machine->id];
        if ($case === 'foreign_origin') {
            $other = Origin::create(['name' => 'MA']);
            $this->machine->update(['origin_id' => $other->id, 'line_id' => $this->line('MA001', $other)->id]);
        } elseif ($case === 'wrong_line') {
            $this->machine->update(['line_id' => $this->line('DCAA02')->id]);
        } elseif ($case === 'inactive') {
            $this->machine->update(['is_active' => false]);
        } elseif ($case === 'missing') {
            $changes['machine_id'] = (string) Str::uuid();
        } elseif ($case === 'invalid_id') {
            $changes['machine_id'] = ['id' => $this->machine->id];
        } else {
            $changes['type'] = 'man';
        }
        $this->submit($changes)->assertSessionHasErrors('machine_id');
        foreach (['henkatens', 'henkaten_references', 'henkaten_number_sequences', 'approvals', 'jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame('running', $this->line->fresh()->status_machine);
    }

    public static function rejectedMachine(): array
    {
        return array_map(fn ($case) => [$case], ['foreign_origin', 'wrong_line', 'inactive', 'missing', 'invalid_id', 'not_machine']);
    }

    public function test_numbers_are_global_per_day_stable_and_not_reused_after_deletion(): void
    {
        $this->submit()->assertSessionMissing('error');
        $first = Henkaten::sole();
        $other = $this->line('DCAA02');
        $this->submit(['line' => $other->id])->assertSessionMissing('error');
        $second = Henkaten::where('line_id', $other->id)->sole();
        $this->assertSame('HK-20261124-002', $second->case_number);
        $first->update(['date' => '2026-11-25 12:00:00', 'abnormality' => 'Updated description']);
        $this->assertSame('HK-20261124-001', HenkatenNumber::assign($first)->case_number);
        $this->delete('/dashboard/destroy', ['id' => $second->id])->assertSessionMissing('error');
        $this->assertDatabaseMissing('henkaten_references', ['henkaten_id' => $second->id]);
        $this->submit()->assertSessionMissing('error');
        $this->assertDatabaseHas('henkaten_references', ['case_number' => 'HK-20261124-003']);
        $this->travelTo(Carbon::parse('2026-11-25 08:00:00'));
        $this->submit()->assertSessionMissing('error');
        $this->assertDatabaseHas('henkaten_references', ['case_number' => 'HK-20261125-001']);
    }

    public function test_backfill_is_idempotent_preserves_old_rows_and_continues_existing_daily_sequence(): void
    {
        $this->submit()->assertSessionMissing('error');
        $old = Henkaten::create(['line_id' => $this->line->id, '4M' => 'machine', 'status' => 'henkaten',
            'date' => '2026-10-01 08:00:00', 'created_at' => '2026-10-02 09:00:00', 'abnormality' => 'Old unchanged']);
        $snapshot = $old->fresh()->getRawOriginal();
        $this->artisan('henkaten:assign-numbers')->expectsOutput('1 nomor kasus berhasil diisi.')->assertSuccessful();
        $this->assertSame($snapshot, $old->fresh()->getRawOriginal());
        $this->assertSame('HK-20261002-001', $old->fresh()->case_number);
        $this->artisan('henkaten:assign-numbers')->expectsOutput('0 nomor kasus berhasil diisi.')->assertSuccessful();
        $this->assertDatabaseCount('henkaten_references', 2);
        $this->assertDatabaseHas('henkaten_references', ['case_number' => 'HK-20261124-001']);
    }

    public function test_number_assignment_rolls_back_together_with_the_incident(): void
    {
        $number = null;
        try {
            DB::transaction(function () use (&$number) {
                $incident = Henkaten::create(['line_id' => $this->line->id, '4M' => 'machine', 'status' => 'henkaten', 'date' => now()]);
                $number = HenkatenNumber::assign($incident, $this->machine)->case_number;
                throw new \RuntimeException('Force rollback');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Force rollback', $e->getMessage());
        }
        $this->assertSame('HK-20261124-001', $number);
        foreach (['henkatens', 'henkaten_references', 'henkaten_number_sequences'] as $table) $this->assertDatabaseCount($table, 0);
        $this->submit()->assertSessionMissing('error');
        $this->assertSame('HK-20261124-001', Henkaten::sole()->case_number);
    }

    public function test_machine_can_be_renamed_moved_and_deactivated_without_rewriting_its_history(): void
    {
        $this->submit(['machine_id' => $this->machine->id])->assertSessionMissing('error');
        $incident = Henkaten::sole();
        $otherLine = $this->line('DCAA02');
        $this->patch(route('machines.update', $this->machine), ['code' => ' dc-001-b ', 'name' => 'Renamed machine',
            'line_id' => $otherLine->id, 'position' => 'Pos 2', 'is_active' => false])
            ->assertSessionHasNoErrors()->assertRedirect(route('machines.index', $this->origin));
        $this->assertSame('DC-001-B', $this->machine->fresh()->code);
        $this->assertSame('DC-001 · Mesin sensor', $incident->fresh()->machine_label);
        $this->get(route('machines.history', $this->machine))->assertOk()->assertSee('DC-001-B')
            ->assertSee('DC-001 · Mesin sensor')->assertSee('DCAA01')->assertSee('DCAA02')
            ->assertSee(route('henkaten.show', $incident));
        $this->get(route('dashboard.line', ['lineId' => $otherLine->id, 'originId' => $this->origin->id]))
            ->assertOk()->assertViewHas('machines', fn ($machines) => $machines->isEmpty());
        $this->submit()->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    /** @dataProvider machineRoles */
    public function test_master_write_permission_is_checked_on_server(string $role, bool $allowed): void
    {
        $this->user->update(['role' => $role]);
        $payload = ['code' => 'DC-002', 'name' => 'Mesin kedua', 'line_id' => $this->line->id,
            'origin_id' => $this->origin->id, 'is_active' => true];
        $this->get(route('machines.index', $this->origin))->assertOk();
        $this->get(route('machines.history', $this->machine))->assertOk();
        $response = $this->post(route('machines.store'), $payload);
        if ($allowed) $response->assertSessionHasNoErrors()->assertRedirect(route('machines.index', $this->origin));
        else {
            $response->assertForbidden();
            $this->patch(route('machines.update', $this->machine), $payload)->assertForbidden();
            $this->assertDatabaseCount('machines', 1);
        }
    }

    public static function machineRoles(): array
    {
        return [['JP', false], ['LDR', true], ['SPV', true], ['MGR', true]];
    }

    public function test_machine_management_enforces_origin_scope_unique_codes_and_preserves_line(): void
    {
        $otherOrigin = Origin::create(['name' => 'MA']);
        $otherLine = $this->line('MA001', $otherOrigin);
        $foreign = Machine::create(['code' => 'FOREIGN', 'name' => 'Restricted', 'origin_id' => $otherOrigin->id, 'line_id' => $otherLine->id]);
        $this->get(route('machines.index', $otherOrigin))->assertForbidden();
        $this->get(route('machines.history', $foreign))->assertForbidden();
        $payload = ['code' => 'DC-002', 'name' => 'Second', 'line_id' => $this->line->id, 'is_active' => true];
        $this->post(route('machines.store'), $payload + ['origin_id' => $otherOrigin->id])->assertForbidden();
        $this->patch(route('machines.update', $foreign), $payload)->assertForbidden();
        $this->patch(route('machines.update', $this->machine), array_replace($payload, ['line_id' => $otherLine->id]))->assertSessionHasErrors('line_id');
        $this->post(route('machines.store'), array_replace($payload, ['code' => ' dc-001 ', 'origin_id' => $this->origin->id]))->assertSessionHasErrors('code');
        $this->submit(['origin' => $otherOrigin->id, 'line' => $otherLine->id, 'machine_id' => $foreign->id])->assertForbidden();
        $this->delete(route('lines.destroy', $this->line))->assertSessionHas('error');
        $this->assertNotNull($this->line->fresh());
        $this->assertDatabaseCount('machines', 2);
        $this->assertDatabaseCount('henkatens', 0);
    }

    public function test_machine_search_and_empty_master_are_readable_and_scoped(): void
    {
        $this->get(route('machines.index', ['originId' => $this->origin->id, 'q' => 'DC-001']))
            ->assertOk()->assertViewHas('machines', fn ($rows) => $rows->total() === 1);
        $this->get(route('machines.index', ['originId' => $this->origin->id, 'q' => 'unregistered']))
            ->assertOk()->assertViewHas('machines', fn ($rows) => $rows->total() === 0)->assertSee('tanpa memilih mesin');
        $this->getJson(route('machines.index', ['originId' => $this->origin->id, 'q' => ['bad']]))->assertUnprocessable();
        $this->machine->delete();
        $this->get(route('machines.index', $this->origin))->assertOk()->assertSee('Belum ada mesin');
        $this->submit()->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    public function test_new_migration_is_rerunnable_and_does_not_rebuild_legacy_tables(): void
    {
        $migration = require database_path('migrations/2026_11_24_000001_create_machines_and_case_references.php');
        DB::enableQueryLog();
        $migration->up();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach ($queries as $query) $this->assertDoesNotMatchRegularExpression('/\b(alter|drop)\s+table\b/i', $query['query']);
        $this->assertNotNull($this->machine->fresh());
        $this->assertFalse(Schema::hasColumn('henkatens', 'machine_id'));
        $this->assertSame([], DB::select("PRAGMA foreign_key_list('henkaten_references')"));
    }
}
