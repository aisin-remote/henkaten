<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\Pivot;
use App\Models\Shift;
use App\Models\Troubleshoot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalNotchTest extends TestCase
{
    use RefreshDatabase;

    /** @dataProvider roles */
    public function test_counts_and_history_links_follow_the_users_approval_step(string $role, int $troubleshoot, int $approval): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->line($origin);
        $this->incident($line, 'Needs troubleshoot');
        $this->incident($line, 'Needs LDR', [], true);
        $this->incident($line, 'Missing approval', null, true);
        $this->incident($line, 'Needs SPV', ['ldr' => 'Leader'], true);
        $this->incident($line, 'Needs MGR', ['ldr' => 'Leader', 'spv' => 'Supervisor'], true);
        $this->incident($line, 'Complete', ['ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager'], true);
        $this->incident($this->line(Origin::create(['name' => 'OTHER'])), 'Private');
        $this->actingAs($this->user([$origin->id], $role));

        $response = $this->getJson(route('operational.context', $origin->id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('actions.total', $troubleshoot + $approval)
            ->assertJsonPath('actions.troubleshoot.count', $troubleshoot)->assertJsonPath('actions.approval.count', $approval);
        foreach (['troubleshoot' => $troubleshoot, 'approval' => $approval] as $action => $count) {
            $history = $this->get($response->json('actions.'.$action.'.url'))->assertOk();
            $this->assertSame($count, $history->viewData('henkatenHistory')->total());
            $history->assertSee('id="operationalNotch"', false)->assertSee('id="historyAction"', false);
        }
    }

    public static function roles(): array
    {
        return [['JP', 1, 0], ['LDR', 1, 2], ['SPV', 0, 1], ['MGR', 0, 1]];
    }

    public function test_only_assigned_active_origins_are_available_and_private_context_is_rejected(): void
    {
        $own = Origin::create(['name' => 'DC']);
        $allowed = Origin::create(['name' => 'MA']);
        $inactive = Origin::create(['name' => 'INACTIVE', 'is_active' => false]);
        $foreign = Origin::create(['name' => 'PRIVATE']);
        $this->incident($this->line($foreign), 'Foreign issue');
        $this->getJson(route('operational.context', $own->id))->assertUnauthorized();
        $this->actingAs($this->user([$own->id, $allowed->id, $inactive->id], 'LDR'));
        $this->getJson(route('operational.context', $own->id))->assertOk()->assertJsonCount(2, 'origins')
            ->assertJsonPath('actions.total', 0)->assertDontSee('PRIVATE')->assertDontSee('INACTIVE');
        $this->getJson(route('operational.context', $foreign->id))->assertForbidden();
        $this->getJson(route('operational.context', $inactive->id))->assertForbidden();
        $this->get(route('dashboard.index', $own->id))->assertOk()->assertSee('id="operationalOrigin"', false)
            ->assertSee('data-active-origin="'.$own->id.'"', false);
        $trial = $this->user([$own->id], 'MGR');
        $trial->update(['is_trial' => true]);
        $this->actingAs($trial)->getJson(route('operational.context', $own->id))->assertForbidden();
    }

    public function test_single_origin_has_no_switcher_and_counts_are_not_limited_to_five(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->line($origin);
        foreach (range(1, 8) as $number) {
            $this->incident($line, 'Issue '.$number);
        }
        $this->actingAs($this->user([$origin->id], 'JP'));
        $this->getJson(route('operational.context', $origin->id))->assertOk()->assertJsonPath('actions.total', 8);
        $this->get(route('dashboard.index', $origin->id))->assertOk()->assertSee('id="operationalNotch"', false)
            ->assertDontSee('id="operationalOrigin"', false)->assertSeeText('8 tindakan perlu ditindaklanjuti')
            ->assertDontSee('id="notificationToggle"', false);
        $admin = $this->user([$origin->id], 'MGR');
        $admin->update(['npk' => User::SYSTEM_ADMIN_NPK]);
        $this->actingAs($admin)->get(route('origins.index'))->assertOk()->assertDontSee('id="operationalNotch"', false);
    }

    public function test_shift_and_people_use_current_database_planning_including_after_midnight(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 19)->setTime(0, 30));
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->line($origin);
        Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:00:00']);
        $shift2 = Shift::create(['name' => 'Shift 2', 'time_start' => '14:00:00', 'time_end' => '22:00:00']);
        $shift3 = Shift::create(['name' => 'Shift 3', 'time_start' => '22:00:00', 'time_end' => '06:00:00']);
        $jp = $this->employee($origin, 'JP malam');
        $dayJp = $this->employee($origin, 'JP siang');
        foreach (range(1, 2) as $copy) {
            PicActive::create(['employee_id' => $jp->id, 'line_id' => $line->id,
                'shift_id' => $shift3->id, 'active_from' => '2026-11-16', 'expired_at' => '2026-11-22']);
        }
        PicActive::create(['employee_id' => $dayJp->id, 'line_id' => $line->id,
            'shift_id' => $shift2->id, 'active_from' => '2026-11-16', 'expired_at' => '2026-11-22']);
        $spv = $this->employee($origin, 'Supervisor berlaku');
        $future = $this->employee($origin, 'Supervisor mendatang');
        Pivot::create(['origin_id' => $origin->id, 'supervisor_id' => $spv->id, 'active_date' => '2026-11-18']);
        Pivot::create(['origin_id' => $origin->id, 'supervisor_id' => $future->id, 'active_date' => '2026-11-20']);
        $this->actingAs($this->user([$origin->id], 'LDR'));
        $this->getJson(route('operational.context', $origin->id))->assertOk()->assertJsonPath('shift.name', 'Shift 3')
            ->assertJsonPath('shift.start', '22:00')->assertJsonPath('shift.end', '06:00')
            ->assertJsonPath('jp_names', ['JP malam'])->assertJsonPath('supervisor', 'Supervisor berlaku')
            ->assertJsonPath('next_transition_at', '2026-11-19T06:00:00+07:00');
        $this->travelTo(now()->setTime(14, 0));
        $this->getJson(route('operational.context', $origin->id))->assertOk()->assertJsonPath('shift.name', 'Shift 2')
            ->assertJsonPath('jp_names', ['JP siang']);
    }

    public function test_operational_views_switch_planning_at_shift_boundaries_not_at_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 23:59:59'));
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->line($origin);
        $position = $line->position()->create(['pos' => '1']);
        $morning = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:00:00']);
        $night = Shift::create(['name' => 'Shift 3', 'time_start' => '22:00:00', 'time_end' => '06:00:00']);
        foreach ([
            ['Minggu malam', $night, '2026-12-07', '2026-12-13'],
            ['Senin pagi', $morning, '2026-12-14', '2026-12-20'],
            ['Senin malam', $night, '2026-12-14', '2026-12-20'],
        ] as [$label, $shift, $from, $until]) {
            $period = ['line_id' => $line->id, 'shift_id' => $shift->id, 'active_from' => $from, 'expired_at' => $until];
            PicActive::create($period + ['employee_id' => $this->employee($origin, 'JP '.$label)->id]);
            MhActive::create($period + ['employee_id' => $this->employee($origin, 'MH '.$label)->id]);
            EmployeeActive::create($period + ['pos_id' => $position->id, 'employee_id' => $this->employee($origin, 'Operator '.$label)->id]);
        }
        $inactiveJp = $this->employee($origin, 'JP nonaktif');
        $inactiveJp->update(['status' => 'inactive']);
        PicActive::create(['line_id' => $line->id, 'shift_id' => $night->id, 'employee_id' => $inactiveJp->id,
            'active_from' => '2026-12-07', 'expired_at' => '2026-12-13']);

        $this->actingAs($this->user([$origin->id], 'LDR'));
        foreach ([
            ['2026-12-13 23:59:59', 'Minggu malam', 'Shift 3'],
            ['2026-12-14 00:00:00', 'Minggu malam', 'Shift 3'],
            ['2026-12-14 06:00:00', 'Senin pagi', 'Shift 1'],
            ['2026-12-14 22:00:00', 'Senin malam', 'Shift 3'],
        ] as [$time, $label, $shift]) {
            $this->travelTo(Carbon::parse($time));
            $this->getJson(route('operational.context', $origin))->assertOk()
                ->assertJsonPath('shift.name', $shift)->assertJsonPath('jp_names', ['JP '.$label]);
            foreach (['dashboard.index', 'dashboard.live'] as $route) {
                $this->get(route($route, $origin))->assertOk()
                    ->assertViewHas('activeEmployees', fn ($rows) => $rows->pluck('employee.name')->all() === ['Operator '.$label])
                    ->assertViewHas('activePics', fn ($rows) => $rows->pluck('employee.name')->all() === ['JP '.$label])
                    ->assertViewHas('activeMhs', fn ($rows) => $rows->pluck('employee.name')->all() === ['MH '.$label]);
            }
            $this->get(route('dashboard.indexLine', $origin))->assertOk()
                ->assertViewHas('lines', fn ($lines) => $lines->sole()->employeeActive->pluck('employee.name')->all() === ['Operator '.$label]);
            $this->get(route('employee.active', $origin))->assertOk()
                ->assertViewHas('employees', fn ($rows) => $rows->pluck('employee.name')->all() === ['Operator '.$label]);
        }
    }

    private function user(array $origins, string $role): User
    {
        return User::create(['name' => 'Test', 'npk' => substr(uniqid(), -6), 'role' => $role,
            'origin_id' => json_encode($origins), 'password' => bcrypt('test')]);
    }

    private function line(Origin $origin): Line
    {
        return Line::create(['name' => 'LINE TEST', 'origin_id' => $origin->id, 'photo' => 'AS1.png', 'total_emp' => 1,
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
    }

    private function employee(Origin $origin, string $name): Employee
    {
        return Employee::create(['name' => $name, 'origin_id' => $origin->id, 'npk' => substr(uniqid(), -6), 'role' => 'JP', 'photo' => '', 'status' => 'active']);
    }

    private function incident(Line $line, string $name, ?array $approvals = [], bool $handled = false): Henkaten
    {
        $incident = Henkaten::create(['line_id' => $line->id, '4M' => 'machine', 'status' => 'henkaten',
            'date' => now(), 'is_done' => isset($approvals['ldr']) ? '1' : '0', 'abnormality' => $name]);
        if ($approvals !== null) {
            Approval::create(array_merge(['henkaten_id' => $incident->id, 'status' => 'Manager'], $approvals));
        }
        if ($handled) {
            Troubleshoot::create(['henkaten_id' => $incident->id, 'troubleshoot' => 'Perbaikan',
                'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        }

        return $incident;
    }
}
