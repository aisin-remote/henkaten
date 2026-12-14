<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Attendance;
use App\Models\EmployeeActive;
use App\Models\EmployeeSkill;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\PicAttendance;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
use App\Services\DashboardNotifier;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlanningIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Line $line;
    private array $positions;
    private array $shifts;
    private array $employees;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:00:00'));
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = $this->line('DCAA02');
        $this->positions = $this->line->position()->orderBy('pos')->get()->all();

        foreach ([
            'Shift 1' => ['06:00:00', '14:15:00'],
            'Shift 2' => ['14:15:00', '22:15:00'],
            'Shift 3' => ['22:15:00', '06:00:00'],
            'Non Shift' => ['07:00:00', '16:00:00'],
            'Shift 1 Long' => ['06:00:00', '18:00:00'],
            'Shift 3 Long' => ['18:30:00', '06:00:00'],
        ] as $name => [$start, $end]) {
            $this->shifts[$name] = Shift::create(['name' => $name, 'time_start' => $start, 'time_end' => $end]);
        }

        $skill = Skill::create(['name' => 'Umum', 'level' => 1, 'origin_id' => $this->origin->id]);
        foreach (range(0, 5) as $i) {
            $this->employees[$i] = Employee::create([
                'name' => 'Operator '.$i, 'npk' => '00300'.$i, 'role' => 'Operator',
                'status' => 'active', 'photo' => 'x.png', 'origin_id' => $this->origin->id,
            ]);
            EmployeeSkill::create(['employee_id' => $this->employees[$i]->id, 'skill_id' => $skill->id]);
        }

        $this->actingAs(User::create([
            'name' => 'Petugas', 'npk' => '111100', 'role' => 'SPV',
            'password' => bcrypt('secret'), 'origin_id' => $this->origin->id,
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function line(string $name, ?string $originId = null): Line
    {
        $line = Line::create([
            'name' => $name, 'origin_id' => $originId ?? $this->origin->id,
            'status_man' => 'running', 'status_method' => 'running',
            'status_machine' => 'running', 'status_material' => 'running',
            'photo' => 'DC-line.png', 'total_emp' => 2,
        ]);
        foreach ([1, 2] as $pos) {
            Position::create(['line_id' => $line->id, 'pos' => (string) $pos]);
        }

        return $line;
    }

    private function assignment(int $employee = 0, int $pos = 0, array $extra = [], string $model = EmployeeActive::class)
    {
        $attributes = [
            'employee_id' => $this->employees[$employee]->id,
            'line_id' => $this->line->id, 'shift_id' => $this->shifts['Shift 2']->id,
            'active_from' => '2026-11-02', 'expired_at' => '2026-11-08',
        ];
        if ($model === EmployeeActive::class) {
            $attributes['pos_id'] = $this->positions[$pos]->id;
        }

        return $model::create(array_merge($attributes, $extra));
    }

    private function current()
    {
        return EmployeeActive::whereDate('active_from', '2026-11-09');
    }

    public function test_repeated_cron_and_legacy_endpoint_do_not_duplicate_operator_jp_or_mh(): void
    {
        $this->assignment();
        $this->assignment(1, 1);
        $this->assignment(4, 0, [], PicActive::class);
        $this->assignment(5, 0, [], MhActive::class);

        $this->artisan('employee:update-shifts')->assertSuccessful();
        $this->artisan('employee:update-shifts')->assertSuccessful();
        $this->get('/auto-update')->assertOk()->assertExactJson(['success']);

        $this->assertSame(2, $this->current()->count());
        $this->assertSame(2, $this->current()->distinct()->count('pos_id'));
        $this->assertSame(2, $this->current()->where('shift_id', $this->shifts['Shift 1']->id)->count());
        $this->assertSame(1, PicActive::whereDate('active_from', '2026-11-09')->count());
        $this->assertSame(1, MhActive::whereDate('active_from', '2026-11-09')->count());
    }

    /** @dataProvider longShiftCommands */
    public function test_long_shifts_alternate_each_week_for_operator_jp_and_mh(string $command, bool $elc): void
    {
        config(['planning.elc_origin_id' => $elc ? $this->origin->id : null]);
        $assignments = [EmployeeActive::class => 0, PicActive::class => 4, MhActive::class => 5];
        foreach ($assignments as $model => $employee) {
            $this->assignment($employee, 0, ['shift_id' => $this->shifts['Shift 1 Long']->id], $model);
        }

        foreach (['2026-11-09' => 'Shift 3 Long', '2026-11-16' => 'Shift 1 Long'] as $monday => $shift) {
            Carbon::setTestNow(Carbon::parse($monday.' 03:00:00'));
            $this->artisan($command)->assertSuccessful();
            $this->artisan($command)->assertSuccessful();

            foreach ($assignments as $model => $employee) {
                $planning = $model::whereDate('active_from', $monday)->sole();
                $this->assertSame($this->employees[$employee]->id, $planning->employee_id);
                $this->assertSame($this->shifts[$shift]->id, $planning->shift_id);
            }
        }
    }

    public static function longShiftCommands(): array
    {
        return [
            'non-ELC' => ['employee:update-shifts', false],
            'ELC' => ['employee:update-shifts-elc', true],
        ];
    }

    public function test_non_shift_planning_carries_forward_for_operator_jp_and_mh(): void
    {
        $shiftId = $this->shifts['Non Shift']->id;
        $assignments = [EmployeeActive::class => 0, PicActive::class => 4, MhActive::class => 5];
        foreach ($assignments as $model => $employee) {
            $this->assignment($employee, 0, ['shift_id' => $shiftId], $model);
        }

        $this->artisan('employee:update-shifts')->assertSuccessful();
        $this->artisan('employee:update-shifts')->assertSuccessful();

        foreach ($assignments as $model => $employee) {
            $planning = $model::whereDate('active_from', '2026-11-09')->sole();
            $this->assertSame($this->employees[$employee]->id, $planning->employee_id);
            $this->assertSame($shiftId, $planning->shift_id);
        }
    }

    public function test_existing_manual_planning_and_overlapping_long_shift_are_preserved(): void
    {
        $this->assignment();
        $this->assignment(1, 1);
        $manual = $this->assignment(2, 0, [
            'shift_id' => $this->shifts['Shift 1 Long']->id,
            'active_from' => '2026-11-09', 'expired_at' => '2026-11-15',
        ]);

        $this->artisan('employee:update-shifts')->assertSuccessful();

        $this->assertSame(2, $this->current()->count());
        $this->assertSame($manual->id, $this->current()->where('pos_id', $manual->pos_id)->sole()->id);
    }

    public function test_old_duplicate_rows_are_not_propagated_and_ambiguous_positions_are_skipped(): void
    {
        $this->assignment();
        $this->assignment();
        $this->assignment(1, 1);
        $this->assignment(2, 1);

        $this->artisan('employee:update-shifts')->assertSuccessful();

        $this->assertSame(1, $this->current()->count());
        $this->assertSame($this->positions[0]->id, $this->current()->sole()->pos_id);
        $this->assertSame(4, EmployeeActive::whereDate('active_from', '2026-11-02')->count());
    }

    public function test_only_planning_still_valid_at_the_end_of_last_week_is_rotated(): void
    {
        $this->assignment(0, 0, ['expired_at' => '2026-11-04']);
        $this->assignment(1, 0, ['active_from' => '2026-11-05']);
        $customShift = Shift::create(['name' => 'Shift Cadangan', 'time_start' => '07:00:00', 'time_end' => '16:00:00']);
        $unsupported = $this->assignment(2, 1, ['shift_id' => $customShift->id]);

        $this->artisan('employee:update-shifts')->assertSuccessful();

        $this->assertSame($this->employees[1]->id, $this->current()->sole()->employee_id);
        $this->assertNotNull($unsupported->fresh());
    }

    public function test_a_jp_assigned_to_multiple_lines_is_preserved_on_each_line(): void
    {
        $otherLine = $this->line('DCAA03');
        $this->assignment(4, 0, [], PicActive::class);
        $this->assignment(4, 0, ['line_id' => $otherLine->id], PicActive::class);

        $this->artisan('employee:update-shifts')->assertSuccessful();
        $this->artisan('employee:update-shifts')->assertSuccessful();

        $this->assertSame(2, PicActive::whereDate('active_from', '2026-11-09')->count());
    }

    public function test_elc_and_non_elc_commands_use_the_same_rotation_for_separate_origins(): void
    {
        $elc = Origin::create(['name' => 'ELECTRIC']);
        config(['planning.elc_origin_id' => $elc->id]);
        $elcLine = $this->line('ASAN01', $elc->id);
        [$firstPosition, $secondPosition] = $elcLine->position()->orderBy('pos')->pluck('id')->all();
        $this->assignment();
        $expectedShifts = [1 => 'Shift 3', 2 => 'Shift 1', 3 => 'Shift 2'];
        foreach (array_keys($expectedShifts) as $employee) {
            $this->assignment($employee, 0, [
                'line_id' => $elcLine->id, 'pos_id' => $firstPosition,
                'shift_id' => $this->shifts['Shift '.$employee]->id,
            ]);
        }
        $this->assignment(4, 0, [
            'line_id' => $elcLine->id, 'pos_id' => $secondPosition,
            'shift_id' => $this->shifts['Non Shift']->id,
        ]);
        $this->artisan('employee:update-shifts')->assertSuccessful();
        $this->assertSame($this->line->id, $this->current()->sole()->line_id);
        $this->artisan('employee:update-shifts-elc')->assertSuccessful();
        $this->artisan('employee:update-shifts-elc')->assertSuccessful();

        $this->assertSame(5, $this->current()->count());
        $elcShifts = $this->current()->where('line_id', $elcLine->id)->pluck('shift_id', 'employee_id');
        foreach ($expectedShifts as $employee => $nextShift) {
            $this->assertSame($this->shifts[$nextShift]->id, $elcShifts[$this->employees[$employee]->id]);
        }
        $this->assertSame($this->shifts['Non Shift']->id, $elcShifts[$this->employees[4]->id]);
        $this->assertSame($this->shifts['Shift 1']->id, $this->current()->where('line_id', $this->line->id)->sole()->shift_id);
    }

    public function test_admin_saves_global_rotation_rules_used_by_both_commands(): void
    {
        $elc = Origin::create(['name' => 'ELECTRIC']);
        config(['planning.elc_origin_id' => $elc->id]);
        $elcLine = $this->line('ASAN01', $elc->id);
        $this->assignment();
        $this->assignment(1, 0, ['line_id' => $elcLine->id, 'pos_id' => $elcLine->position()->first()->id]);
        $this->assignment(2, 1, ['shift_id' => $this->shifts['Non Shift']->id]);

        $page = route('planning-rotation.index');
        $save = route('planning-rotation.update');
        $source = $this->shifts['Shift 2']->id;
        $nonShift = $this->shifts['Non Shift']->id;
        $target = $this->shifts['Shift 3']->id;

        $this->withCookie('origin', $this->origin->id)->get($page)->assertOk()
            ->assertSee('href="/planning-rotation"', false)->assertSeeText('Jangan salin')
            ->assertDontSee('id="operationalNotch"', false)
            ->assertViewHas('targets', fn ($targets) => $targets[$source] === $this->shifts['Shift 1']->id);

        $this->put($save, ['targets' => [$source => $source]])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->put($save, ['targets' => [$source => $target, $nonShift => null]])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('planning_rotation_rules', 2);
        $this->get($page)->assertOk()->assertViewHas('targets', fn ($targets) => $targets[$source] === $target && $targets[$nonShift] === null);

        $this->artisan('employee:update-shifts')->assertSuccessful();
        $this->artisan('employee:update-shifts-elc')->assertSuccessful();
        $this->assertSame(2, $this->current()->where('shift_id', $target)->distinct()->count('line_id'));
        $this->assertSame(2, $this->current()->count());
    }

    public function test_rotation_rules_reject_unknown_shifts_and_non_admin_accounts(): void
    {
        $page = route('planning-rotation.index');
        $save = route('planning-rotation.update');
        $shiftId = $this->shifts['Shift 1']->id;

        $this->from($page)->put($save, ['targets' => ['unknown' => $shiftId]])->assertSessionHasErrors('targets');
        $this->from($page)->put($save, ['targets' => [$shiftId => 'unknown']])->assertSessionHasErrors('targets.'.$shiftId);

        $manager = User::create(['name' => 'Manager', 'npk' => '111101', 'role' => 'MGR',
            'password' => bcrypt('secret'), 'origin_id' => $this->origin->id]);
        $this->actingAs($manager)->get($page)->assertForbidden();
        $this->put($save, ['targets' => [$shiftId => $shiftId]])->assertForbidden();
        $this->get(route('dashboard.index', $this->origin->id))->assertOk()->assertDontSee('href="/planning-rotation"', false);
        $this->assertDatabaseCount('planning_rotation_rules', 0);
    }

    private function move(Line $destination, array $period = [])
    {
        return $this->patchJson(route('planning.edit'), $period + [
            'line' => $this->line->id, 'shift' => $this->shifts['Shift 2']->id,
            'active_from' => '2026-11-02', 'expired_at' => '2026-11-08',
            'new_shift' => $this->shifts['Shift 1']->id, 'new_line' => $destination->id,
        ]);
    }

    public function test_moving_line_maps_positions_to_the_destination_before_checking_conflicts(): void
    {
        $destination = $this->line('DCAA03');
        $source = $this->assignment();
        $this->move($destination)->assertOk();
        $this->assertSame($destination->position()->where('pos', '1')->sole()->id, $source->fresh()->pos_id);

        $other = $this->assignment(1);
        $this->move($destination)->assertStatus(422);
        $this->assertSame($this->line->id, $other->fresh()->line_id);
    }

    public function test_moving_to_a_line_without_enough_positions_is_rejected(): void
    {
        $destination = $this->line('DCAA03');
        $destination->position()->where('pos', '2')->delete();
        $source = $this->assignment(1, 1);

        $this->move($destination)->assertStatus(422);
        $this->assertSame($this->line->id, $source->fresh()->line_id);
    }

    public function test_moving_one_period_keeps_the_other_period_with_the_same_end_date(): void
    {
        $destination = $this->line('DCAA03');
        $otherOperator = $this->assignment();
        $otherJp = $this->assignment(3, 0, [], PicActive::class);
        $otherMh = $this->assignment(2, 0, [], MhActive::class);
        Attendance::create(['employee_active_id' => $otherOperator->id, 'time_in' => '14:20:00']);
        $attendance = PicAttendance::create(['pic_active_id' => $otherJp->id, 'time_in' => '14:20:00']);

        $period = ['active_from' => '2026-11-05'];
        $operator = $this->assignment(1, 1, $period);
        $jp = $this->assignment(4, 0, $period, PicActive::class);
        $mh = $this->assignment(5, 0, $period, MhActive::class);
        $detail = fn ($date) => 'data-detail="#'.Str::slug('Shift 2'.$this->line->name.$date.'2026-11-08'
            .$this->line->id.$this->shifts['Shift 2']->id).'Detail"';
        $this->get(route('employeePlanning.index', ['originId' => $this->origin->id, 'active_from' => '2026-11-05']))
            ->assertOk()
            ->assertSee('data-active-from="2026-11-02" data-expired-at="2026-11-08"', false)
            ->assertSee('data-active-from="2026-11-05" data-expired-at="2026-11-08"', false)
            ->assertSeeInOrder([$detail('2026-11-02'), $detail('2026-11-05')], false);

        $this->move($destination, $period)->assertOk()->assertJsonPath('status', 'success');
        foreach ([$operator, $jp, $mh] as $moved) {
            $this->assertSame($destination->id, $moved->fresh()->line_id);
            $this->assertSame($this->shifts['Shift 1']->id, $moved->fresh()->shift_id);
            $this->assertSame('2026-11-05', $moved->fresh()->active_from);
        }
        foreach ([$otherOperator, $otherJp, $otherMh] as $unchanged) {
            $this->assertSame($this->line->id, $unchanged->fresh()->line_id);
            $this->assertSame($this->shifts['Shift 2']->id, $unchanged->fresh()->shift_id);
        }
        $this->assertSame($otherJp->id, $attendance->fresh()->pic_active_id);

        $this->move($destination, $period)->assertNotFound();
        $this->assertSame($this->line->id, $otherOperator->fresh()->line_id);
    }

    public function test_moving_operator_only_keeps_the_destination_jp_and_attendance(): void
    {
        $destination = $this->line('DCAA03');
        $operator = $this->assignment();
        $jp = $this->assignment(4, 0, ['line_id' => $destination->id, 'shift_id' => $this->shifts['Shift 1']->id], PicActive::class);
        $attendance = PicAttendance::create(['pic_active_id' => $jp->id, 'time_in' => '06:20:00']);

        $this->move($destination)->assertOk();

        $this->assertSame($destination->id, $operator->fresh()->line_id);
        $this->assertSame($destination->id, $jp->fresh()->line_id);
        $this->assertSame($jp->id, $attendance->fresh()->pic_active_id);
    }

    public function test_role_conflict_rolls_back_the_entire_move_without_deleting_destination_roles(): void
    {
        $destination = $this->line('DCAA03');
        $operator = $this->assignment();
        $jp = $this->assignment(3, 0, [], PicActive::class);
        $mh = $this->assignment(4, 0, [], MhActive::class);
        $destinationMh = $this->assignment(5, 0, [
            'line_id' => $destination->id, 'shift_id' => $this->shifts['Shift 1 Long']->id, 'active_from' => '2026-11-05',
        ], MhActive::class);

        $this->move($destination)->assertUnprocessable()
            ->assertJsonPath('message', 'MH sudah terisi pada line tujuan dan waktu yang bertumpang tindih.');

        foreach ([$operator, $jp, $mh] as $unchanged) {
            $this->assertSame($this->line->id, $unchanged->fresh()->line_id);
        }
        $this->assertSame($destination->id, $destinationMh->fresh()->line_id);
    }

    public function test_move_requires_both_dates_and_the_old_get_request_cannot_move_planning(): void
    {
        $destination = $this->line('DCAA03');
        $assignment = $this->assignment();

        $this->move($destination, ['active_from' => null])->assertUnprocessable()->assertJsonValidationErrors('active_from');
        $this->get('/employee/planning/changeShift/DCAA02/Shift%202/2026-11-08/'.$this->shifts['Shift 1']->id.'/'.$destination->id)
            ->assertNotFound();
        $this->assertSame($this->line->id, $assignment->fresh()->line_id);
    }

    public function test_dashboard_receives_an_event_after_successful_planning_move(): void
    {
        config(['dashboard.sse_seconds' => 0]);
        $destination = $this->line('DCAA03');
        $this->assignment(0, 0, ['active_from' => '2026-11-09', 'expired_at' => '2026-11-15']);
        $move = fn (Line $line) => $this->move($line, ['active_from' => '2026-11-09', 'expired_at' => '2026-11-15']);
        $notifier = app(DashboardNotifier::class);
        $before = $notifier->version();

        $destination->update(['is_active' => false]);
        $move($destination)->assertUnprocessable();
        $this->assertSame($before, $notifier->version());
        $destination->update(['is_active' => true]);

        $this->get(route('dashboard.index', $this->origin))->assertOk()
            ->assertSee('id="dashboardReadiness"', false)
            ->assertSee('<div class="d-label">Pos terisi</div><b>0<span', false);
        $move($destination)->assertOk()->assertJsonPath('status', 'success');
        $after = $notifier->version();
        $this->assertNotSame($before, $after);

        $stream = $this->get(route('dashboard.stream', ['originId' => $this->origin->id, 'last' => $before]))->assertOk();
        $this->assertStringContainsString("id: {$after}\nevent: DashboardUpdated\n", $stream->streamedContent());
        $this->get(route('dashboard.live', $this->origin))->assertOk()
            ->assertViewHas('activeEmployees', fn ($rows) => $rows->sole()->line_id === $destination->id)
            ->assertSee('<template data-dashboard-readiness>', false)
            ->assertSee('<div class="d-label">Pos terisi</div><b>1<span', false);
    }

    public function test_duplicate_positions_are_rejected_when_creating_planning(): void
    {
        $this->post('/employee/planning/store', [
            'origin' => $this->origin->id, 'line' => $this->line->id,
            'shift' => $this->shifts['Shift 1']->id,
            'active_from' => '2026-11-09', 'pos' => ['1', '1'],
            'employee_id' => [$this->employees[0]->id, $this->employees[1]->id],
            'pic_name' => [$this->employees[4]->id], 'mh_name' => $this->employees[5]->id,
        ])->assertSessionHasErrors('pos.0');

        $this->assertSame(0, EmployeeActive::count());
    }

    public function test_existing_duplicate_planning_can_be_corrected_to_one_operator_per_position(): void
    {
        $this->assignment();
        $this->assignment();
        $this->assignment(1, 1);
        $this->assignment(2, 1);
        $response = $this->get('/employee/planning/'.$this->origin->id.'?active_from=2026-11-02')->assertOk();
        $response->assertSee('Ada penempatan ganda.');
        $this->assertSame(2, substr_count($response->getContent(), 'name="pos_id[]"'));

        $this->post('/employee/planning/employees', [
            'line' => $this->line->id, 'shift' => $this->shifts['Shift 2']->id,
            'active_from' => '2026-11-02',
            'pos_id' => [$this->positions[0]->id, $this->positions[1]->id],
            'employee_id' => [$this->employees[0]->id, $this->employees[2]->id],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(2, EmployeeActive::count());
        $this->assertSame($this->employees[2]->id, EmployeeActive::where('pos_id', $this->positions[1]->id)->sole()->employee_id);
    }

    public function test_edit_rejects_duplicate_positions_and_positions_from_another_line(): void
    {
        $source = $this->assignment();
        $payload = [
            'line' => $this->line->id, 'shift' => $this->shifts['Shift 2']->id,
            'active_from' => '2026-11-02',
            'pos_id' => [$this->positions[0]->id, $this->positions[0]->id],
            'employee_id' => [$this->employees[0]->id, $this->employees[1]->id],
        ];
        $this->post('/employee/planning/employees', $payload)->assertSessionHasErrors('pos_id.0');

        $destination = $this->line('DCAA03');
        $payload['pos_id'] = [$destination->position()->first()->id];
        $payload['employee_id'] = [$this->employees[0]->id];
        $this->post('/employee/planning/employees', $payload)->assertSessionHas('error');
        $this->assertNotNull($source->fresh());
    }

    public function test_create_and_edit_reject_operators_with_an_overlapping_planning_period(): void
    {
        $destination = $this->line('DCAA03');
        $pos = $destination->position()->firstOrFail();
        $shift = $this->shifts['Shift 2'];
        $occupied = $this->assignment(0, 0, ['active_from' => '2026-11-04']);
        $this->post(route('employeePlanning.store'), [
            'origin' => $this->origin->id, 'line' => $destination->id, 'shift' => $shift->id,
            'active_from' => '2026-11-02', 'pos' => [$pos->pos], 'employee_id' => [$occupied->employee_id],
        ])->assertSessionHas('error', 'Operator 0 sudah dijadwalkan di DCAA02 (Shift 2) pada periode yang bertumpang tindih.');
        $this->assertSame(1, EmployeeActive::count());

        $replacement = $this->assignment(1, 0, ['line_id' => $destination->id, 'pos_id' => $pos->id]);
        $payload = ['line' => $destination->id, 'shift' => $shift->id, 'active_from' => '2026-11-02',
            'pos_id' => [$pos->id], 'employee_id' => [$occupied->employee_id]];
        $this->post(route('planning.employees.update'), $payload)
            ->assertSessionHas('error', 'Operator 0 sudah dijadwalkan di DCAA02 (Shift 2) pada periode yang bertumpang tindih.');
        $this->assertSame($this->employees[1]->id, $replacement->fresh()->employee_id);
        $this->assertSame(1, EmployeeActive::where('employee_id', $occupied->employee_id)->count());

        $occupied->update(['active_from' => '2026-11-09', 'expired_at' => '2026-11-15']);
        $this->post(route('planning.employees.update'), $payload)->assertSessionHas('success');
        $this->assertSame($occupied->employee_id, EmployeeActive::where('line_id', $destination->id)->sole()->employee_id);
    }

    public function test_correcting_identical_duplicates_preserves_both_attendance_records(): void
    {
        $kept = $this->assignment();
        $duplicate = $this->assignment();
        $firstAttendance = Attendance::create(['employee_active_id' => $kept->id, 'time_in' => '06:00:00']);
        $duplicateAttendance = Attendance::create(['employee_active_id' => $duplicate->id, 'time_in' => '06:01:00']);

        $this->post('/employee/planning/employees', [
            'line' => $this->line->id, 'shift' => $this->shifts['Shift 2']->id,
            'active_from' => '2026-11-02', 'pos_id' => [$this->positions[0]->id],
            'employee_id' => [$this->employees[0]->id],
        ])->assertSessionMissing('error');

        $this->assertSame(1, EmployeeActive::count());
        $this->assertSame(2, Attendance::count());
        $this->assertSame($firstAttendance->fresh()->employee_active_id, $duplicateAttendance->fresh()->employee_active_id);
    }

    public function test_removing_a_different_operator_with_attendance_is_rejected_without_data_loss(): void
    {
        $this->assignment();
        $other = $this->assignment(1);
        $attendance = Attendance::create(['employee_active_id' => $other->id, 'time_in' => '06:00:00']);

        $this->post('/employee/planning/employees', [
            'line' => $this->line->id, 'shift' => $this->shifts['Shift 2']->id,
            'active_from' => '2026-11-02', 'pos_id' => [$this->positions[0]->id],
            'employee_id' => [$this->employees[0]->id],
        ])->assertSessionHas('error');

        $this->assertSame(2, EmployeeActive::count());
        $this->assertNotNull($attendance->fresh());
    }
}
